import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const source = readFileSync('resources/views/admin/dashboard/attachment-audit/face-matching-panel.blade.php', 'utf8');
const start = source.indexOf('    function faceStatusLabel(status) {');
const end = source.indexOf("    $('#face-scan-start').on('click', function() {", start);
assert.ok(start >= 0 && end > start);
const functions = source.slice(start, end);

function loadScan(status, expired) {
    const recorder = { shownTabs: [], collapseShown: 0 };
    const scan = {
        id: 7, status, progress: 40, processed_images: 5, total_images: 10,
        processed_groups: 2, total_groups: 4, duplicate_count: 1, review_count: 0,
        can_stop: true, can_resume: false, last_error: null, expired,
    };
    const element = (id) => ({
        show: () => element(id),
        text: () => element(id),
        css: () => element(id),
        attr: () => element(id),
        prop: () => element(id),
        empty: () => element(id),
        toggle: () => element(id),
        collapse(action) { if (action === 'show') recorder.collapseShown++; return element(id); },
    });
    const context = vm.createContext({
        $: Object.assign((selector) => element(String(selector)), {
            get: () => ({ done(callback) { callback({ success: true, ready: true, data: scan }); return this; } }),
        }),
        faceRoutes: { latest: '/latest', show: '/scan/__SCAN__' },
        faceRoute: (template, id) => template.replace('__SCAN__', id),
        document: { getElementById: (id) => ({ id, nodeName: 'BUTTON' }) },
        bootstrap: {
            Tab: {
                getOrCreateInstance: (node) => ({ show() { recorder.shownTabs.push(node.id); } }),
            },
        },
        setTimeout: () => 0,
        clearTimeout: () => {},
        loadFaceResults: () => {},
        recorder,
    });
    vm.runInContext(`${functions}
        let faceScan = null, facePollTimer = null, faceRenderedGroups = -1;
        loadLatestFaceScan();`, context);

    return recorder;
}

test('an active scan opens the face-matching tab instead of uncollapsing a hidden panel', () => {
    const { shownTabs, collapseShown } = loadScan('running', false);
    assert.deepEqual(shownTabs, ['face-matching-tab-btn']);
    assert.equal(collapseShown, 0);
});

test('expired results do not hijack the tab the operator is reading', () => {
    const { shownTabs, collapseShown } = loadScan('completed', true);
    assert.deepEqual(shownTabs, []);
    assert.equal(collapseShown, 0);
});
