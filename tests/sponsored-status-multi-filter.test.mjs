import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const source = readFileSync('resources/views/admin/dashboard/sponsorships/sponsored.blade.php', 'utf8');
const NL = String.fromCharCode(10);

function slice(startMarker, endMarker) {
    const start = source.indexOf(startMarker);
    assert.ok(start >= 0, 'بداية القطعة غير موجودة: ' + startMarker);
    const end = source.indexOf(endMarker, start + startMarker.length);
    assert.ok(end > start, 'نهاية القطعة غير موجودة: ' + endMarker);
    return source.slice(start, end);
}

/** عقدة وهمية تحاكي jQuery: val() وfind('option:selected') وhtml() */
function makeNode(selector, reads, tables) {
    return {
        selector,
        DataTable() { return tables[selector] ?? null; },
        val(next) {
            if (next === undefined) return reads[selector] ?? '';
            reads[selector] = next;
            return this;
        },
        find(target) {
            assert.equal(target, 'option:selected', 'المحاكاة تعرف الخيار المحدد فقط');
            const values = Array.isArray(reads[selector]) ? reads[selector] : [reads[selector]];
            const items = values
                .filter((value) => value !== '' && value !== undefined && value !== null)
                .map((value) => ({ text: () => reads[selector + '::label::' + value] ?? String(value) }));
            return {
                map(fn) { return { get: () => items.map((item, index) => fn.call(item, index, item)) }; },
                text: () => items.map((item) => item.text()).join(''),
            };
        },
        html(next) {
            if (next === undefined) return reads[selector + '::html'] ?? '';
            reads[selector + '::html'] = next;
            return this;
        },
        trigger() { return this; },
    };
}

function makeJQuery(reads, tables) {
    const nodes = new Map();
    return Object.assign((selector) => {
        if (selector && typeof selector === 'object') return selector;
        const key = String(selector);
        if (!nodes.has(key)) nodes.set(key, makeNode(key, reads, tables));
        return nodes.get(key);
    }, {
        fn: {
            DataTable: {
                isDataTable: (selector) => Boolean(tables[String(selector)]),
            },
        },
    });
}

const APPLY_START = '            function applyFilters() {';
const APPLY_END = "            $('#filter_sponsor').on('change', function() {";
const CHIPS_START = '            function renderScreenFilterChips() {';
const CHIPS_END = '            // تغيير النطاق (تبويب) → إعادة المعاينة';
const BULK_START = '            function buildBulkRequest(preview) {';
const BULK_END = '            function loadBulkStatusPreview() {';

function runApply(reads) {
    const block = slice(APPLY_START, APPLY_END);
    let loadedUrl = null;
    const $ = makeJQuery(reads, {
        '#sponsorships-table': {
            ajax: {
                url(value) { loadedUrl = value; return this; },
                load() { return this; },
            },
        },
    });

    vm.runInContext(block + NL + 'applyFilters();', vm.createContext({
        $,
        window: { location: { pathname: '/admin/sponsorships/sponsored' } },
        console,
    }));

    return loadedUrl;
}

test('two selected statuses reach the table URL as two array entries', () => {
    const loadedUrl = runApply({
        '#filter_sponsor': '',
        '#filter_sponsorship_type': '',
        '#filter_sponsorship_status': ['1', '4'],
        '#filter_death_status': '',
    });

    assert.equal(loadedUrl, '/admin/sponsorships/sponsored?sponsorship_status_id[]=1&sponsorship_status_id[]=4');
});

test('a single selected status keeps working and an empty selection sends nothing', () => {
    assert.equal(
        runApply({
            '#filter_sponsor': '7',
            '#filter_sponsorship_type': '',
            '#filter_sponsorship_status': ['3'],
            '#filter_death_status': '',
        }),
        '/admin/sponsorships/sponsored?sponsor_id=7&sponsorship_status_id[]=3',
    );
    assert.equal(
        runApply({
            '#filter_sponsor': '',
            '#filter_sponsorship_type': '',
            '#filter_sponsorship_status': [],
            '#filter_death_status': '',
        }),
        '/admin/sponsorships/sponsored',
    );
});

test('the bulk modal chip lists every selected status name', () => {
    const block = slice(CHIPS_START, CHIPS_END);
    const reads = {
        '#filter_sponsor': '',
        '#filter_sponsorship_type': '',
        '#filter_sponsorship_status': ['1', '2'],
        '#filter_sponsorship_status::label::1': 'حالة-أ',
        '#filter_sponsorship_status::label::2': 'حالة-ب',
    };
    const $ = makeJQuery(reads, {});

    vm.runInContext(block + NL + 'renderScreenFilterChips();', vm.createContext({ $, console }));

    assert.equal(
        reads['#bulk_scope_filters::html'],
        '<span class="badge badge-light-secondary fs-7">المؤسسة: جميع المؤسسات</span>'
        + '<span class="badge badge-light-secondary fs-7">نوع الكفالة: جميع الأنواع</span>'
        + '<span class="badge badge-light-primary fs-7">الحالة: حالة-أ، حالة-ب</span>',
    );
});

test('the bulk status change request carries the whole selected array', () => {
    const block = slice(BULK_START, BULK_END);
    const reads = {
        '#bulk_sponsor_id': '',
        '#bulk_status_id': '5',
        '#filter_sponsor': '',
        '#filter_sponsorship_type': '',
        '#filter_sponsorship_status': ['1', '2'],
    };
    const $ = makeJQuery(reads, {});
    const context = vm.createContext({ $, getBulkScope: () => 'filtered', console });

    vm.runInContext(block + NL + 'builtRequest = buildBulkRequest(false);', context);

    assert.equal(context.builtRequest.new_status_id, '5');
    assert.deepEqual(Array.from(context.builtRequest.sponsorship_status_id), ['1', '2']);

    // بلا اختيار: المفتاح يبقى مصفوفة فارغة حتى لا يفتح الفلتر على كل الصفوف
    reads['#filter_sponsorship_status'] = '';
    vm.runInContext(block + NL + 'builtRequest = buildBulkRequest(false);', context);
    assert.ok(Array.isArray(context.builtRequest.sponsorship_status_id), 'الحقل يبقى مصفوفة حتى عند الفراغ');
    assert.equal(context.builtRequest.sponsorship_status_id.length, 0);
});
