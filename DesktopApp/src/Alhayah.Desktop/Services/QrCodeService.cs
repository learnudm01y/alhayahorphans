using System.Text;
using System.Windows;
using System.Windows.Media;

namespace Alhayah.Desktop.Services;

public sealed record QrCodeMatrix(int Version, int Size, bool[,] Modules, string Payload)
{
    public bool ModuleAt(int row, int col) => Modules[row, col];

    public string ToAscii(int quietZone = 2)
    {
        StringBuilder builder = new();
        for (int r = -quietZone; r < Size + quietZone; r++)
        {
            for (int c = -quietZone; c < Size + quietZone; c++)
            {
                bool dark = r >= 0 && r < Size && c >= 0 && c < Size && Modules[r, c];
                builder.Append(dark ? "##" : "  ");
            }

            builder.AppendLine();
        }

        return builder.ToString();
    }
}

public interface IQrCodeService
{
    string BuildVoucherPayload(Guid voucherId);
    bool TryParseVoucherPayload(string payload, out Guid voucherId);
    QrCodeMatrix Encode(string payload);
    DrawingImage RenderImage(QrCodeMatrix matrix, double moduleSize = 4.0, int quietZone = 4);
}

public sealed class QrCodeService : IQrCodeService
{
    public const string VoucherPayloadPrefix = "alhayah:voucher:";

    private readonly record struct VersionSpec(int Version, int TotalCodewords, int DataCodewords, int Blocks, int EcPerBlock, int[] Alignments);

    // ISO/IEC 18004 ECC Level M parameters for Versions 1..6 (Byte mode capacity up to 106 UTF-8 bytes).
    private static readonly VersionSpec[] Specs =
    [
        new(1, 26, 16, 1, 10, []),
        new(2, 44, 28, 1, 16, [6, 18]),
        new(3, 70, 44, 1, 26, [6, 22]),
        new(4, 100, 64, 2, 18, [6, 26]),
        new(5, 134, 86, 2, 24, [6, 30]),
        new(6, 172, 108, 4, 16, [6, 34])
    ];

    public string BuildVoucherPayload(Guid voucherId)
    {
        if (voucherId == Guid.Empty)
        {
            throw new ArgumentException("معرّف القسيمة غير صالح لتوليد رمز QR.", nameof(voucherId));
        }

        return VoucherPayloadPrefix + voucherId.ToString("D");
    }

    public bool TryParseVoucherPayload(string payload, out Guid voucherId)
    {
        voucherId = Guid.Empty;
        if (string.IsNullOrWhiteSpace(payload) ||
            !payload.StartsWith(VoucherPayloadPrefix, StringComparison.Ordinal))
        {
            return false;
        }

        string raw = payload[VoucherPayloadPrefix.Length..];
        return Guid.TryParseExact(raw, "D", out voucherId) && voucherId != Guid.Empty;
    }

    public QrCodeMatrix Encode(string payload)
    {
        if (string.IsNullOrWhiteSpace(payload))
        {
            throw new ArgumentException("محتوى رمز QR مطلوب.", nameof(payload));
        }

        byte[] dataBytes = Encoding.UTF8.GetBytes(payload);
        VersionSpec spec = SelectVersion(dataBytes.Length);
        byte[] dataCodewords = BuildDataCodewords(dataBytes, spec.DataCodewords);
        byte[] finalStream = InterleaveWithErrorCorrection(dataCodewords, spec);

        int size = 17 + (spec.Version * 4);
        bool[,] baseModules = new bool[size, size];
        bool[,] isFunction = new bool[size, size];

        DrawFunctionPatterns(baseModules, isFunction, spec);
        PlaceDataBits(baseModules, isFunction, finalStream);

        int bestMask = 0;
        int bestPenalty = int.MaxValue;
        bool[,] bestModules = baseModules;

        for (int mask = 0; mask < 8; mask++)
        {
            bool[,] candidate = ApplyMask(baseModules, isFunction, mask);
            DrawFormatBits(candidate, mask);
            int penalty = ComputePenalty(candidate);
            if (penalty < bestPenalty)
            {
                bestPenalty = penalty;
                bestMask = mask;
                bestModules = candidate;
            }
        }

        _ = bestMask;
        return new QrCodeMatrix(spec.Version, size, bestModules, payload);
    }

