{{-- رسائل رفض الحفظ القادمة من الخادم: عربية، تسمّي الحقل وموضعه، ولا تعرض أي تفاصيل تقنية. --}}
{{-- تُستخدم في صفحتين: التسجيل العام (registration_error) وتحديث البيانات (update_error). --}}
@php
    $sessionKey = $sessionKey ?? 'registration_error';
    $formSelector = $formSelector ?? '#main_form';
    $noticeTitle = $noticeTitle ?? 'لم يتم حفظ الطلب';
    $rejection = session($sessionKey);
    $rejection = is_array($rejection) ? $rejection : null;
@endphp

<div id="portalRejectionHost" class="mb-4"
     data-form="{{ $formSelector }}"
     data-title="{{ $noticeTitle }}"
     @if($rejection) data-payload="{{ json_encode($rejection, JSON_UNESCAPED_UNICODE) }}" @endif></div>

@if($rejection)
    {{-- بلا جافاسكربت لا زر «اذهب إلى الحقل»: قائمة نصية صرفة بنفس البيانات. --}}
    <noscript>
        <div class="portal-rejection mb-4" role="alert" dir="rtl">
            <h5>{{ $noticeTitle }}</h5>
            <p>{{ $rejection['message'] ?? '' }}</p>
            @foreach(($rejection['fields'] ?? []) as $reason)
                <p class="mb-1"><strong>{{ $reason['label'] ?? 'أحد حقول النموذج' }}</strong>: {{ $reason['message'] ?? '' }}</p>
            @endforeach
            @if(!empty($rejection['reference']))
                <small>رمز المتابعة: {{ $rejection['reference'] }} — احتفظ به عند التواصل مع الإدارة.</small>
            @endif
        </div>
    </noscript>
@endif

