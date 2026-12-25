import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const sender = readFileSync(new URL('../resources/js/chat/sender.js', import.meta.url), 'utf8');
const chat = readFileSync(new URL('../resources/js/chat/index.js', import.meta.url), 'utf8');
const mobile = readFileSync(new URL('../deschat-mobile/App.tsx', import.meta.url), 'utf8');

test('web message edit snapshots immutable target and payload before composer reset', () => {
    const snapshot = sender.indexOf('const editingMessageId = this.ui.editingMessageId;');
    const clearComposer = sender.indexOf("input.value = '';");
    assert.ok(snapshot >= 0 && clearComposer > snapshot, 'edit state must be captured before clearing the composer');
    for (const field of ['editingMessageType', 'editingAttachmentPayload']) {
        const fieldSnapshot = sender.indexOf(field, snapshot);
        assert.ok(fieldSnapshot > snapshot && fieldSnapshot < clearComposer, field + ' must be captured before input events');
    }
    assert.ok(sender.includes("const method = isEditing ? 'PATCH' : 'POST';"));
    assert.ok(sender.includes('const url = isEditing'));
    assert.ok(sender.includes('`/messages/${editingMessageId}`'));
    assert.ok(sender.includes('editingMessageType, editingMessageId);'));
    assert.ok(sender.includes('const messageId = editingMessageId;'));
});

test('web emoji insertion restores the saved selection after picker focus changes', () => {
    assert.ok(chat.includes('let savedEmojiSelection = { start: 0, end: 0 }'));
    assert.ok(chat.includes("['select', 'keyup', 'click', 'blur'].forEach"));
    assert.ok(chat.includes(': savedEmojiSelection'));
    assert.ok(chat.includes("input.setRangeText(emoji, start, end, 'end')"));
    assert.ok(chat.includes('input.focus({ preventScroll: true })'));
    assert.ok(chat.includes('input.setSelectionRange(cursor, cursor)'));
});

test('Android emoji picker restores the pre-keyboard viewport, not a transient offset', () => {
    assert.ok(mobile.includes('const pendingEmojiScrollRestore = useRef<number | null>(null);'));
    assert.ok(mobile.includes('pendingEmojiScrollRestore.current = scrollOffset.current;'));
    assert.ok(mobile.includes('if (emojiPickerOpen || pendingEmojiScrollRestore.current === null) return;'));
    assert.ok(mobile.includes('}, 350);'));
    assert.ok(mobile.includes('const offset = pendingEmojiScrollRestore.current;'));
    assert.ok(mobile.includes('pendingEmojiScrollRestore.current = null;'));
    assert.ok(mobile.includes('messagesScrollRef.current?.scrollTo({ y: offset, animated: false })'));
});
