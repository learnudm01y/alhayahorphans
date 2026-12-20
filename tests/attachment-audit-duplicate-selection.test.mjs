import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const source = readFileSync('resources/views/admin/dashboard/attachment-audit/index.blade.php', 'utf8');
const start = source.indexOf("    $('#btn-delete-keep-newest-doc').on('click', function() {");
const end = source.indexOf('    function deleteMultiple(ids) {', start);
assert.ok(start >= 0 && end > start);
const handler = source.slice(start, end);

async function selectDuplicates(groups, confirmed = true) {
    let click;
    const dialogs = [];
    const deletions = [];
    const context = vm.createContext({
        duplicatesData: groups,
        $() { return { on(event, callback) { click = callback; } }; },
        Swal: {
            fire(...args) {
                dialogs.push(args);
                return Promise.resolve({ isConfirmed: confirmed });
            },
        },
        deleteMultiple(ids) { deletions.push(Array.from(ids)); },
    });
    vm.runInContext(handler, context);
    await click();
    return { dialogs, deletions };
}

const mixedGroups = [
    { file_type_nature: 'document', records: [{ id: 11 }, { id: 12 }, { id: 13 }] },
    { file_type_nature: 'none', records: [{ id: 21 }, { id: 22 }] },
    { file_type_nature: 'image', records: [{ id: 31 }, { id: 32 }] },
    { file_type_nature: null, records: [{ id: 41 }, { id: 42 }] },
    { file_type_nature: 'unexpected', records: [{ id: 51 }, { id: 52 }] },
];

test('selects old document and no-check duplicates while keeping the newest and excluding other natures', async () => {
    const { dialogs, deletions } = await selectDuplicates(mixedGroups);
    assert.deepEqual(deletions, [[11, 12, 21]]);
    const confirmation = dialogs[0][0];
    assert.equal(confirmation.showCancelButton, true);
    assert.match(confirmation.title, /وثيقة.*بدون فحص/);
    assert.match(confirmation.html, /<strong>3<\/strong> ملف قديم/);
    assert.match(confirmation.html, /<strong>2<\/strong> مجموعة/);
    assert.match(confirmation.html, /وثيقة.*بدون فحص/);
});

test('no-check-only duplicates receive a confirmation and retain the newest attachment', async () => {
    const { dialogs, deletions } = await selectDuplicates([
        { file_type_nature: 'none', records: [{ id: 70 }, { id: 71 }, { id: 72 }] },
    ]);
    assert.deepEqual(deletions, [[70, 71]]);
    assert.equal(dialogs.length, 1);
});

test('documents still retain the newest attachment', async () => {
    const { deletions } = await selectDuplicates([
        { file_type_nature: 'document', records: [{ id: 80 }, { id: 81 }] },
    ]);
    assert.deepEqual(deletions, [[80]]);
});

test('cancelling the confirmation never starts deletion', async () => {
    const { dialogs, deletions } = await selectDuplicates(mixedGroups, false);
    assert.equal(dialogs.length, 1);
    assert.deepEqual(deletions, []);
});

for (const nature of ['image', null, '', 'unexpected']) {
    test(String(nature) + ' alone shows an information message without deleting anything', async () => {
        const { dialogs, deletions } = await selectDuplicates([
            { file_type_nature: nature, records: [{ id: 90 }, { id: 91 }] },
        ]);
        assert.deepEqual(deletions, []);
        assert.equal(dialogs[0][2], 'info');
        assert.match(dialogs[0][1], /وثيقة.*بدون فحص/);
    });
}

test('empty results never start deletion', async () => {
    const { dialogs, deletions } = await selectDuplicates([]);
    assert.deepEqual(deletions, []);
    assert.equal(dialogs[0][2], 'info');
});
