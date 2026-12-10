<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // لا تسجيل عام: أي حساب يُنشأ هنا يدخل مباشرة بلوحة user بلا توثيق بريد،
    // لأن App\Models\User لا يطبّق MustVerifyEmail. التسجيل الوحيد هو generalRegistration.
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
                ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store'])
                ->middleware('throttle:10,1');

    // استعادة كلمة المرور معطّلة مؤقتًا: الإنتاج ما زال على MAIL_HOST=mailpit، فإرسال الرابط
    // يفجّر TransportException وصفحة 500. إعادة التعيين تتم من لوحة الإدارة
    // (الصلاحيات → تعديل المستخدم → كلمة المرور). تُرجَع المسارات الأربعة باسميها
    // password.request / password.email / password.reset / password.store بعد ضبط MAIL_*.
    Route::match(['get', 'post'], 'forgot-password', function () {
        return redirect()->route('login')->withErrors([
            'email' => 'استعادة كلمة المرور معطّلة مؤقتًا. تواصل مع الإدارة لإعادة تعيين كلمة المرور.',
        ]);
    })->middleware('throttle:10,1');

    Route::match(['get', 'post'], 'reset-password/{token?}', function () {
        return redirect()->route('login')->withErrors([
            'email' => 'رابط إعادة التعيين لم يعد صالحًا. تواصل مع الإدارة.',
        ]);
    });
});

Route::middleware('auth')->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
                ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
                ->middleware(['signed', 'throttle:6,1'])
                ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
                ->middleware('throttle:6,1')
                ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
                ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
                ->name('logout');
});
