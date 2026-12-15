package com.aso.app;

import android.app.Application;
import android.content.SharedPreferences;
import android.util.Log;
import androidx.work.Configuration;
import androidx.work.ExistingPeriodicWorkPolicy;
import androidx.work.PeriodicWorkRequest;
import androidx.work.WorkManager;
import java.util.concurrent.TimeUnit;
import org.alhayah.sponsorships.DataSyncDatabaseHelper;
import org.alhayah.sponsorships.DataSyncWorker;
import org.alhayah.sponsorships.NetworkConnectedWorker;

public class AutoUploadApplication extends Application {
    private static final String TAG = "AutoUploadApp";

    @Override
    public void onCreate() {
        super.onCreate();

        WorkManager workManager = null;
        try {
            Configuration config = new Configuration.Builder()
                .setMinimumLoggingLevel(android.util.Log.INFO)
                .build();
            WorkManager.initialize(getApplicationContext(), config);
            workManager = WorkManager.getInstance(getApplicationContext());
        } catch (IllegalStateException e) {
            workManager = WorkManager.getInstance(getApplicationContext());
        }

        UploadDatabaseHelper dbHelper = UploadDatabaseHelper.getInstance(this);

        // ⚠️ كان هنا شرط زمني معطوب: "last_shutdown" يُكتب عند كل إقلاع، لا عند
        // الإغلاق، فالمفتاح يحمل زمن آخر تشغيل. النتيجة أن التحرير كان يُعطَّل
        // تحديداً على الأجهزة النشِطة التي تفتح التطبيق كثيراً — وهي أكثر
        // الأجهزة عرضةً لتعليق الملفات. أُزيل الشرط: التحرير الآن زمني بحت
        // داخل reclaimStaleUploads (لا يمسّ إلا ما توقّف فعلاً).
        SharedPreferences prefs = getSharedPreferences("upload_state", MODE_PRIVATE);
        prefs.edit().putLong("last_start", System.currentTimeMillis()).apply();

        int reclaimed = dbHelper.reclaimStaleUploads() + dbHelper.reclaimStaleProcessing();
        if (reclaimed > 0) {
            Log.w(TAG, "♻️ أُعيد " + reclaimed + " ملف عالق إلى طابور الرفع عند الإقلاع");
        }

        // 🚨 شبكة أمان إضافية: إذا كان هناك ملفات عالقة لكن لا pending،
        // فهذا يعني تجمّد — نُعيد الضبط فوراً.
        int uploadingCount = dbHelper.getFilesByStatus(UploadDatabaseHelper.STATUS_UPLOADING).size();
        int processingCount = dbHelper.getFilesByStatus(UploadDatabaseHelper.STATUS_PROCESSING_SERVER).size();
        int pendingCount = dbHelper.getPendingFilesCount();
        if (pendingCount == 0 && (uploadingCount > 0 || processingCount > 0)) {
            Log.w(TAG, "🚨 [إقلاع] كشف تجمّد: uploading=" + uploadingCount + ", processing=" + processingCount + " — إعادة ضبط طارئة");
            int reset = dbHelper.forceResetStuckFiles();
            if (reset > 0) {
                Log.w(TAG, "✅ أُعيد " + reset + " ملف عالق إلى الطابور");
                pendingCount = dbHelper.getPendingFilesCount();
            }
        }

        // [SmartMedia] شبكة الأمان عند الإقلاع: استرداد ملفات المعالجة المحلية
        // العالقة بعد إيقاف/موت التطبيق وتنظيف الملفات المؤقتة اليتيمة.
        int reclaimedLocal = dbHelper.reclaimStaleLocalProcessing();
        if (reclaimedLocal > 0) {
            Log.w(TAG, "♻️ أُعيد " + reclaimedLocal + " ملفاً عالقاً في المعالجة المحلية إلى الطابور");
        }
        SmartMediaProcessor.cleanupOrphanedTempFiles(this, dbHelper);
        if (dbHelper.getProcessingFilesCount() > 0) {
            UploadTaskScheduler.getInstance(getApplicationContext()).scheduleSmartMediaProcessing();
        }

        int filesCount = dbHelper.getPendingFilesCount();
        if (filesCount > 0) {
            com.aso.app.UploadTaskScheduler.getInstance(getApplicationContext()).startImmediateUpload(true);
        }

        com.aso.app.UploadTaskScheduler.getInstance(getApplicationContext()).scheduleUploadTask();

        // شبكة الأمان الأخيرة: مهمة دورية تُنعش الطابور حتى لو لم يقع أي حدث.
        com.aso.app.UploadTaskScheduler.getInstance(getApplicationContext()).schedulePeriodicUploadSweep();

        // [SmartMedia] مهمة دورية لمعالجة/استرداد الملفات قيد الضغط الذكي.
        com.aso.app.UploadTaskScheduler.getInstance(getApplicationContext()).schedulePeriodicMediaProcessing();

        DataSyncDatabaseHelper dataSyncDbHelper = DataSyncDatabaseHelper.getInstance(this);

        PeriodicWorkRequest periodicDataCheck =
            new PeriodicWorkRequest.Builder(DataSyncWorker.class, 15, TimeUnit.MINUTES)
                .addTag("periodic_data_sync_check")
                .build();
        workManager.enqueueUniquePeriodicWork(
            "periodic_data_sync_check",
            ExistingPeriodicWorkPolicy.KEEP,
            periodicDataCheck
        );

        // 🚀 أتمتة المزامنة بالكامل - تحميل الكفالات والبيانات بشكل دوري ذاتي
        PeriodicWorkRequest periodicSponsorshipsSync =
            new PeriodicWorkRequest.Builder(com.aso.app.SponsorshipSyncWorker.class, 15, TimeUnit.MINUTES)
                .addTag("periodic_sponsorships_sync")
                .build();
        workManager.enqueueUniquePeriodicWork(
            "periodic_sponsorships_sync",
            ExistingPeriodicWorkPolicy.KEEP,
            periodicSponsorshipsSync
        );

        // 🚀 تشغيل مزامنة لمرة واحدة فورا عند إقلاع التطبيق
        androidx.work.OneTimeWorkRequest immediateSponsorshipSync = 
            new androidx.work.OneTimeWorkRequest.Builder(com.aso.app.SponsorshipSyncWorker.class).build();
        workManager.enqueueUniqueWork(
            "FullSyncWork", // Same name as in JS Plugin to prevent duplicates!
            androidx.work.ExistingWorkPolicy.REPLACE,
            immediateSponsorshipSync
        );

        NetworkConnectedWorker.scheduleWork(this);

        // ✨ مراقبة شبكة موحدة: تجمع وظائف NetworkMonitor و DataSyncNetworkMonitor
        com.aso.app.UnifiedNetworkMonitor.getInstance(this).startMonitoring();

        // ── v4 Dual-Run: schedule unified sync alongside v3 (additive only).
        // Unique work "unified_sync_v4" + KEEP prevents a second concurrent worker.
        // v3 jobs above are intentionally left untouched until Phase 7 cutover.
        try {
            com.aso.app.v4.sync.SyncSchedulerV4.schedulePeriodicSync(this);
            Log.i(TAG, "v4 unified sync scheduled (Dual-Run with v3)");
        } catch (Throwable t) {
            Log.e(TAG, "v4 sync scheduling failed (v3 unaffected)", t);
        }

        // ── Phase 7: apply cached legacy_sync_enabled flag (cancels v3 unique
        // works at runtime if server already cut over; no code is deleted).
        try {
            com.aso.app.v4.sync.RemoteConfigManagerV4.applyCachedFlag(this);
        } catch (Throwable t) {
            Log.e(TAG, "remote config apply failed (v3 unaffected)", t);
        }
    }
}
