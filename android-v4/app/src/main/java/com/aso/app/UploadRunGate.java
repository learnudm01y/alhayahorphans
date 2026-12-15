package com.aso.app;

import java.util.concurrent.atomic.AtomicBoolean;
import java.util.concurrent.atomic.AtomicLong;

final class UploadRunGate {
    private static final AtomicBoolean ACTIVE = new AtomicBoolean(false);
    private static final AtomicLong ACQUIRED_AT = new AtomicLong(0);

    /** أقصى مدة لاحتجاز البوابة قبل إطلاقها قسراً (١٥ دقيقة). */
    private static final long MAX_HOLD_MS = 15 * 60 * 1000L;

    private UploadRunGate() {
    }

    static boolean tryAcquire() {
        // إذا كانت البوابة محتجزة منذ أكثر من MAX_HOLD_MS، نُطلقها قسراً.
        // هذا يمنع تجمّد الطابور إذا علِق عامل ولم يُطلق البوابة.
        long heldFor = System.currentTimeMillis() - ACQUIRED_AT.get();
        if (ACTIVE.get() && heldFor > MAX_HOLD_MS) {
            android.util.Log.w("UploadRunGate", "🚨 [طوارئ] البوابة محتجزة منذ " + (heldFor / 1000) + " ثانية — إطلاق قسري");
            ACTIVE.set(false);
        }
        boolean acquired = ACTIVE.compareAndSet(false, true);
        if (acquired) {
            ACQUIRED_AT.set(System.currentTimeMillis());
        }
        return acquired;
    }

    static void release() {
        ACTIVE.set(false);
        ACQUIRED_AT.set(0);
    }
}
