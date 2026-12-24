using System.Globalization;
using System.Printing;
using System.Windows;
using System.Windows.Controls;
using System.Windows.Documents;
using System.Windows.Markup;
using System.Windows.Media;
using System.Windows.Media.Imaging;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Templates;

namespace Alhayah.Desktop.Services.Printing;

public sealed record A4LayoutMetrics(
    double DpiScale,
    double PageWidthDip,
    double PageHeightDip,
    double SafeMarginDip,
    int PixelWidth,
    int PixelHeight,
    IReadOnlyList<Rect> CardBoundsDip);

public interface IPrintService
{
    FixedDocument BuildVoucherDocument(IReadOnlyList<VoucherPrintBundle> vouchers);
    BitmapSource RenderA4Preview(IReadOnlyList<VoucherPrintBundle> vouchers, double dpiScale = 1.0);
    bool PrintVouchers(IReadOnlyList<VoucherPrintBundle> vouchers, bool showDialog = true, string? documentTitle = null);
    A4LayoutMetrics ComputeA4LayoutMetrics(double dpiScale = 1.0);
}

/// <summary>
/// Offline WPF printing and A4 4-voucher preview service honoring safe margins,
/// RTL Arabic layout, high-DPI scaling (100% / 125%+), and Windows printer settings.
/// </summary>
public sealed class PrintService(IQrCodeService qrService) : IPrintService
{
    private readonly IQrCodeService _qrService = qrService ?? throw new ArgumentNullException(nameof(qrService));

    public A4LayoutMetrics ComputeA4LayoutMetrics(double dpiScale = 1.0)
    {
        if (dpiScale <= 0 || double.IsNaN(dpiScale) || double.IsInfinity(dpiScale))
        {
            throw new ArgumentOutOfRangeException(nameof(dpiScale));
        }

        double innerWidth = VoucherA4Template.A4WidthDip - (VoucherA4Template.SafeMarginDip * 2);
        double innerHeight = VoucherA4Template.A4HeightDip - (VoucherA4Template.SafeMarginDip * 2);
        double cellWidth = innerWidth / 2.0;
        double cellHeight = innerHeight / 2.0;
        double cardMargin = 8.0;

        List<Rect> bounds = new(VoucherA4Template.CardsPerPage);
        for (int row = 0; row < 2; row++)
        {
            for (int col = 0; col < 2; col++)
            {
                // RTL placement: column 0 is on the right half.
                double x = VoucherA4Template.SafeMarginDip + ((1 - col) * cellWidth) + cardMargin;
                double y = VoucherA4Template.SafeMarginDip + (row * cellHeight) + cardMargin;
                bounds.Add(new Rect(x, y, cellWidth - (cardMargin * 2), cellHeight - (cardMargin * 2)));
            }
        }

        int pixelWidth = (int)Math.Round(VoucherA4Template.A4WidthDip * dpiScale);
        int pixelHeight = (int)Math.Round(VoucherA4Template.A4HeightDip * dpiScale);
        return new A4LayoutMetrics(
            dpiScale,
            VoucherA4Template.A4WidthDip,
            VoucherA4Template.A4HeightDip,
            VoucherA4Template.SafeMarginDip,
            pixelWidth,
            pixelHeight,
            bounds);
    }

    public FixedDocument BuildVoucherDocument(IReadOnlyList<VoucherPrintBundle> vouchers)
    {
        ArgumentNullException.ThrowIfNull(vouchers);
        if (vouchers.Count == 0)
        {
            throw new ArgumentException("At least one voucher is required for printing.", nameof(vouchers));
        }

        Size pageSize = new(VoucherA4Template.A4WidthDip, VoucherA4Template.A4HeightDip);
        FixedDocument document = new();
        document.DocumentPaginator.PageSize = pageSize;

        for (int offset = 0; offset < vouchers.Count; offset += VoucherA4Template.CardsPerPage)
        {
            IReadOnlyList<VoucherPrintCard> cards = vouchers
                .Skip(offset)
                .Take(VoucherA4Template.CardsPerPage)
                .Select(CreateCard)
                .ToArray();

            VoucherA4Template sheet = new();
            sheet.BindCards(cards);
            sheet.Measure(pageSize);
            sheet.Arrange(new Rect(pageSize));
            sheet.UpdateLayout();

            FixedPage fixedPage = new()
            {
                Width = pageSize.Width,
                Height = pageSize.Height,
                FlowDirection = FlowDirection.RightToLeft
            };
            fixedPage.Children.Add(sheet);
            fixedPage.Measure(pageSize);
            fixedPage.Arrange(new Rect(pageSize));
            fixedPage.UpdateLayout();

            PageContent pageContent = new();
            ((IAddChild)pageContent).AddChild(fixedPage);
            document.Pages.Add(pageContent);
        }

        return document;
    }

