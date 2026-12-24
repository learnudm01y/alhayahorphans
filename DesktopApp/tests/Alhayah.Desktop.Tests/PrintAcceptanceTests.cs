using System.Windows;
using System.Windows.Documents;
using System.Windows.Media.Imaging;
using Alhayah.Desktop.Models;
using Alhayah.Desktop.Services;
using Alhayah.Desktop.Services.Printing;
using Alhayah.Desktop.Templates;
using Xunit;

namespace Alhayah.Desktop.Tests;

public sealed class PrintAcceptanceTests
{
    [Theory]
    [InlineData(1.0)]
    [InlineData(1.25)]
    public void A4LayoutMetrics_ProducesFourNonOverlappingCardsWithinSafeMarginsAt100And125Dpi(double dpiScale)
    {
        PrintService service = new(new QrCodeService());
        A4LayoutMetrics metrics = service.ComputeA4LayoutMetrics(dpiScale);

        Assert.Equal(VoucherA4Template.CardsPerPage, metrics.CardBoundsDip.Count);
        Assert.Equal((int)Math.Round(VoucherA4Template.A4WidthDip * dpiScale), metrics.PixelWidth);
        Assert.Equal((int)Math.Round(VoucherA4Template.A4HeightDip * dpiScale), metrics.PixelHeight);

        Rect safeArea = new(
            metrics.SafeMarginDip,
            metrics.SafeMarginDip,
            metrics.PageWidthDip - (metrics.SafeMarginDip * 2),
            metrics.PageHeightDip - (metrics.SafeMarginDip * 2));

        for (int i = 0; i < metrics.CardBoundsDip.Count; i++)
        {
            Rect card = metrics.CardBoundsDip[i];
            Assert.True(safeArea.Contains(card));
            for (int j = i + 1; j < metrics.CardBoundsDip.Count; j++)
            {
                Assert.False(card.IntersectsWith(metrics.CardBoundsDip[j]));
            }
        }
    }

    [Fact]
    public void BuildVoucherDocumentAndPreview_PaginatesFourPerA4SheetAndRendersOffline()
    {
        Exception? failure = null;
        int pageCount = 0;
        int previewWidth125 = 0;
        int previewHeight125 = 0;

        Thread sta = new(() =>
        {
            try
            {
                QrCodeService qr = new();
                PrintService service = new(qr);
                VoucherPrintBundle[] vouchers = Enumerable.Range(1, 5).Select(i =>
                {
                    Guid id = Guid.NewGuid();
                    return new VoucherPrintBundle(
                        VoucherId: id,
                        QrPayload: qr.BuildVoucherPayload(id),
                        DisplaySerial: $"V-2026-{i:D3}",
                        BeneficiaryName: $"أسرة المستفيد رقم {i}",
                        BeneficiaryIdentityNumber: "900000000",
                        BeneficiaryPhone: null,
                        Amount: 150m,
                        CurrencyCode: "ILS",
                        IssuedAtUtc: DateTimeOffset.UtcNow,
                        ExpiresAtUtc: null,
                        BeneficiaryClientUuid: null,
                        BeneficiaryCanonicalId: null,
                        LifecycleState: i % 2 == 0 ? VoucherLifecycleStates.Delivered : VoucherLifecycleStates.IssuedOffline,
                        IsProvisional: false);
                }).ToArray();

                FixedDocument doc = service.BuildVoucherDocument(vouchers);
                pageCount = doc.Pages.Count;

                BitmapSource preview = service.RenderA4Preview(vouchers, dpiScale: 1.25);
                previewWidth125 = preview.PixelWidth;
                previewHeight125 = preview.PixelHeight;
            }
            catch (Exception ex)
            {
                failure = ex;
            }
        });
        sta.SetApartmentState(ApartmentState.STA);
        sta.Start();
        sta.Join();

        Assert.Null(failure);
        Assert.Equal(2, pageCount);
        Assert.Equal((int)Math.Round(VoucherA4Template.A4WidthDip * 1.25), previewWidth125);
        Assert.Equal((int)Math.Round(VoucherA4Template.A4HeightDip * 1.25), previewHeight125);
    }
}
