import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const path = 'resources/views/user/generalRegistration/javascript/cropper.blade.php';
const source = readFileSync(path, 'utf8');
const start = source.indexOf('  elements.cropBtn.onclick = async function() {');
const end = source.indexOf('  // عرض المودال مع ضمان الحجم الصحيح', start);
assert.ok(start >= 0 && end > start);
const handler = source.slice(start, end);

async function crop(nature) {
    const file = new File(['source'], 'fixture.png', { type: 'image/png' });
    file._fileType = nature;
    const canvas = {
        width: 600, height: 800,
        toBlob(callback) { callback(new Blob(['cropped-image'], { type: 'image/jpeg' })); },
    };
    let output;
    let reason;
    const calls = [];
    const context = vm.createContext({
        console: { log() {}, warn() {}, error() {} },
        File, Blob, file, cropperReady: true,
        cropper: { getCroppedCanvas() { return canvas; } },
        elements: { cropBtn: {}, modal: {} },
        bootstrap: { Modal: { getInstance() { return { hide() {} }; } } },
        document: { getElementById() { return null; } },
        window: { _compressAttachmentsEnabled: false },
        Swal: { fire() {}, close() {} },
        cleanup() {},
        callback(value, error) { output = value; reason = error; },
        setTimeout(callback) { callback(); },
        setFaceProgress() {},
        FACE_CFG: { restoreAsProof: true, returnOnReject: true, failOpen: false },
        FACE_ENGINE: { backend: 'test' },
        FACE_REASONS: { 'no-face': 'No face found' },
        FACE_QUALITY_CODES: ['no-face'],
        loadFaceModels: async () => { calls.push('models'); return true; },
        checkFaceOnCanvas: async () => { calls.push('client'); return { valid: false, code: 'no-face' }; },
        reportFaceCheck() {},
        verifyFaceOnServer: async () => { calls.push('server'); return { ok: true, pass: false, code: 'no-face' }; },
        restoreFaceOnServer: async () => { calls.push('restore'); return null; },
    });
    vm.runInContext(handler, context);
    await context.elements.cropBtn.onclick();
    return { output, reason, calls };
}

for (const nature of ['none', 'document']) {
    test(nature + ' keeps manual cropping without face checks or restoration', async () => {
        const { output, reason, calls } = await crop(nature);
        assert.ok(output instanceof File, 'A faceless image must still finish cropping.');
        assert.equal(output._fileType, nature);
        assert.equal(output.type, 'image/jpeg');
        assert.ok(output.size > 0 && output.size <= 250 * 1024);
        assert.equal(reason, undefined);
        assert.deepEqual(calls, []);
    });
}

test('image still rejects a faceless crop after client and server checks', async () => {
    const { output, reason, calls } = await crop('image');
    assert.equal(output, null);
    assert.equal(reason, 'No face found');
    assert.deepEqual(calls, ['models', 'client', 'server', 'restore']);
});
