<?php

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    /**
     * استعادة كلمة المرور معطّلة مؤقتًا: الإنتاج على MAIL_HOST=mailpit فكان الإرسال
     * يفجّر TransportException وصفحة 500، وإعادة التعيين تتم من لوحة الإدارة.
     * عند ضبط MAIL_* تُرجَع مسارات routes/auth.php وتُستعاد نسخة Breeze الأصلية من هذا الملف.
     */
    public function test_forgot_password_screen_redirects_back_to_login(): void
    {
        $this->assertFalse(Route::has('password.request'));

        $this->get('/forgot-password')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
    }

    public function test_no_reset_notification_is_ever_sent(): void
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => 'someone@example.com'])
            ->assertRedirect(route('login'));

        Notification::assertNothingSent();
    }

    public function test_reset_password_screen_redirects_back_to_login(): void
    {
        $this->get('/reset-password/some-token')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->post('/reset-password', ['token' => 'some-token'])
            ->assertRedirect(route('login'));
    }

    public function test_login_page_no_longer_offers_password_recovery(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('نسيت كلمة المرور', false);
    }
}
