(function () {
    'use strict';

    function fieldAllowed(name) {
        return /^(?:fields\[[\w]+\]|names\[[\w]+\]\[[\w]+\]|family_members\[\d+\]\[[\w]+\])$/.test(name);
    }

    async function open(key) {
        const db = await new Promise(function (resolve, reject) {
            if (!window.indexedDB) {
                reject(new Error('التخزين المحلي غير متاح في هذا المتصفح.'));
                return;
            }
            const request = indexedDB.open('alhayahSponsorshipUpdateDrafts', 1);
            request.onupgradeneeded = function () {
                request.result.createObjectStore('drafts', {keyPath: 'key'});
                const files = request.result.createObjectStore('files', {keyPath: ['draftKey', 'id']});
                files.createIndex('draftKey', 'draftKey');
            };
            request.onerror = function () { reject(request.error); };
            request.onblocked = function () { reject(new Error('أغلق النسخ الأخرى من صفحة التحديث ثم أعد المحاولة.')); };
            request.onsuccess = function () { resolve(request.result); };
        });
        db.onversionchange = function () { db.close(); };
        let queue = Promise.resolve();
        let knownFiles = new Map();

        function serial(action) {
            const pending = queue.then(action);
            queue = pending.catch(function () {});
            return pending;
        }

        function transaction(mode, action) {
            return new Promise(function (resolve, reject) {
                const tx = db.transaction(['drafts', 'files'], mode);
                let result;
                let failure;
                tx.oncomplete = function () { resolve(typeof result === 'function' ? result() : result); };
                tx.onerror = function () { failure = failure || tx.error; };
                tx.onabort = function () { reject(failure || tx.error || new Error('تعذر حفظ المسودة على الجهاز.')); };
                try {
                    result = action(tx.objectStore('drafts'), tx.objectStore('files'));
                } catch (error) {
                    failure = error;
                    tx.abort();
                }
            });
        }

        return {
            load: function () {
                return serial(async function () {
                    const saved = await transaction('readonly', function (drafts, files) {
                        const state = drafts.get(key);
                        const blobs = files.index('draftKey').getAll(key);
                        return function () { return {state: state.result, blobs: blobs.result}; };
                    });
                    if (!saved.state) return null;
                    if (saved.state.version !== 1) throw new Error('نسخة المسودة غير مدعومة؛ لم تُحذف بياناتها.');
                    const blobs = new Map(saved.blobs.map(function (row) { return [row.id, row]; }));
                    const attachments = saved.state.attachments.map(function (item) {
                        const row = blobs.get(item.id);
                        if (!row?.blob) throw new Error('تعذر قراءة ملف من المسودة؛ لم تُحذف بياناتها.');
                        const file = new File([row.blob], row.name, {type: row.type, lastModified: row.lastModified});
                        return {...item, file: file};
                    });
                    knownFiles = new Map(attachments.map(function (item) { return [item.id, item.file]; }));
                    return {...saved.state, attachments: attachments};
                });
            },
            save: function (snapshot) {
                const fields = snapshot.fields.filter(function (field) { return fieldAllowed(field.name); })
                    .map(function (field) { return {name: field.name, value: field.value, checked: field.checked}; });
                const familyRows = snapshot.familyRows.map(function (row) { return {index: row.index, id: row.id}; });
                const attachments = snapshot.attachments.map(function (item) {
                    return {id: item.id, personKey: item.personKey, docTypeId: item.docTypeId,
                        needsCrop: !!item.needsCrop, file: item.file};
                });
                return serial(async function () {
                    const nextFiles = new Map(attachments.map(function (item) { return [item.id, item.file]; }));
                    await transaction('readwrite', function (drafts, files) {
                        drafts.put({key: key, version: 1, savedAt: Date.now(), fields: fields, familyRows: familyRows,
                            attachments: attachments.map(function (item) {
                                return {id: item.id, personKey: item.personKey, docTypeId: item.docTypeId, needsCrop: item.needsCrop};
                            })});
                        attachments.forEach(function (item) {
                            if (knownFiles.get(item.id) === item.file) return;
                            files.put({draftKey: key, id: item.id, blob: item.file,
                                name: item.file.name, type: item.file.type, lastModified: item.file.lastModified});
                        });
                        knownFiles.forEach(function (_, id) {
                            if (!nextFiles.has(id)) files.delete([key, id]);
                        });
                    });
                    knownFiles = nextFiles;
                });
            },
            clear: function () {
                return serial(async function () {
                    await transaction('readwrite', function (drafts, files) {
                        drafts.delete(key);
                        const cursor = files.index('draftKey').openCursor(key);
                        cursor.onsuccess = function () {
                            if (!cursor.result) return;
                            cursor.result.delete();
                            cursor.result.continue();
                        };
                    });
                    knownFiles.clear();
                });
            },
            close: function () { db.close(); }
        };
    }

    window.PortalUpdateDraft = {open: open, fieldAllowed: fieldAllowed};
})();