    public BitmapSource RenderA4Preview(IReadOnlyList<VoucherPrintBundle> vouchers, double dpiScale = 1.0)
    {
        ArgumentNullException.ThrowIfNull(vouchers);
        if (vouchers.Count == 0)
        {
            throw new ArgumentException("At least one voucher is required for preview.", nameof(vouchers));
        }

        A4LayoutMetrics metrics = ComputeA4LayoutMetrics(dpiScale);
        IReadOnlyList<VoucherPrintCard> firstSheetCards = vouchers
            .Take(VoucherA4Template.CardsPerPage)
            .Select(CreateCard)
            .ToArray();

        Size pageSize = new(metrics.PageWidthDip, metrics.PageHeightDip);
        VoucherA4Template sheet = new();
        sheet.BindCards(firstSheetCards);
        sheet.Measure(pageSize);
        sheet.Arrange(new Rect(pageSize));
        sheet.UpdateLayout();

        double dpi = 96.0 * dpiScale;
        RenderTargetBitmap bitmap = new(metrics.PixelWidth, metrics.PixelHeight, dpi, dpi, PixelFormats.Pbgra32);
        bitmap.Render(sheet);
        bitmap.Freeze();
        return bitmap;
    }

    public bool PrintVouchers(IReadOnlyList<VoucherPrintBundle> vouchers, bool showDialog = true, string? documentTitle = null)
    {
        FixedDocument document = BuildVoucherDocument(vouchers);
        PrintDialog dialog = new();
        try
        {
            dialog.PrintTicket.PageMediaSize = new PageMediaSize(PageMediaSizeName.ISOA4);
            dialog.PrintTicket.PageOrientation = PageOrientation.Portrait;
        }
        catch (PrintSystemException)
        {
            // Keep default Windows printer ticket when no local A4 driver is installed.
        }

        if (showDialog && dialog.ShowDialog() != true)
        {
            return false;
        }

        string title = string.IsNullOrWhiteSpace(documentTitle)
            ? $"قسائم جمعية الحياة ({vouchers.Count})"
            : documentTitle;
        dialog.PrintDocument(document.DocumentPaginator, title);
        return true;
    }

    private VoucherPrintCard CreateCard(VoucherPrintBundle bundle)
    {
        string qrPayload = string.IsNullOrWhiteSpace(bundle.QrPayload)
            ? _qrService.BuildVoucherPayload(bundle.VoucherId)
            : bundle.QrPayload;
        ImageSource qrImage = _qrService.RenderImage(_qrService.Encode(qrPayload));
        string serial = string.IsNullOrWhiteSpace(bundle.DisplaySerial) ? "دون رقم تسلسلي بعد" : $"رقم {bundle.DisplaySerial}";
        string amount = $"{bundle.Amount.ToString("0.00", CultureInfo.InvariantCulture)} {bundle.CurrencyCode}";
        string issuedAt = bundle.IssuedAtUtc.ToUniversalTime().ToString("yyyy-MM-dd HH:mm", CultureInfo.InvariantCulture);
        string status = bundle.LifecycleState == VoucherLifecycleStates.Delivered ? "مُسلّمة للمستفيد" : "صادرة محلياً (جاهزة للتسليم)";
        string shortId = bundle.VoucherId.ToString("D")[..13].ToUpperInvariant();

        return new VoucherPrintCard(
            bundle.VoucherId,
            shortId,
            serial,
            bundle.BeneficiaryName,
            amount,
            issuedAt,
            status,
            qrPayload,
            qrImage);
    }
}
