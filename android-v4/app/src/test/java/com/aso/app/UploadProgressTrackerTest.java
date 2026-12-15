package com.aso.app;

import static org.junit.Assert.assertEquals;

import java.util.Arrays;
import java.util.Collections;
import java.util.HashSet;
import org.junit.Test;

public class UploadProgressTrackerTest {
    private static final int KIB = 1024;
    private static final int MIB = 1024 * KIB;

    @Test
    public void restoredServerChunksCountAsProgressWithoutCreatingFalseSpeed() {
        UploadProgressTracker tracker = new UploadProgressTracker(() -> 1_000L);

        tracker.synchronizeReceived(7, 10 * MIB, MIB, new HashSet<>(Arrays.asList(0, 1)));

        assertEquals(2 * MIB, tracker.getUploadedBytes(7));
        assertEquals(0, tracker.getSpeedBytesPerSecond());
    }

    @Test
    public void parallelChunkAcknowledgementsProduceAnAggregateSpeed() {
        long[] now = {1_000L};
        UploadProgressTracker tracker = new UploadProgressTracker(() -> now[0]);
        tracker.synchronizeReceived(7, 2 * MIB, MIB, Collections.emptySet());
        tracker.synchronizeReceived(8, 2 * MIB, MIB, Collections.emptySet());

        tracker.recordAcknowledged(7, 0, MIB);
        now[0] = 3_000L;
        tracker.recordAcknowledged(8, 0, MIB);

        assertEquals(2 * MIB, tracker.getUploadedBytes(7) + tracker.getUploadedBytes(8));
        assertEquals(MIB, tracker.getSpeedBytesPerSecond());
    }

    @Test
    public void acknowledgingTheSamePositionAgainDoesNotDoubleCountBytes() {
        long[] now = {1_000L};
        UploadProgressTracker tracker = new UploadProgressTracker(() -> now[0]);
        tracker.synchronizeReceived(7, 2 * MIB, MIB, Collections.emptySet());

        tracker.recordAcknowledged(7, 0, MIB);
        now[0] = 3_000L;
        tracker.recordAcknowledged(7, 0, MIB);
        tracker.recordAcknowledged(7, 1, MIB);

        assertEquals(2 * MIB, tracker.getUploadedBytes(7));
        assertEquals(MIB, tracker.getSpeedBytesPerSecond());
    }

    @Test
    public void synchronizingServerChunksDoesNotEraseKnownAcknowledgedBytes() {
        UploadProgressTracker tracker = new UploadProgressTracker(() -> 1_000L);
        tracker.synchronizeReceived(7, 2 * MIB, MIB, Collections.emptySet());
        tracker.recordAcknowledged(7, 0, MIB);

        tracker.synchronizeReceived(7, 2 * MIB, MIB, Collections.emptySet());

        assertEquals(MIB, tracker.getUploadedBytes(7));
    }

    @Test
    public void speedReturnsToZeroAfterTheMeasurementWindowExpires() {
        long[] now = {1_000L};
        UploadProgressTracker tracker = new UploadProgressTracker(() -> now[0]);
        tracker.synchronizeReceived(7, 2 * MIB, MIB, Collections.emptySet());

        tracker.recordAcknowledged(7, 0, MIB);
        now[0] = 3_000L;
        tracker.recordAcknowledged(7, 1, MIB);
        now[0] = 14_000L;

        assertEquals(0, tracker.getSpeedBytesPerSecond());
    }
}
