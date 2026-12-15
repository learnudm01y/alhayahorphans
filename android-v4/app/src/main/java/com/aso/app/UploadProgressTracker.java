package com.aso.app;

import java.util.ArrayDeque;
import java.util.HashMap;
import java.util.Map;
import java.util.Set;

final class UploadProgressTracker {
    private static final long SPEED_WINDOW_MS = 10_000L;

    interface Clock {
        long nowMillis();
    }

    private static final class FileProgress {
        long fileSize;
        int chunkSize;
        long uploadedBytes;
    }

    private static final class Sample {
        final long timestamp;
        final long bytes;

        Sample(long timestamp, long bytes) {
            this.timestamp = timestamp;
            this.bytes = bytes;
        }
    }

    private static final UploadProgressTracker SHARED =
        new UploadProgressTracker(() -> System.currentTimeMillis());

    private final Clock clock;
    private final Map<Long, FileProgress> files = new HashMap<>();
    private final ArrayDeque<Sample> samples = new ArrayDeque<>();

    static UploadProgressTracker shared() {
        return SHARED;
    }

    UploadProgressTracker(Clock clock) {
        this.clock = clock;
    }

    synchronized void synchronizeReceived(long fileId, long fileSize, int chunkSize, Set<Integer> receivedChunks) {
        FileProgress progress = files.get(fileId);
        if (progress == null) {
            progress = new FileProgress();
            files.put(fileId, progress);
        }

        progress.fileSize = fileSize;
        progress.chunkSize = chunkSize;

        long serverUploadedBytes = 0;
        for (int chunkIndex : receivedChunks) {
            long start = (long) chunkIndex * chunkSize;
            if (start >= 0 && start < fileSize) {
                serverUploadedBytes += Math.min(chunkSize, fileSize - start);
            }
        }
        progress.uploadedBytes = Math.max(progress.uploadedBytes, serverUploadedBytes);
    }

    synchronized void recordAcknowledged(long fileId, int chunkIndex, int bytesRead) {
        FileProgress progress = files.get(fileId);
        if (progress == null) return;

        long position = Math.min(progress.fileSize,
            (long) chunkIndex * progress.chunkSize + bytesRead);
        long added = Math.max(0, position - progress.uploadedBytes);
        progress.uploadedBytes = Math.max(progress.uploadedBytes, position);
        if (added > 0) {
            samples.addLast(new Sample(clock.nowMillis(), added));
        }
    }

    synchronized long getUploadedBytes(long fileId) {
        FileProgress progress = files.get(fileId);
        return progress != null ? progress.uploadedBytes : 0;
    }

    synchronized long getSpeedBytesPerSecond() {
        long now = clock.nowMillis();
        while (!samples.isEmpty() && samples.peekFirst().timestamp < now - SPEED_WINDOW_MS) {
            samples.removeFirst();
        }
        if (samples.isEmpty()) return 0;

        long total = 0;
        for (Sample sample : samples) total += sample.bytes;

        long firstTimestamp = samples.peekFirst().timestamp;
        long elapsed = Math.max(0, samples.peekLast().timestamp - firstTimestamp);
        if (elapsed == 0) elapsed = Math.max(0, now - firstTimestamp);
        return elapsed > 0 ? total * 1000L / elapsed : 0;
    }
}
