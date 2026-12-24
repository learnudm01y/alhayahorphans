using System.Windows.Controls;
using System.Windows.Media;

namespace Alhayah.Desktop.Templates;

public sealed record VoucherPrintCard(
    Guid VoucherId,
    string VoucherIdShort,
    string SerialDisplay,
    string BeneficiaryName,
    string AmountDisplay,
    string IssuedAtDisplay,
    string StatusDisplay,
    string QrPayload,
    ImageSource QrImage);

public partial class VoucherA4Template : UserControl
{
    public const double A4WidthDip = 793.7;
    public const double A4HeightDip = 1122.5;
    public const double SafeMarginDip = 28.0;
    public const int CardsPerPage = 4;

    public VoucherA4Template()
    {
        InitializeComponent();
    }

    public void BindCards(IReadOnlyList<VoucherPrintCard> cards)
    {
        ArgumentNullException.ThrowIfNull(cards);
        if (cards.Count > CardsPerPage)
        {
            throw new ArgumentOutOfRangeException(nameof(cards), $"A4 voucher sheet supports at most {CardsPerPage} vouchers per page.");
        }

        CardsControl.ItemsSource = cards;
    }
}
