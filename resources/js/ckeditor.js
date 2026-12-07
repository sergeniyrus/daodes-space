import { initializeDaodesEditors, onDomReady } from './ckeditor-config.js';

onDomReady(() => {
    initializeDaodesEditors({
        editor: '#editor',
    });
});