    public DrawingImage RenderImage(QrCodeMatrix matrix, double moduleSize = 4.0, int quietZone = 4)
    {
        ArgumentNullException.ThrowIfNull(matrix);
        double total = (matrix.Size + (quietZone * 2)) * moduleSize;

        DrawingGroup group = new();
        group.Children.Add(new GeometryDrawing(Brushes.White, null, new RectangleGeometry(new Rect(0, 0, total, total))));

        StreamGeometry darkGeometry = new();
        using (StreamGeometryContext ctx = darkGeometry.Open())
        {
            for (int r = 0; r < matrix.Size; r++)
            {
                for (int c = 0; c < matrix.Size; c++)
                {
                    if (!matrix.Modules[r, c])
                    {
                        continue;
                    }

                    double x = (c + quietZone) * moduleSize;
                    double y = (r + quietZone) * moduleSize;
                    ctx.BeginFigure(new Point(x, y), isFilled: true, isClosed: true);
                    ctx.LineTo(new Point(x + moduleSize, y), false, false);
                    ctx.LineTo(new Point(x + moduleSize, y + moduleSize), false, false);
                    ctx.LineTo(new Point(x, y + moduleSize), false, false);
                }
            }
        }

        darkGeometry.Freeze();
        group.Children.Add(new GeometryDrawing(Brushes.Black, null, darkGeometry));
        group.Freeze();

        DrawingImage image = new(group);
        image.Freeze();
        return image;
    }

    private static VersionSpec SelectVersion(int byteLength)
    {
        int requiredDataBytes = ((4 + 8 + (byteLength * 8) + 4) + 7) / 8;
        foreach (VersionSpec spec in Specs)
        {
            if (requiredDataBytes <= spec.DataCodewords)
            {
                return spec;
            }
        }

        throw new ArgumentException("حجم محتوى رمز QR يتجاوز الحد المعتمد للقسائم.");
    }

    private static byte[] BuildDataCodewords(byte[] data, int capacityBytes)
    {
        List<bool> bits = new(capacityBytes * 8);
        AppendBits(bits, 0b0100, 4); // Byte mode
        AppendBits(bits, data.Length, 8);
        foreach (byte b in data)
        {
            AppendBits(bits, b, 8);
        }

        int maxBits = capacityBytes * 8;
        int terminator = Math.Min(4, maxBits - bits.Count);
        AppendBits(bits, 0, terminator);
        while (bits.Count % 8 != 0)
        {
            bits.Add(false);
        }

        byte[] codewords = new byte[capacityBytes];
        int byteIndex = 0;
        for (int i = 0; i < bits.Count; i += 8)
        {
            byte value = 0;
            for (int b = 0; b < 8; b++)
            {
                value = (byte)((value << 1) | (bits[i + b] ? 1 : 0));
            }

            codewords[byteIndex++] = value;
        }

        byte pad = 0xEC;
        while (byteIndex < capacityBytes)
        {
            codewords[byteIndex++] = pad;
            pad = pad == 0xEC ? (byte)0x11 : (byte)0xEC;
        }

        return codewords;
    }

    private static byte[] InterleaveWithErrorCorrection(byte[] dataCodewords, VersionSpec spec)
    {
        int blockDataLength = spec.DataCodewords / spec.Blocks;
        byte[][] dataBlocks = new byte[spec.Blocks][];
        byte[][] ecBlocks = new byte[spec.Blocks][];
        byte[] generator = ReedSolomonGenerator(spec.EcPerBlock);

        for (int i = 0; i < spec.Blocks; i++)
        {
            dataBlocks[i] = new byte[blockDataLength];
            Array.Copy(dataCodewords, i * blockDataLength, dataBlocks[i], 0, blockDataLength);
            ecBlocks[i] = ComputeReedSolomon(dataBlocks[i], generator);
        }

        byte[] result = new byte[spec.TotalCodewords];
        int pos = 0;
        for (int i = 0; i < blockDataLength; i++)
        {
            for (int b = 0; b < spec.Blocks; b++)
            {
                result[pos++] = dataBlocks[b][i];
            }
        }

        for (int i = 0; i < spec.EcPerBlock; i++)
        {
            for (int b = 0; b < spec.Blocks; b++)
            {
                result[pos++] = ecBlocks[b][i];
            }
        }

        return result;
    }

