import { initializeDaodesEditors, onDomReady } from './ckeditor-config.js';

let editor_ru, editor_en;

onDomReady(async () => {
    await initializeDaodesEditors({
        editor_ru: '#editor-ru',
        editor_en: '#editor-en',
    });

    editor_ru = window.editor_ru ?? null;
    editor_en = window.editor_en ?? null;
});
