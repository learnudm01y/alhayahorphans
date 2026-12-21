import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const source = readFileSync('resources/views/admin/dashboard/sponsorships/sponsored.blade.php', 'utf8');
const START = '    // ===== بداية جلب بيانات المكفول بالهوية =====';
const END = '    // ===== نهاية جلب بيانات المكفول بالهوية =====';
const start = source.indexOf(START);
const end = source.indexOf(END, start);
assert.ok(start >= 0 && end > start, 'يجب أن يبقى كتلة الجلب محاطة بعلامتيها');
const block = source.slice(start + START.length, end);

const profile = {
    success: true,
    identity_number: '900000002',
    sponsored: {
        first_name: 'ياسر', father_name: 'زيدون', grandfather_name: 'سعيد',
        family_name: 'العزاوي', birth_date: '2011-06-15', source: 're_people',
    },
    guardian: {
        identity_number: '900000001', first_name: 'زيدون', father_name: 'كامل',
        grandfather_name: 'سعيد', family_name: 'العزاوي', birth_date: '1975-04-02',
        phone: '0599000111', alt_phone: '0599000222', source: 'data_file',
    },
};

function escapeText(value) {
    return String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

/** تشغيل كتلة الجلب الحقيقية داخل vm مع واجهة وهمية تحفظ ما كُتب في الحقول */
function runProfile({ values = {}, input, response = profile, confirmed = true }) {
    const written = [];
    const reads = { ...values };
    const getters = [];
    const dialogs = [];
    const element = (selector) => ({
        selector,
        on(event, handler) { (this.handlers ??= {})[event] = handler; return this; },
        val(next) {
            if (next === undefined) { reads[selector] = reads[selector] ?? ''; return reads[selector]; }
            reads[selector] = next;
            written.push([selector, next]);
            return this;
        },
    });
    const nodes = new Map();
    const nodesFor = (selector) => {
        if (!nodes.has(selector)) nodes.set(selector, element(selector));
        return nodes.get(selector);
    };
    const $ = Object.assign((selector) => {
        if (selector && typeof selector === 'object') {
            return nodesFor(String(selector.selector ?? selector));
        }
        if (selector === '<div>') {
            let text = '';
            return { text(value) { text = value; return this; }, html: () => escapeText(text) };
        }
        return nodesFor(String(selector));
    }, {
        get(url, params) {
            getters.push({ url, params: { ...params } });
            return { done(callback) { callback(typeof response === 'function' ? response(params) : response); return this; } };
        },
    });

    const context = vm.createContext({
        $,
        Swal: { fire(options) { dialogs.push(options); return { then: (cb) => { cb({ isConfirmed: confirmed }); return this; } }; } },
        sponsoredProfileRoute: '/admin/api/sponsorships/person-profile',
        setTimeout: (fn) => { fn(); return 1; },
        clearTimeout: () => {},
        console,
    });
    vm.runInContext(block, context);

    reads['#identity_number'] = input;
    nodesFor('#identity_number').handlers.input.call(nodesFor('#identity_number'), {});

    return {
        written: Object.fromEntries(written),
        dialogs,
        getters,
    };
}

test('a full identity fills the sponsored and guardian blocks after the operator confirms', () => {
    const { written } = runProfile({ input: '900000002', values: { '#orphan_first_name': 'قديم' } });

    assert.deepEqual(written, {
        '#orphan_first_name': 'ياسر',
        '#orphan_father_name': 'زيدون',
        '#orphan_grandfather_name': 'سعيد',
        '#orphan_family_name': 'العزاوي',
        '#sponsored_birth_date': '2011-06-15',
        '#orphan_name': 'ياسر زيدون سعيد العزاوي',
        '#guardian_identity_number': '900000001',
        '#guardian_first_name': 'زيدون',
        '#guardian_father_name': 'كامل',
        '#guardian_grandfather_name': 'سعيد',
        '#guardian_family_name': 'العزاوي',
        '#guardian_birth_date': '1975-04-02',
        '#guardian_phone': '0599000111',
        '#guardian_alt_phone': '0599000222',
        '#guardian_name': 'زيدون كامل سعيد العزاوي',
    });
    assert.equal(written['#person_type'], undefined, 'نوع الشخص يبقى اختيار الموظف');
});

test('a partial identity never calls the profile endpoint', () => {
    const { getters } = runProfile({ input: '9000002' });

    assert.deepEqual(getters, []);
});

test('arabic-indic digits are sent as latin digits', () => {
    const { getters } = runProfile({ input: '٩٠٠٠٠٠٠٠٢' });

    assert.equal(getters.length, 1);
    assert.equal(getters[0].url, '/admin/api/sponsorships/person-profile');
    assert.deepEqual(getters[0].params, { identity_number: '900000002' });
});

test('cancelling the confirmation writes nothing', () => {
    const { written, dialogs } = runProfile({ input: '900000002', values: { '#orphan_first_name': 'قديم' }, confirmed: false });

    assert.deepEqual(written, {});
    assert.equal(dialogs.length, 1);
    assert.match(dialogs[0].html, /قديم/);
});

test('fetched values reach the dialog as text, never as markup', () => {
    const injected = { ...profile, sponsored: { ...profile.sponsored, first_name: '<img src=x onerror=alert(1)>' } };
    const { dialogs } = runProfile({ input: '900000002', values: { '#orphan_first_name': 'قديم' }, response: injected });

    assert.ok(!dialogs[0].html.includes('<img'), 'القيمة المجلوبة يجب أن تُهرَّب قبل العرض');
    assert.match(dialogs[0].html, /&lt;img/);
});

test('a person with no stored data leaves the form untouched', () => {
    const { written, getters } = runProfile({ input: '900000002', response: { success: true, sponsored: null, guardian: null, reason: 'not_found' } });

    assert.equal(getters.length, 1);
    assert.deepEqual(written, {});
});
