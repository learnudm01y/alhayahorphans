package com.aso.app;

import static org.junit.Assert.assertEquals;

import org.junit.Test;

public class UploadTransferPolicyTest {
    private static final int KIB = 1024;
    private static final int MIB = 1024 * KIB;

    @Test
    public void nominalFastWifiDoesNotStartWithAFourMegabyteChunk() {
        assertEquals(MIB, UploadTransferPolicy.initialChunkSize(4 * MIB, 0));
    }

    @Test
    public void aWeakLinkKeepsItsSmallerChunkSize() {
        assertEquals(256 * KIB, UploadTransferPolicy.initialChunkSize(256 * KIB, 0));
    }

    @Test
    public void aTimeoutHalvesTheNextChunkSize() {
        assertEquals(512 * KIB, UploadTransferPolicy.afterTimeout(MIB));
    }

    @Test
    public void repeatedTimeoutsNeverGoBelowTheResumableMinimum() {
        assertEquals(256 * KIB, UploadTransferPolicy.afterTimeout(256 * KIB));
    }

    @Test
    public void aMeasuredFastSuccessCanGrowTheNextChunkGradually() {
        assertEquals(2 * MIB, UploadTransferPolicy.afterSuccess(MIB, MIB, 8_000));
    }

    @Test
    public void aSlowSuccessfulChunkDoesNotGrowTheNextChunk() {
        assertEquals(MIB, UploadTransferPolicy.afterSuccess(MIB, MIB, 80_000));
    }

    @Test
    public void aSmallFinalChunkDoesNotProveThatTheLinkIsFast() {
        assertEquals(MIB, UploadTransferPolicy.afterSuccess(MIB, 16 * KIB, 100));
    }

    @Test
    public void httpRequestTimeoutUsesTheSameShrinkingPathAsASocketTimeout() {
        assertEquals(true, UploadTransferPolicy.isTimeoutResponse(408));
        assertEquals(false, UploadTransferPolicy.isTimeoutResponse(429));
    }

    @Test
    public void aResumableFileKeepsItsChunkSizeThroughTheFirstTimeout() {
        assertEquals(MIB, UploadTransferPolicy.fileChunkSizeAfterTimeout(MIB, 1));
        assertEquals(512 * KIB, UploadTransferPolicy.fileChunkSizeAfterTimeout(MIB, 2));
    }

    @Test
    public void anAlreadyChosenFileChunkSizeOverridesTheGeneralNetworkChoice() {
        assertEquals(2 * MIB, UploadTransferPolicy.fileChunkSize(2 * MIB, 256 * KIB));
        assertEquals(256 * KIB, UploadTransferPolicy.fileChunkSize(0, 256 * KIB));
    }

    @Test
    public void measuredGrowthIsCappedAtFourMegabytes() {
        assertEquals(4 * MIB, UploadTransferPolicy.afterSuccess(4 * MIB, 4 * MIB, 30_000));
    }
}
