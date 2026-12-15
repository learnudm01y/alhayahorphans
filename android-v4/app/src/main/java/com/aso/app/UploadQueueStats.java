package com.aso.app;

import java.util.List;

final class UploadQueueStats {
    private UploadQueueStats() {}

    static final class Stats {
        final long queueTotalBytes;
        final long uploadedQueueBytes;
        final long uploadSpeedBps;

        Stats(long queueTotalBytes, long uploadedQueueBytes, long uploadSpeedBps) {
            this.queueTotalBytes = queueTotalBytes;
            this.uploadedQueueBytes = uploadedQueueBytes;
            this.uploadSpeedBps = uploadSpeedBps;
        }
    }

    static boolean shouldRequestNextRun(boolean sawFailure, boolean hasQueuedFiles) {
        return sawFailure || hasQueuedFiles;
    }

    static Stats aggregate(List<UploadDatabaseHelper.UploadItem> items, UploadProgressTracker tracker) {
        long totalBytes = 0;
        long uploadedBytes = 0;

        for (UploadDatabaseHelper.UploadItem item : items) {
            long effectiveSize = effectiveSize(item);
            totalBytes += effectiveSize;
            uploadedBytes += Math.min(effectiveSize, tracker.getUploadedBytes(item.id));
        }

        return new Stats(totalBytes, uploadedBytes, tracker.getSpeedBytesPerSecond());
    }

    private static long effectiveSize(UploadDatabaseHelper.UploadItem item) {
        if (item.processedSize > 0) {
            return item.processedSize;
        }
        return Math.max(0, item.originalSize);
    }
}
