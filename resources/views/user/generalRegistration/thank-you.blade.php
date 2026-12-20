<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة التسجيلات - شكراً لتعاونكم</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Amiri:wght@400;700&display=swap');

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Amiri', serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            padding: 60px 40px;
            text-align: center;
            max-width: 600px;
            width: 100%;
            animation: fadeInUp 0.8s ease-out;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .logo {
            margin-bottom: 40px;
            animation: bounceIn 1s ease-out;
        }

        @keyframes bounceIn {
            0% {
                transform: scale(0);
            }
            50% {
                transform: scale(1.1);
            }
            100% {
                transform: scale(1);
            }
        }

        .logo img {
            max-width: 200px;
            height: auto;
        }

        .message {
            font-size: 48px;
            font-weight: 700;
            color: #2d3748;
            margin-bottom: 20px;
            line-height: 1.6;
            letter-spacing: 2px;
        }

        .sub-message {
            font-size: 36px;
            font-weight: 600;
            color: #667eea;
            margin-bottom: 30px;
            line-height: 1.8;
        }

        .registration-link {
            display: inline-block;
            margin: -10px 0 20px;
            padding: 12px 24px;
            border-radius: 10px;
            background: #667eea;
            color: white;
            font-size: 20px;
            font-weight: 700;
            text-decoration: none;
            transition: background-color 0.2s ease;
        }

        .registration-link:hover {
            background: #5a67d8;
        }

        .registration-link:focus-visible {
            outline: 3px solid #2d3748;
            outline-offset: 3px;
        }

        .flash-success {
            font-size: 26px;
            font-weight: 700;
            color: #059669;
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            border-radius: 12px;
            padding: 16px 20px;
            margin: 0 auto 25px;
            line-height: 1.8;
        }

        .flash-warning {
            text-align: right;
            font-size: 20px;
            color: #92400e;
            background: #fffbeb;
            border: 1px solid #fcd34d;
            border-radius: 12px;
            padding: 18px 22px;
            margin: 0 auto 25px;
            line-height: 1.9;
        }

        .flash-warning-title {
            font-weight: 700;
            font-size: 22px;
            margin-bottom: 10px;
        }

        .flash-warning ul {
            padding-right: 24px;
            margin-bottom: 10px;
        }

        .flash-warning-note {
            font-size: 18px;
            color: #78350f;
        }

        .success-icon {
            width: 120px;
            height: 120px;
            margin: 30px auto;
            position: relative;
            animation: scaleIn 0.5s ease-out;
        }

        .success-circle {
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 10px 30px rgba(16, 185, 129, 0.3);
        }

        .success-checkmark {
            color: white;
            font-size: 64px;
            font-weight: bold;
            animation: checkPop 0.6s ease-out 0.3s both;
        }

        @keyframes scaleIn {
            0% {
                transform: scale(0);
                opacity: 0;
            }
            50% {
                transform: scale(1.1);
            }
            100% {
                transform: scale(1);
                opacity: 1;
            }
        }

        @keyframes checkPop {
            0% {
                transform: scale(0) rotate(0deg);
                opacity: 0;
            }
            50% {
                transform: scale(1.2) rotate(10deg);
            }
            100% {
                transform: scale(1) rotate(0deg);
                opacity: 1;
            }
        }

        .footer {
            margin-top: 40px;
            font-size: 18px;
            color: #718096;
        }

        @media (max-width: 768px) {
            .container {
                padding: 40px 20px;
            }

            .message {
                font-size: 32px;
            }

            .sub-message {
                font-size: 24px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="logo">
            <img src="{{ asset('uploads/logo01.png') }}" alt="إدارة التسجيلات">
        </div>

        <div class="success-icon">
            <div class="success-circle">
                <div class="success-checkmark">✓</div>
            </div>
        </div>

        <h1 class="message">شكراً لحسن تعاونكم</h1>
        <h2 class="sub-message">بوابة تسجيل الأيتام والمستفيدين</h2>
        <a class="registration-link" href="{{ url('/') }}">الانتقال إلى صفحة التسجيل الرئيسية</a>

        @if(request('guardian_promotion') === 'pending')
            <div class="flash-warning" role="status">
                تم استلام طلب تسجيلك. تحويلك من فرد أسرة إلى معيل مستقل بانتظار موافقة الإدارة؛ لم يتغير ارتباطك بالأسرة الحالية.
            </div>
        @endif

        @if(request('guardian_as_member') === 'pending')
            <div class="flash-warning" role="status">
                تم استلام طلب التسجيل. ضمّ الفرد المسجّل كمعيل بانتظار موافقة الإدارة؛ عند الموافقة سيُنقل مع أسرته ووفياته إلى الأسرة الجديدة، ويُحذف ملفه الأصلي مع حفظ المرفقات.
            </div>
        @endif

        @if(session('success'))
            <div class="flash-success">{{ session('success') }}</div>
        @endif

        @php
            $warningMessages = [];
            foreach (['attachment_warnings', 'bank_warnings', 'family_member_warnings'] as $warningKey) {
                $warnings = session($warningKey);
                foreach (is_array($warnings) ? $warnings : [] as $warning) {
                    $warningText = is_array($warning) ? trim((string) ($warning['message'] ?? '')) : '';
                    if ($warningText !== '' && !in_array($warningText, $warningMessages, true)) {
                        $warningMessages[] = $warningText;
                    }
                }
            }
        @endphp

        @if (count($warningMessages) > 0)
            <div class="flash-warning" role="alert">
                <p class="flash-warning-title">تم حفظ الطلب، مع الملاحظات التالية</p>
                <ul>
                    @foreach ($warningMessages as $warningMessage)
                        <li>{{ $warningMessage }}</li>
                    @endforeach
                </ul>
                <p class="flash-warning-note">يرجى التواصل مع الإدارة لاستكمال ما لم يُحفظ.</p>
            </div>
        @endif

        <div class="footer">
            <p>تم استلام طلبكم بنجاح</p>
            <p>...شكراً...</p>
        </div>
    </div>

    {{-- مسح مسودة المتصفح بعد الإرسال الناجح: الوحدة نفسها تُستخدم في صفحة التسجيل --}}
    @include('user.generalRegistration.javascript.draftStore')
    <script>
        window.addEventListener('load', function () {
            try {
                window.RegDraft.clearSubmitted();
                window.RegDraft.purgeExpired();
            } catch (error) {}
        });
    </script>
</body>
</html>
