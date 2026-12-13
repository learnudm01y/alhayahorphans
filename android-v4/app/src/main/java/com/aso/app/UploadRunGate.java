package com.aso.app;

import java.util.concurrent.atomic.AtomicBoolean;

final class UploadRunGate {
    private static final AtomicBoolean ACTIVE = new AtomicBoolean(false);

    private UploadRunGate() {
    }

    static boolean tryAcquire() {
        return ACTIVE.compareAndSet(false, true);
    }

    static void release() {
        ACTIVE.set(false);
    }
}
