using Alhayah.Contracts.Domain;
using Alhayah.Contracts.Ipc;
using Alhayah.Desktop.Models;
using Xunit;

namespace Alhayah.Desktop.Tests;

public sealed class MultiDeviceVoucherTests
{
    [Fact]
    public async Task TwoOfflineDevicesIssuingSimultaneously_ProduceDistinctVoucherIdsAndQrCodes()
    {
        await using VoucherHarness deviceA = await VoucherHarness.CreateAsync("device-a");
        await using VoucherHarness deviceB = await VoucherHarness.CreateAsync("device-b");

        VoucherRecord voucherA = await VoucherTests.IssueSampleAsync(deviceA);
        VoucherRecord voucherB = await VoucherTests.IssueSampleAsync(deviceB);

        Assert.NotEqual(voucherA.VoucherId, voucherB.VoucherId);
        Assert.NotEqual(voucherA.QrPayload, voucherB.QrPayload);
    }

    [Fact]
    public async Task DuplicateOfflineRedemptionAcrossTwoDevices_BecomesCriticalFinancialConflictOnSync()
    {
        await using VoucherHarness deviceA = await VoucherHarness.CreateAsync("device-a");
        await using VoucherHarness deviceB = await VoucherHarness.CreateAsync("device-b");

        // Voucher synced to both devices before both go offline.
        VoucherRecord issuedOnA = await VoucherTests.IssueSampleAsync(deviceA);
        deviceA.SimulateSyncSerialReassignment(issuedOnA.VoucherId, "VCH-000501");
        RepositoryEntity syncedVoucher = deviceA.Rows[issuedOnA.VoucherId];
        deviceB.SeedSyncedVoucher(syncedVoucher);

        VoucherRecord openedOnA = await deviceA.Service.OpenAsync(issuedOnA.VoucherId);
        VoucherRecord openedOnB = await deviceB.Service.OpenAsync(issuedOnA.VoucherId);

        // Both devices redeem offline -> both initially marked provisional.
        VoucherOperationResult redeemA = await deviceA.Service.RedeemAsync(openedOnA, "DEV-A-01");
        VoucherOperationResult redeemB = await deviceB.Service.RedeemAsync(openedOnB, "DEV-B-01");

        Assert.True(redeemA.Committed);
        Assert.True(redeemA.IsProvisional);
        Assert.True(redeemB.Committed);
        Assert.True(redeemB.IsProvisional);

        // When sync runs, Device A wins and Device B's duplicate redemption is held as a critical conflict.
        deviceA.SyncStates[redeemA.OperationRecord!.ClientUuid] = SyncStateCodes.Sent;
        deviceB.MarkRedemptionConflict(redeemB.OperationRecord!.ClientUuid);

        VoucherRecord afterSyncA = await deviceA.Service.OpenAsync(issuedOnA.VoucherId);
        VoucherRecord afterSyncB = await deviceB.Service.OpenAsync(issuedOnA.VoucherId);

        Assert.Equal(VoucherLifecycleStates.RedeemedConfirmed, afterSyncA.LifecycleState);
        Assert.Equal(VoucherLifecycleStates.RedemptionConflict, afterSyncB.LifecycleState);
        Assert.True(afterSyncB.IsRedemptionConflict);
        Assert.False(afterSyncB.IsRedemptionProvisional);

        // Attempting to redeem again on Device B while in conflict is blocked.
        VoucherOperationResult retryOnB = await deviceB.Service.RedeemAsync(afterSyncB, "DEV-B-02");
        Assert.False(retryOnB.Committed);
        Assert.True(retryOnB.IsConflict);
        Assert.Equal("redemption_conflict", retryOnB.ErrorCode);
    }
}
