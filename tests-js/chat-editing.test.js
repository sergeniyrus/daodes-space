import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const sender = readFileSync(new URL('../resources/js/chat/sender.js', import.meta.url), 'utf8');
const chat = readFileSync(new URL('../resources/js/chat/index.js', import.meta.url), 'utf8');

test('web message edit keeps its target id before composer input events', () => {
    const snapshot = sender.indexOf('const editingMessageId = this.ui.editingMessageId;');
    const clearComposer = sender.indexOf("input.value = '';");
    assert.ok(snapshot >= 0 && clearComposer > snapshot, 'edit id must be captured before clearing the composer');
    assert.match(sender, /const method = isEditing \\? 'PATCH' : 'POST'/);
    assert.match(sender, /commitEdit\\(data, nonceB64, encrypted, text, editingAttachmentPayload, this\\.ui\\.editingMessageType \\|\\| 'text', editingMessageId\\)/);
    assert.match(sender, /const url = isEditing[\\s\\S]*?messages\\/\\$\\{editingMessageId\\}/);
});

test('web emoji insertion restores the saved selection after picker focus changes', () => {
    assert.match(chat, /let savedEmojiSelection = \\{ start: 0, end: 0 \\}/);
    assert.match(chat, /\\['select', 'keyup', 'click', 'blur'\\]\\.forEach/);
    assert.match(chat, /: savedEmojiSelection/);
    assert.match(chat, /input\\.setRangeText\\(emoji, start, end, 'end'\\)/);
    assert.match(chat, /input\\.focus\\(\\{ preventScroll: true \\}\\)/);
    assert.match(chat, /input\\.setSelectionRange\\(cursor, cursor\\)/);
});
