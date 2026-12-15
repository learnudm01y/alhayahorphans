package com.aso.app;

import static org.junit.Assert.assertEquals;

import java.util.Arrays;
import java.util.Collections;
import org.junit.Test;

public class UploadQueueStatsTest {
    private static final int KIB = 1024;
    private static final int MIB = 1024 * KIB;

    @Test
    public void usesTheProcessedSizeWhenItIsAvailable() {
        UploadDatabaseHelper.UploadItem item = item(1, 10 * MIB, 3 * MIB);

        UploadQueueStats.Stats stats = UploadQueueStats.aggregate(
            Collections.singletonList(item),
            new UploadProgressTracker(() -> 1_000L)
        );

        assertEquals(3 * MIB, stats.queueTotalBytes);
    }

    @Test
    public void aggregatesBytesAcrossQueuedFilesAndTrackerSpeed() {
        UploadDatabaseHelper.UploadItem first = item(1, 4 * MIB, 0);
        UploadDatabaseHelper.UploadItem second = item(2, 6 * MIB, 0);
        UploadProgressTracker tracker = new UploadProgressTracker(() -> 1_000L);
        tracker.synchronizeReceived(1, 4 * MIB, MIB, Collections.emptySet());
        tracker.synchronizeReceived(2, 6 * MIB, MIB, Collections.emptySet());
        tracker.recordAcknowledged(1, 0, MIB);
        tracker.recordAcknowledged(2, 0, MIB);

        UploadQueueStats.Stats stats = UploadQueueStats.aggregate(Arrays.asList(first, second), tracker);

        assertEquals(10 * MIB, stats.queueTotalBytes);
        assertEquals(2 * MIB, stats.uploadedQueueBytes);
        assertEquals(0, stats.uploadSpeedBps);
    }

    @Test
    public void ignoresFilesWhoseQueueSizeIsUnknownForTheByteTotal() {
        UploadDatabaseHelper.UploadItem item = item(1, 0, 0);

        UploadQueueStats.Stats stats = UploadQueueStats.aggregate(
            Collections.singletonList(item),
            new UploadProgressTracker(() -> 1_000L)
        );

        assertEquals(0, stats.queueTotalBytes);
    }

    @Test
    public void unfinishedQueueRequestsAnotherRunEvenWithoutAFileFailure() {
        assertEquals(true, UploadQueueStats.shouldRequestNextRun(false, true));
        assertEquals(true, UploadQueueStats.shouldRequestNextRun(true, false));
        assertEquals(false, UploadQueueStats.shouldRequestNextRun(false, false));
    }

    private static UploadDatabaseHelper.UploadItem item(long id, long originalSize, long processedSize) {
        UploadDatabaseHelper.UploadItem item = new UploadDatabaseHelper.UploadItem();
        item.id = id;
        item.originalSize = originalSize;
        item.processedSize = processedSize;
        return item;
    }
}
