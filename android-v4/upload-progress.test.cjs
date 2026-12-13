const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync(__dirname + '/app/src/main/assets/public/js/upload-native.js', 'utf8');
const context = vm.createContext({
    console,
    document: { addEventListener() {}, getElementById() { return null; } },
    window: { addEventListener() {} },
    localStorage: { getItem() { return null; }, setItem() {} },
    navigator: { onLine: true },
    setInterval,
    clearInterval,
    setTimeout,
    Promise
});
vm.runInContext(source, context);

test('formats byte progress in KB or MB with the overall byte percentage and speed', () => {
    const text = context.formatQueueProgress({
        uploadedQueueBytes: 24.6 * 1024 * 1024,
        queueTotalBytes: 85.2 * 1024 * 1024,
        uploadSpeedBps: 96 * 1024
    });

    assert.equal(text, '24.6 / 85.2 MB · 29% · 96 KB/s');
});

test('formats small values in KB without premature MB rounding', () => {
    const text = context.formatQueueProgress({
        uploadedQueueBytes: 512 * 1024,
        queueTotalBytes: 1024 * 1024,
        uploadSpeedBps: 0
    });

    assert.equal(text, '512 / 1024 KB · 50% · 0 KB/s');
});

test('does not invent a percentage when queue sizes are unavailable', () => {
    const text = context.formatQueueProgress({
        uploadedQueueBytes: 0,
        queueTotalBytes: 0,
        uploadSpeedBps: 0
    });

    assert.equal(text, 'الحجم غير معروف · 0 KB/s');
});
