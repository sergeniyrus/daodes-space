import {
    ClassicEditor,
    Essentials,
    Autoformat,
    Bold,
    Italic,
    BlockQuote,
    Heading,
    Image,
    ImageCaption,
    ImageStyle,
    ImageToolbar,
    Indent,
    Link,
    List,
    MediaEmbed,
    Paragraph,
    PasteFromOffice,
    PictureEditing,
    Table,
    TableToolbar,
    TextTransformation,
} from 'ckeditor5';

import 'ckeditor5/ckeditor5.css';

const editorPlugins = [
    Essentials,
    Autoformat,
    Bold,
    Italic,
    BlockQuote,
    Heading,
    Image,
    ImageCaption,
    ImageStyle,
    ImageToolbar,
    Indent,
    Link,
    List,
    MediaEmbed,
    Paragraph,
    PasteFromOffice,
    PictureEditing,
    Table,
    TableToolbar,
    TextTransformation,
];

const editorToolbar = [
    'undo',
    'redo',
    '|',
    'heading',
    '|',
    'bold',
    'italic',
    '|',
    'link',
    'insertTable',
    'blockQuote',
    'mediaEmbed',
    '|',
    'bulletedList',
    'numberedList',
    'outdent',
    'indent',
];

export function createDaodesEditor(element) {
    if (!element || element.dataset.ckeditorInitialized === 'true') {
        return Promise.resolve(null);
    }

    element.dataset.ckeditorInitialized = 'true';

    return ClassicEditor.create({
        attachTo: element,
        licenseKey: 'GPL',
        plugins: editorPlugins,
        toolbar: editorToolbar,
        image: {
            toolbar: [
                'imageStyle:inline',
                'imageStyle:block',
                'imageStyle:side',
                '|',
                'toggleImageCaption',
                'imageTextAlternative',
            ],
        },
        table: {
            contentToolbar: [
                'tableColumn',
                'tableRow',
                'mergeTableCells',
            ],
        },
        language: 'en',
    }).catch((error) => {
        delete element.dataset.ckeditorInitialized;
        console.error('[DAODES CKEditor] Initialization failed:', error);
        return null;
    });
}

export function initializeDaodesEditors(selectors) {
    const editors = {};

    for (const [name, selector] of Object.entries(selectors)) {
        const element = document.querySelector(selector);

        if (element) {
            editors[name] = createDaodesEditor(element);
        }
    }

    return Promise.all(Object.entries(editors).map(async ([name, promise]) => {
        const editor = await promise;

        if (editor) {
            window[name] = editor;
        }
    }));
}

export function onDomReady(callback) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', callback, { once: true });
    } else {
        callback();
    }
}
