package com.aso.app;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertTrue;

import android.content.Context;
import android.database.Cursor;
import androidx.test.ext.junit.runners.AndroidJUnit4;
import androidx.test.platform.app.InstrumentationRegistry;
import java.io.File;
import org.junit.After;
import org.junit.Before;
import org.junit.Test;
import org.junit.runner.RunWith;

@RunWith(AndroidJUnit4.class)
public class UploadDatabaseHelperTest {
    private Context context;
    private String databaseName;
    private UploadDatabaseHelper dbHelper;

    @Before
    public void createIsolatedDatabase() {
        context = InstrumentationRegistry.getInstrumentation().getTargetContext();
        databaseName = "upload_queue_test_" + System.nanoTime() + ".db";
        File databaseFile = context.getDatabasePath(databaseName);
        databaseFile.delete();
        dbHelper = new UploadDatabaseHelper(context, databaseName);
    }

    @After
    public void removeTestDatabase() {
        if (dbHelper != null) {
            dbHelper.close();
        }
        context.deleteDatabase(databaseName);
    }

    @Test
    public void aDirectlyQueuedFileKeepsItsKnownSize() {
        long fileId = dbHelper.addFileToQueue(
            "/storage/emulated/0/test/photo.jpg",
            "photo.jpg",
            "image/jpeg",
            123,
            "https://example.test/api",
            "test-token",
            "Test Association",
            "Test Person",
            12345L
        );

        assertTrue(fileId > 0);
        assertEquals(12345L, readOriginalSize(fileId));
    }

    private long readOriginalSize(long fileId) {
        Cursor cursor = dbHelper.getReadableDatabase().query(
            "upload_queue",
            new String[]{"original_size"},
            "id = ?",
            new String[]{String.valueOf(fileId)},
            null,
            null,
            null
        );
        try {
            assertTrue(cursor.moveToFirst());
            return cursor.getLong(0);
        } finally {
            cursor.close();
        }
    }
}
