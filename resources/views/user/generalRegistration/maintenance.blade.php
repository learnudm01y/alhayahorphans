@extends('user.generalRegistration.index')

@push('UserStylesGeneralRegistration')
    <style>
        .maintenance-wrap {
            min-height: 74vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 1rem 3rem;
        }
        .maintenance-card {
            position: relative;
            width: 100%;
            max-width: 640px;
            background: linear-gradient(160deg, #ffffff 0%, #f8f7ff 55%, #eef9ff 100%);
            border-radius: 28px;
            overflow: hidden;
            text-align: center;
            padding: 3.2rem 2.4rem 2.6rem;
            box-shadow: 0 25px 60px -18px rgba(67, 56, 202, .28), 0 10px 25px -12px rgba(14, 165, 233, .18);
            border: 1px solid rgba(124, 58, 237, .12);
        }
        .maintenance-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            left: 0;
            height: 8px;
            background: linear-gradient(90deg, #4f46e5, #7c3aed, #06b6d4, #10b981);
        }
        .maintenance-chip {
            display: inline-flex;
            align-items: center;
            gap: .5rem;
            padding: .38rem 1.1rem;
            border-radius: 999px;
            background: rgba(245, 158, 11, .14);
            color: #b45309;
            font-weight: 700;
            font-size: .92rem;
            margin-bottom: 1.4rem;
        }
        .maintenance-dot {
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background: #f59e0b;
            box-shadow: 0 0 0 0 rgba(245, 158, 11, .6);
            animation: maintenancePulse 1.8s infinite;
        }
        .maintenance-icon-wrap {
            position: relative;
            width: 118px;
            height: 118px;
            margin: 0 auto 1.5rem;
            border-radius: 32px;
            background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 50%, #06b6d4 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 3.1rem;
            box-shadow: 0 18px 35px -12px rgba(99, 102, 241, .55);
            transform: rotate(-6deg);
        }
        .maintenance-icon-wrap i {
            transform: rotate(6deg);
        }
        .maintenance-title {
            font-size: clamp(1.7rem, 4.5vw, 2.45rem);
            font-weight: 900;
            margin: 0 0 1rem;
            background: linear-gradient(90deg, #4338ca, #7c3aed, #0284c7);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            line-height: 1.45;
        }
        .maintenance-text {
            color: #475569;
            font-size: 1.12rem;
            line-height: 1.95;
            margin-bottom: .4rem;
        }
        .maintenance-subtext {
            color: #64748b;
            font-size: .98rem;
            margin-bottom: 1.8rem;
        }
        .maintenance-bar {
            height: 8px;
            border-radius: 999px;
            background: #ede9fe;
            overflow: hidden;
            max-width: 320px;
            margin: 0 auto;
        }
        .maintenance-bar span {
            display: block;
            height: 100%;
            width: 40%;
            border-radius: 999px;
            background: linear-gradient(90deg, #4f46e5, #06b6d4);
            animation: maintenanceSlide 1.9s ease-in-out infinite;
        }
        @keyframes maintenancePulse {
            0% { box-shadow: 0 0 0 0 rgba(245, 158, 11, .55); }
            70% { box-shadow: 0 0 0 11px rgba(245, 158, 11, 0); }
            100% { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0); }
        }
        @keyframes maintenanceSlide {
            0% { transform: translateX(150%); }
            100% { transform: translateX(-320%); }
        }
    </style>
@endpush

@section('contentGeneralRegistration')
    <div class="maintenance-wrap" dir="rtl">
        <div class="maintenance-card">
            <div class="maintenance-chip">
                <span class="maintenance-dot"></span>
                صيانة مؤقتة وتحسينات على الخدمة
            </div>
            <div class="maintenance-icon-wrap">
                <i class="fas fa-tools" aria-hidden="true"></i>
            </div>
            <h1 class="maintenance-title">عذرا مغلق للصيانة</h1>
            <p class="maintenance-text">نعمل حاليًا على تحديث وتطوير نظام التسجيل لخدمتكم بشكل أفضل وأسرع.</p>
            <p class="maintenance-subtext">يرجى المحاولة مرة أخرى بعد قليل — شكرًا لتفهمكم وصبركم.</p>
            <div class="maintenance-bar"><span></span></div>
        </div>
    </div>
@endsection
