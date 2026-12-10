<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     */
    protected function redirectTo(Request $request): ?string
    {
        if ($request->expectsJson()) {
            return null;
        }

        // حساب البوابة بريده رقم هوية لا يمرّ من قاعدة 'email' في نموذج الموظفين،
        // وكلمة مروره عشوائية: إرساله إلى /login يعني طريقاً مسدوداً عند انتهاء جلسته.
        if ($request->is('user', 'user/*', 'profile', 'profile/*')) {
            return route('user.login.page.index');
        }

        return route('login');
    }
}