<style>
    .portal-rejection {
        border: 0;
        box-shadow: 0 .125rem .25rem rgba(0, 0, 0, .075);
        background: #fff5f5;
        border-right: .25rem solid #dc3545;
        padding: 1rem 1.25rem;
        border-radius: .5rem;
    }

    .portal-rejection h5 { font-weight: 700; margin: 0 0 .5rem; }

    .portal-rejection .portal-rejection-head { display: flex; align-items: flex-start; gap: .75rem; }

    .portal-rejection ul { list-style: none; padding: 0; margin: .5rem 0 0; }

    .portal-rejection li {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: .5rem;
        flex-wrap: wrap;
        border-bottom: 1px solid rgba(220, 53, 69, .2);
        padding-bottom: .5rem;
        margin-bottom: .5rem;
    }

    .portal-rejection li:last-child { border-bottom: 0; margin-bottom: 0; }

    .portal-rejection .portal-field-label { font-weight: 700; display: block; }

    .portal-rejection small { color: #6c757d; display: block; margin-top: .5rem; }

    .registration-field-error {
        border-color: #dc3545 !important;
        box-shadow: 0 0 0 .2rem rgba(220, 53, 69, .15) !important;
    }

    .registration-field-reason {
        color: #dc3545;
        font-size: .9rem;
        margin-top: .25rem;
    }
</style>

<script>
    (function () {
        const host = document.getElementById('portalRejectionHost');
        if (!host) return;

        const formSelector = host.getAttribute('data-form') || '#main_form';
        const noticeTitle = host.getAttribute('data-title') || 'لم يتم حفظ الطلب';

        // توحيد صيغتي المفاتيح: family_members.0.person_id و family_members[0][person_id]
        function normalizeName(name) {
            return String(name || '')
                .replace(/\[/g, '.')
                .replace(/\]/g, '')
                .replace(/\.{2,}/g, '.')
                .replace(/^\.+|\.+$/g, '');
        }

        function findField(key) {
            const wanted = normalizeName(key);
            if (!wanted) return null;

            const scope = document.querySelector(formSelector) || document;
            const nodes = scope.querySelectorAll('[name]');
            for (let i = 0; i < nodes.length; i++) {
                if (normalizeName(nodes[i].getAttribute('name')) === wanted) return nodes[i];
            }
            return null;
        }

        function clearMark(el) {
            el.classList.remove('registration-field-error');
            const next = el.nextElementSibling;
            if (next && next.classList.contains('registration-field-reason')) next.remove();
        }

        function markField(el, reason) {
            clearMark(el);
            el.classList.add('registration-field-error');

            if (reason) {
                const note = document.createElement('div');
                note.className = 'registration-field-reason';
                note.textContent = reason;
                el.insertAdjacentElement('afterend', note);
            }

            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (typeof el.focus === 'function') {
                try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); }
            }
        }

        function openTab(tabId, afterShow) {
            const button = document.getElementById(tabId + '-tab');
            if (!button || !window.bootstrap || !bootstrap.Tab) {
                afterShow();
                return;
            }

            if (button.classList.contains('active')) {
                afterShow();
                return;
            }

            button.addEventListener('shown.bs.tab', function handler() {
                button.removeEventListener('shown.bs.tab', handler);
                afterShow();
            });
            bootstrap.Tab.getOrCreateInstance(button).show();
        }

        function goToField(key, tabId, reason) {
            openTab(tabId || 'basic', function () {
                const el = findField(key);
                if (el) {
                    markField(el, reason);
                    return;
                }

                // الحقل غير موجود في الصفحة (بطاقة لم تُنشأ بعد): نفتح التبويب ونوضح السبب
                const pane = document.getElementById(tabId || 'basic');
                if (pane) pane.scrollIntoView({ behavior: 'smooth', block: 'start' });
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'info',
                        title: 'موضع السبب',
                        text: reason || 'راجع هذا التبويب وصحّح البيانات.',
                        confirmButtonText: 'حسناً'
                    });
                }
            });
        }

        // كل النص القادم من الخادم يُمرر عبر textContent، فلا تُحقن نصوص الرد في HTML.
        function node(tag, className, text) {
            const el = document.createElement(tag);
            if (className) el.className = className;
            if (text !== null && text !== undefined) el.textContent = String(text);
            return el;
        }

        function render(payload) {
            host.textContent = '';
            const fields = payload && Array.isArray(payload.fields) ? payload.fields : [];
            if (!payload || (!payload.message && fields.length === 0)) return null;

            const alert = node('div', 'portal-rejection');
            alert.setAttribute('role', 'alert');
            alert.setAttribute('dir', 'rtl');

            const head = node('div', 'portal-rejection-head');
            head.appendChild(node('i', 'fas fa-exclamation-triangle fs-3 text-danger mt-1'));

            const body = node('div', 'flex-grow-1');
            body.appendChild(node('h5', null, noticeTitle));
            if (payload.message) body.appendChild(node('p', 'mb-2 fs-6', payload.message));

            if (fields.length > 0) {
                body.appendChild(node('p', 'fw-bold mb-1', 'الأسباب:'));
                const list = node('ul');
                fields.forEach(function (reason) {
                    if (!reason || typeof reason !== 'object') return;

                    const li = node('li');
                    const text = node('span');
                    text.appendChild(node('span', 'portal-field-label', reason.label || 'أحد حقول النموذج'));
                    text.appendChild(node('span', 'd-block', reason.message || ''));
                    li.appendChild(text);

                    const btn = node('button', 'btn btn-sm btn-outline-danger flex-shrink-0');
                    btn.type = 'button';
                    btn.appendChild(node('i', 'fas fa-arrow-left me-1'));
                    btn.appendChild(document.createTextNode('اذهب إلى الحقل'));
                    btn.addEventListener('click', function () {
                        goToField(reason.field, reason.tab, reason.message);
                    });
                    li.appendChild(btn);
                    list.appendChild(li);
                });
                body.appendChild(list);
            }

            if (payload.reference) {
                const note = node('small');
                note.appendChild(document.createTextNode('رمز المتابعة: '));
                note.appendChild(node('span', 'fw-bold', payload.reference));
                note.appendChild(document.createTextNode(' — احتفظ به عند التواصل مع الإدارة.'));
                body.appendChild(note);
            }

            head.appendChild(body);
            alert.appendChild(head);
            host.appendChild(alert);

            return alert;
        }

        /** تستدعيها واجهة AJAX عند فشل الحفظ لتعرض نفس قائمة الأسباب بدل نافذة تختفي. */
        window.portalRejectionShow = function (payload) {
            const alert = render(payload);
            if (alert) alert.scrollIntoView({ behavior: 'smooth', block: 'center' });

            return {
                message: payload && payload.message ? payload.message : noticeTitle,
                reference: payload && payload.reference ? payload.reference : ''
            };
        };

        document.addEventListener('DOMContentLoaded', function () {
            const raw = host.getAttribute('data-payload');
            if (!raw) return;

            let payload = null;
            try { payload = JSON.parse(raw); } catch (e) { payload = null; }

            const alert = render(payload);
            if (!alert) return;

            // تنبيه أولي مختصر، والقائمة تبقى في الصفحة للرجوع إليها
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'error',
                    title: noticeTitle,
                    text: (payload.message || '') + (payload.reference ? '\nرمز المتابعة: ' + payload.reference : ''),
                    confirmButtonText: 'سأصحح البيانات',
                    allowOutsideClick: false
                }).then(function () {
                    alert.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    const first = alert.querySelector('button');
                    if (first) first.click();
                });
            } else {
                alert.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    })();
</script>
