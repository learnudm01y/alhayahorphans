@php($brandName = 'نظام رعاية الأيتام')
<!DOCTYPE html>
<html lang="ar" dir="rtl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="robots" content="noindex, nofollow">

        <title>{{ $title ?? 'دخول الموظفين' }} — {{ $brandName }}</title>

        <link rel="icon" href="{{ asset('favicon.ico') }}">

        {{-- لا Vite ولا CDN: لا تعتمد شاشة الدخول على npm run build ولا على الشبكة --}}
        <style>
            @font-face {
                font-family: 'Cairo';
                font-weight: 400;
                font-display: swap;
                src: url("{{ asset('fonts/Cairo-Regular.ttf') }}") format('truetype');
            }
            @font-face {
                font-family: 'Cairo';
                font-weight: 700;
                font-display: swap;
                src: url("{{ asset('fonts/Cairo-Bold.ttf') }}") format('truetype');
            }

            :root {
                --brand: #1976d2;
                --brand-dark: #1565c0;
                --brand-soft: #e3eafc;
                --ink: #222;
                --muted: #5b6b7b;
                --ok: #2e7d32;
                --err: #b42318;
                --radius: 12px;
            }

            * { box-sizing: border-box; }

            body {
                margin: 0;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 1.5rem 1rem;
                background: linear-gradient(120deg, #f8fafc 60%, var(--brand-soft) 100%);
                color: var(--ink);
                font-family: 'Cairo', 'Segoe UI', Tahoma, sans-serif;
                overflow-x: hidden;
            }

            .guest-bg { position: fixed; inset: 0; z-index: 0; pointer-events: none; overflow: hidden; }
            .guest-bubble {
                position: absolute;
                border-radius: 50%;
                background: linear-gradient(120deg, var(--brand) 60%, #42a5f5 100%);
                opacity: .13;
                animation: guest-float 12s infinite ease-in-out;
            }
            .guest-bubble:nth-child(1) { width: 60px; height: 60px; top: 12vh; inset-inline-start: 8%; animation-duration: 13s; }
            .guest-bubble:nth-child(2) { width: 38px; height: 38px; top: 68vh; inset-inline-start: 22%; animation-duration: 11s; animation-delay: 2s; }
            .guest-bubble:nth-child(3) { width: 80px; height: 80px; top: 24vh; inset-inline-start: 74%; animation-duration: 15s; animation-delay: 1.5s; }
            .guest-bubble:nth-child(4) { width: 50px; height: 50px; top: 80vh; inset-inline-start: 62%; animation-duration: 12s; animation-delay: 3s; }
            @keyframes guest-float {
                0%, 100% { transform: translateY(0) scale(1); opacity: .13; }
                50% { transform: translateY(-52px) scale(1.1); opacity: .2; }
            }

            .guest-card {
                position: relative;
                z-index: 1;
                width: 100%;
                max-width: 460px;
                padding: 2.4rem 2.2rem 1.9rem;
                border-radius: 22px;
                background: rgba(255, 255, 255, .98);
                box-shadow: 0 8px 32px rgba(25, 118, 210, .13), 0 1.5px 8px rgba(0, 0, 0, .07);
                animation: guest-in .9s cubic-bezier(.68, -.2, .27, 1.2) both;
            }
            @keyframes guest-in {
                0% { opacity: 0; transform: translateY(36px); }
                100% { opacity: 1; transform: translateY(0); }
            }

            .guest-brand { display: flex; flex-direction: column; align-items: center; gap: .55rem; margin-bottom: 1.5rem; text-align: center; }
            .guest-logo { height: 60px; width: auto; }
            .guest-title { font-size: 1.55rem; font-weight: 700; color: var(--brand); letter-spacing: .5px; }
            .guest-subtitle { font-size: 1rem; color: var(--muted); }

            label, .guest-card label { display: block; font-size: .95rem; font-weight: 500; color: var(--ink); }

            .guest-card input[type=email],
            .guest-card input[type=password],
            .guest-card input[type=text] {
                width: 100%;
                padding: .78rem .9rem;
                border: 1.5px solid var(--brand-soft);
                border-radius: var(--radius);
                background: #fff;
                color: var(--ink);
                font: inherit;
                font-size: 1.05rem;
                outline: none;
                transition: border-color .2s, box-shadow .2s;
            }
            .guest-card input:focus { border-color: var(--brand); box-shadow: 0 0 0 3px rgba(25, 118, 210, .18); }
            .guest-card input::placeholder { color: #a9b4c0; }
            .guest-card input:-webkit-autofill {
                -webkit-box-shadow: 0 0 0 1000px #fff inset !important;
                -webkit-text-fill-color: var(--ink) !important;
                caret-color: var(--brand) !important;
            }
            .guest-card input[type=checkbox] { width: 1.05rem; height: 1.05rem; accent-color: var(--brand); }

            .has-password { position: relative; }
            .has-password input { padding-inline-end: 2.8rem; }
            .password-toggle {
                position: absolute;
                inset-inline-end: .45rem;
                top: 50%;
                transform: translateY(-50%);
                border: 0;
                background: transparent;
                padding: .3rem;
                cursor: pointer;
                color: var(--muted);
                border-radius: 8px;
            }
            .password-toggle:hover { color: var(--brand); }
            .password-toggle:focus-visible { outline: 2px solid var(--brand); outline-offset: 1px; }

            .guest-card button[type=submit],
            .guest-card a.guest-button {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: .4rem;
                width: auto;
                min-width: 120px;
                padding: .8rem 1.4rem;
                border: 0;
                border-radius: var(--radius);
                background: linear-gradient(90deg, var(--brand) 60%, #42a5f5 100%);
                color: #fff;
                font: inherit;
                font-size: 1.05rem;
                font-weight: 700;
                letter-spacing: .4px;
                text-decoration: none;
                cursor: pointer;
                box-shadow: 0 2px 8px rgba(25, 118, 210, .16);
                transition: background .2s, box-shadow .2s, transform .1s;
            }
            .guest-card button[type=submit]:hover { background: linear-gradient(90deg, var(--brand-dark) 60%, var(--brand) 100%); box-shadow: 0 4px 16px rgba(25, 118, 210, .22); }
            .guest-card button[type=submit]:active { transform: translateY(1px); }
            .guest-card button[type=submit]:disabled { opacity: .65; cursor: progress; }
            .guest-card button[type=submit]:focus-visible { outline: 3px solid rgba(25, 118, 210, .35); outline-offset: 2px; }

            .guest-card button.plain {
                border: 0;
                background: none;
                padding: 0;
                box-shadow: none;
                font-weight: 500;
                color: var(--muted);
                text-decoration: underline;
            }

            .guest-card a { color: var(--brand); text-decoration: underline; border-radius: 6px; }
            .guest-card a:hover { color: var(--brand-dark); }
            .guest-card a:focus-visible,
            .guest-card button:focus-visible { outline: 2px solid var(--brand); outline-offset: 2px; }

            .guest-card ul { list-style: none; margin: .35rem 0 0; padding: 0; }
            .guest-error { color: var(--err); font-size: .88rem; margin: .35rem 0 0; padding: 0; list-style: none; }
            .guest-error li + li { margin-top: .2rem; }
            .guest-note { font-size: .95rem; color: var(--muted); margin: 0 0 1rem; }
            .guest-ok { font-size: .95rem; font-weight: 500; color: var(--ok); margin: 0 0 1rem; }

            .guest-actions { display: flex; align-items: center; justify-content: flex-end; gap: .75rem; margin-top: 1.25rem; flex-wrap: wrap; }
            .guest-split { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-top: 1.25rem; flex-wrap: wrap; }

            .guest-foot {
                margin-top: 1.4rem;
                padding-top: 1.1rem;
                border-top: 1px solid var(--brand-soft);
                display: flex;
                flex-direction: column;
                align-items: center;
                gap: .45rem;
                font-size: .9rem;
                color: var(--muted);
                text-align: center;
            }

            /* طبقة تصحيح أصناف Blade الموروثة من Breeze بعد إزالة Tailwind */
            .block { display: block; }
            .w-full { width: 100%; }
            .flex { display: flex; }
            .items-center { align-items: center; }
            .justify-end { justify-content: flex-end; }
            .justify-between { justify-content: space-between; }
            .underline { text-decoration: underline; }
            .font-medium { font-weight: 500; }
            .mt-1 { margin-top: .25rem; }
            .mt-2 { margin-top: .5rem; }
            .mt-4 { margin-top: 1rem; }
            .mb-4 { margin-bottom: 1rem; }
            .ms-2 { margin-inline-start: .5rem; }
            .ms-3 { margin-inline-start: .75rem; }
            .text-sm { font-size: .875rem; }
            .text-gray-600 { color: var(--muted); }
            .text-gray-700 { color: #3d4b59; }
            .text-red-600 { color: var(--err); }
            .text-green-600 { color: var(--ok); }
            .space-y-1 > * + * { margin-top: .25rem; }

            @media (max-width: 420px) {
                .guest-card { padding: 1.6rem 1.1rem 1.3rem; }
                .guest-title { font-size: 1.3rem; }
            }

            @media (prefers-reduced-motion: reduce) {
                body *, .guest-bubble { animation: none !important; transition: none !important; }
            }
        </style>
    </head>
    <body>
        <div class="guest-bg" aria-hidden="true">
            <span class="guest-bubble"></span>
            <span class="guest-bubble"></span>
            <span class="guest-bubble"></span>
            <span class="guest-bubble"></span>
        </div>

        <main class="guest-card">
            <div class="guest-brand">
                <img src="{{ asset('assets/logo.png') }}" alt="{{ $brandName }}" class="guest-logo">
                <div class="guest-title">{{ $title ?? 'دخول الموظفين' }}</div>
                <div class="guest-subtitle">{{ $brandName }}</div>
            </div>

            {{ $slot }}

            <div class="guest-foot">
                <svg width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 1a4 4 0 0 1 4 4v2.09c.58.206 1 .762 1 1.41v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4c0-.648.42-1.204 1-1.41V5a4 4 0 0 1 4-4zm0 1a3 3 0 0 0-3 3v2h6V5a3 3 0 0 0-3-3z"/></svg>
                جميع المعلومات تُعامل بسرية تامة
            </div>
        </main>

        <script>
            (function () {
                document.querySelectorAll('input[type="password"]').forEach(function (input) {
                    if (!input.closest('.guest-card')) return;

                    var wrap = document.createElement('div');
                    wrap.className = 'has-password';
                    input.parentNode.insertBefore(wrap, input);
                    wrap.appendChild(input);

                    var button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'password-toggle';
                    button.setAttribute('aria-label', 'إظهار كلمة المرور');
                    button.innerHTML = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6z"/><circle cx="12" cy="12" r="2.6"/></svg>';
                    wrap.appendChild(button);

                    button.addEventListener('click', function () {
                        var reveal = input.type === 'password';
                        input.type = reveal ? 'text' : 'password';
                        button.setAttribute('aria-label', reveal ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور');
                        button.style.opacity = reveal ? '1' : '.6';
                        input.focus({ preventScroll: true });
                    });
                });

                document.querySelectorAll('.guest-card form').forEach(function (form) {
                    form.addEventListener('submit', function () {
                        var button = form.querySelector('button[type="submit"]');
                        if (!button || button.dataset.busy === '1') return;

                        button.dataset.busy = '1';
                        button.dataset.label = button.textContent.trim();
                        button.disabled = true;
                        button.textContent = 'جارٍ التنفيذ…';
                    });
                });

                // الرجوع بالزر بعد فشل التحقق أو من سجل المتصفح
                window.addEventListener('pageshow', function () {
                    document.querySelectorAll('.guest-card button[type="submit"][data-busy="1"]').forEach(function (button) {
                        button.disabled = false;
                        button.dataset.busy = '0';
                        if (button.dataset.label) button.textContent = button.dataset.label;
                    });
                });
            })();
        </script>
    </body>
</html>