    private static byte[] ReedSolomonGenerator(int degree)
    {
        byte[] result = new byte[degree];
        result[degree - 1] = 1;
        byte root = 1;
        for (int i = 0; i < degree; i++)
        {
            for (int j = 0; j < degree; j++)
            {
                result[j] = GfMultiply(result[j], root);
                if (j + 1 < degree)
                {
                    result[j] ^= result[j + 1];
                }
            }

            root = GfMultiply(root, 0x02);
        }

        return result;
    }

    private static byte[] ComputeReedSolomon(byte[] data, byte[] generator)
    {
        byte[] result = new byte[generator.Length];
        foreach (byte b in data)
        {
            byte factor = (byte)(b ^ result[0]);
            Array.Copy(result, 1, result, 0, result.Length - 1);
            result[^1] = 0;
            for (int i = 0; i < generator.Length; i++)
            {
                result[i] ^= GfMultiply(generator[i], factor);
            }
        }

        return result;
    }

    private static byte GfMultiply(byte x, byte y)
    {
        int z = 0;
        for (int i = 7; i >= 0; i--)
        {
            z = (z << 1) ^ ((z >> 7) * 0x11D);
            z ^= ((y >> i) & 1) * x;
        }

        return (byte)z;
    }

    private static void DrawFunctionPatterns(bool[,] modules, bool[,] isFunction, VersionSpec spec)
    {
        int size = modules.GetLength(0);
        for (int i = 0; i < size; i++)
        {
            SetFunction(modules, isFunction, 6, i, i % 2 == 0);
            SetFunction(modules, isFunction, i, 6, i % 2 == 0);
        }

        DrawFinder(modules, isFunction, 3, 3);
        DrawFinder(modules, isFunction, size - 4, 3);
        DrawFinder(modules, isFunction, 3, size - 4);

        foreach (int r in spec.Alignments)
        {
            foreach (int c in spec.Alignments)
            {
                if ((r == 6 && c == 6) || (r == 6 && c == size - 7) || (r == size - 7 && c == 6))
                {
                    continue;
                }

                DrawAlignment(modules, isFunction, r, c);
            }
        }

        // Reserve format areas and dark module.
        for (int i = 0; i <= 8; i++)
        {
            if (i != 6)
            {
                SetFunction(modules, isFunction, 8, i, false);
                SetFunction(modules, isFunction, i, 8, false);
            }
        }

        for (int i = size - 8; i < size; i++)
        {
            SetFunction(modules, isFunction, 8, i, false);
            SetFunction(modules, isFunction, i, 8, false);
        }

        SetFunction(modules, isFunction, size - 8, 8, true);
    }

    private static void DrawFinder(bool[,] modules, bool[,] isFunction, int centerRow, int centerCol)
    {
        int size = modules.GetLength(0);
        for (int dr = -4; dr <= 4; dr++)
        {
            for (int dc = -4; dc <= 4; dc++)
            {
                int r = centerRow + dr;
                int c = centerCol + dc;
                if (r < 0 || r >= size || c < 0 || c >= size)
                {
                    continue;
                }

                int dist = Math.Max(Math.Abs(dr), Math.Abs(dc));
                SetFunction(modules, isFunction, r, c, dist != 2 && dist != 4);
            }
        }
    }

    private static void DrawAlignment(bool[,] modules, bool[,] isFunction, int centerRow, int centerCol)
    {
        for (int dr = -2; dr <= 2; dr++)
        {
            for (int dc = -2; dc <= 2; dc++)
            {
                int dist = Math.Max(Math.Abs(dr), Math.Abs(dc));
                SetFunction(modules, isFunction, centerRow + dr, centerCol + dc, dist != 1);
            }
        }
    }

    private static void SetFunction(bool[,] modules, bool[,] isFunction, int row, int col, bool dark)
    {
        modules[row, col] = dark;
        isFunction[row, col] = true;
    }

    private static void PlaceDataBits(bool[,] modules, bool[,] isFunction, byte[] data)
    {
        int size = modules.GetLength(0);
        int bitIndex = 0;
        int totalBits = data.Length * 8;
        bool upward = true;

        for (int right = size - 1; right >= 1; right -= 2)
        {
            if (right == 6)
            {
                right = 5;
            }

            for (int vert = 0; vert < size; vert++)
            {
                int row = upward ? size - 1 - vert : vert;
                for (int j = 0; j < 2; j++)
                {
                    int col = right - j;
                    if (isFunction[row, col])
                    {
                        continue;
                    }

                    bool dark = false;
                    if (bitIndex < totalBits)
                    {
                        dark = ((data[bitIndex >> 3] >> (7 - (bitIndex & 7))) & 1) != 0;
                        bitIndex++;
                    }

                    modules[row, col] = dark;
                }
            }

            upward = !upward;
        }
    }

