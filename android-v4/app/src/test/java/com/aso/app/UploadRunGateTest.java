package com.aso.app;

import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertTrue;

import org.junit.Test;

public class UploadRunGateTest {
    @Test
    public void releasingTheRunAllowsTheNextScheduledRunToContinue() {
        UploadRunGate.release();
        try {
            assertTrue(UploadRunGate.tryAcquire());
        } finally {
            UploadRunGate.release();
        }

        try {
            assertTrue(UploadRunGate.tryAcquire());
        } finally {
            UploadRunGate.release();
        }
    }

    @Test
    public void aSecondUploadRunCannotOverlapTheActiveRun() {
        UploadRunGate.release();
        try {
            assertTrue(UploadRunGate.tryAcquire());
            assertFalse(UploadRunGate.tryAcquire());
        } finally {
            UploadRunGate.release();
        }
    }
}
