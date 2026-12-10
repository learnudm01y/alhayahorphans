<?php

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    /**
     * لا تسجيل عام: أي حساب يُنشأ هنا يدخل مباشرة بلوحة user، لأن App\Models\User
     * لا يطبّق MustVerifyEmail. التسجيل الوحيد هو generalRegistration على /.
     */
    public function test_public_registration_screen_is_gone(): void
    {
        $this->assertFalse(Route::has('register'));

        $this->get('/register')->assertNotFound();
    }

    public function test_public_registration_submission_is_gone(): void
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertGuest();
    }
}