    private static bool[,] ApplyMask(bool[,] baseModules, bool[,] isFunction, int mask)
    {
        int size = baseModules.GetLength(0);
        bool[,] result = new bool[size, size];
        for (int r = 0; r < size; r++)
        {
            for (int c = 0; c < size; c++)
            {
                bool invert = !isFunction[r, c] && (mask switch
                {
                    0 => (r + c) % 2 == 0,
                    1 => r % 2 == 0,
                    2 => c % 3 == 0,
                    3 => (r + c) % 3 == 0,
                    4 => ((r / 2) + (c / 3)) % 2 == 0,
                    5 => ((r * c) % 2) + ((r * c) % 3) == 0,
                    6 => (((r * c) % 2) + ((r * c) % 3)) % 2 == 0,
                    7 => (((r + c) % 2) + ((r * c) % 3)) % 2 == 0,
                    _ => false
                });
                result[r, c] = baseModules[r, c] ^ invert;
            }
        }

        return result;
    }

    private static void DrawFormatBits(bool[,] modules, int mask)
    {
        int size = modules.GetLength(0);
        // ECC Level M format indicator is 00 (0).
        int data = (0b00 << 3) | mask;
        int rem = data;
        for (int i = 0; i < 10; i++)
        {
            rem = (rem << 1) ^ ((rem >> 9) * 0x537);
        }

        int bits = ((data << 10) | rem) ^ 0x5412;

        for (int i = 0; i <= 5; i++)
        {
            modules[8, i] = ((bits >> i) & 1) != 0;
        }

        modules[8, 7] = ((bits >> 6) & 1) != 0;
        modules[8, 8] = ((bits >> 7) & 1) != 0;
        modules[7, 8] = ((bits >> 8) & 1) != 0;
        for (int i = 9; i < 15; i++)
        {
            modules[14 - i, 8] = ((bits >> i) & 1) != 0;
        }

        for (int i = 0; i < 8; i++)
        {
            modules[size - 1 - i, 8] = ((bits >> i) & 1) != 0;
        }

        for (int i = 8; i < 15; i++)
        {
            modules[8, size - 15 + i] = ((bits >> i) & 1) != 0;
        }

        modules[size - 8, 8] = true;
    }

    private static int ComputePenalty(bool[,] modules)
    {
        int size = modules.GetLength(0);
        int penalty = 0;

        for (int r = 0; r < size; r++)
        {
            int run = 1;
            for (int c = 1; c < size; c++)
            {
                if (modules[r, c] == modules[r, c - 1])
                {
                    run++;
                    if (run == 5)
                    {
                        penalty += 3;
                    }
                    else if (run > 5)
                    {
                        penalty++;
                    }
                }
                else
                {
                    run = 1;
                }
            }
        }

        for (int c = 0; c < size; c++)
        {
            int run = 1;
            for (int r = 1; r < size; r++)
            {
                if (modules[r, c] == modules[r - 1, c])
                {
                    run++;
                    if (run == 5)
                    {
                        penalty += 3;
                    }
                    else if (run > 5)
                    {
                        penalty++;
                    }
                }
                else
                {
                    run = 1;
                }
            }
        }

        for (int r = 0; r < size - 1; r++)
        {
            for (int c = 0; c < size - 1; c++)
            {
                bool color = modules[r, c];
                if (color == modules[r, c + 1] && color == modules[r + 1, c] && color == modules[r + 1, c + 1])
                {
                    penalty += 3;
                }
            }
        }

        int darkCount = 0;
        for (int r = 0; r < size; r++)
        {
            for (int c = 0; c < size; c++)
            {
                if (modules[r, c])
                {
                    darkCount++;
                }
            }
        }

        int total = size * size;
        int k = Math.Abs((darkCount * 20) - (total * 10)) / total;
        penalty += k * 10;
        return penalty;
    }

    private static void AppendBits(List<bool> bits, int value, int length)
    {
        for (int i = length - 1; i >= 0; i--)
        {
            bits.Add(((value >> i) & 1) != 0);
        }
    }
}
