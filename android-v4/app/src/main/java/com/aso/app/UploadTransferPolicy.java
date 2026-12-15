package com.aso.app;

final class UploadTransferPolicy {
    private static final int MIN_CHUNK_SIZE = 256 * 1024;
    private static final int INITIAL_CHUNK_SIZE = 1024 * 1024;
    private static final int MAX_CHUNK_SIZE = 4 * 1024 * 1024;
    private static final int GROWTH_THRESHOLD_BYTES_PER_SECOND = 64 * 1024;

    private UploadTransferPolicy() {
    }

    static int initialChunkSize(int networkChunkSize, int storedChunkSize) {
        if (storedChunkSize <= 0) {
            return Math.min(networkChunkSize, INITIAL_CHUNK_SIZE);
        }
        return Math.min(Math.max(storedChunkSize, MIN_CHUNK_SIZE), Math.min(networkChunkSize, MAX_CHUNK_SIZE));
    }

    static boolean isTimeoutResponse(int statusCode) {
        return statusCode == 408;
    }

    static int fileChunkSize(int storedFileChunkSize, int initialChunkSize) {
        return storedFileChunkSize > 0 ? storedFileChunkSize : initialChunkSize;
    }

    static int fileChunkSizeAfterTimeout(int currentChunkSize, int timeoutCount) {
        if (timeoutCount == 1) {
            return currentChunkSize;
        }
        return afterTimeout(currentChunkSize);
    }

    static int afterTimeout(int currentChunkSize) {
        return Math.max(MIN_CHUNK_SIZE, currentChunkSize / 2);
    }

    static int afterSuccess(int currentChunkSize, int bytesRead, long elapsedMs) {
        if (bytesRead == currentChunkSize && elapsedMs > 0
            && bytesRead * 1000L / elapsedMs >= GROWTH_THRESHOLD_BYTES_PER_SECOND) {
            return Math.min(MAX_CHUNK_SIZE, currentChunkSize * 2);
        }
        return currentChunkSize;
    }
}
