import test from 'node:test';
import assert from 'node:assert/strict';
import {
  localizedError,
  translateMediaType,
  translateReportReason,
  translateReportStatus,
  translateMeetingResponse,
  translateScheduledStatus,
  displayMessageText,
  decodeMessageForDisplay,
  mergeMessagesPreservingHistory,
  extractFirstHttpUrl,
} from '../src/presentation';
import type { EncryptedMessage } from '../src/api';

test('localizedError maps common transport and authorization failures', () => {
  assert.match(localizedError('Network request failed'), /Нет соединения/);
  assert.match(localizedError('Request timed out'), /долго не отвечает/);
  assert.match(localizedError('Unauthenticated'), /Сеанс завершён/);
  assert.equal(localizedError(''), 'Не удалось выполнить операцию. Повторите попытку.');
  assert.equal(localizedError('Ошибка сервера'), 'Ошибка сервера');
});

test('media and moderation labels stay localized', () => {
  assert.equal(translateMediaType('image'), 'ФОТО');
  assert.equal(translateMediaType('unknown'), 'ВЛОЖЕНИЕ');
  assert.equal(translateReportReason('spam'), 'СПАМ');
  assert.equal(translateReportStatus('reviewing'), 'На рассмотрении');
  assert.equal(translateMeetingResponse('accepted'), 'Принято');
  assert.equal(translateScheduledStatus('failed'), 'Ошибка отправки');
});

test('displayMessageText preserves ordinary text and labels attachment payloads', () => {
  assert.equal(displayMessageText('Привет', 'text'), 'Привет');
  assert.equal(displayMessageText(JSON.stringify({ type: 'attachment', file_name: 'photo.jpg' }), 'media'), '📎 photo.jpg');
  assert.equal(displayMessageText('{broken', 'file'), '{broken');
});

test('message presentation never fabricates a missing historical key', () => {
  const message = {
    activity_only: false,
    message: 'ciphertext',
    key_epoch: 1,
    message_type: 'text',
  } as unknown as EncryptedMessage;
  const decoded = decodeMessageForDisplay(message, new Map(), (ciphertext) => ciphertext);
  assert.equal(decoded.plaintext, 'Ключ этой версии истории недоступен на устройстве.');
});


test('message polling appends new messages without dropping loaded history', () => {
  const previous = [
    { id: 1, plaintext: 'oldest', activity_only: false, reactions: [] },
    { id: 2, plaintext: 'latest', activity_only: false, reactions: [] },
  ] as any;
  const incoming = [
    { id: 2, plaintext: '', activity_only: true, reactions: [{ reaction: '❤️', count: 1, mine: false }] },
    { id: 3, plaintext: 'new message', activity_only: false, reactions: [] },
  ] as any;
  const merged = mergeMessagesPreservingHistory(previous, incoming);
  assert.deepEqual(merged.map(message => message.id), [1, 2, 3]);
  assert.equal(merged[0].plaintext, 'oldest');
  assert.equal(merged[1].plaintext, 'latest');
  assert.equal(merged[1].reactions?.[0].reaction, '❤️');
  assert.equal(merged[2].plaintext, 'new message');
});


test('voice message payload is decoded into playable metadata', () => {
  const payload = JSON.stringify({
    type: 'voice',
    audio_nonce: 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA',
    duration: 12,
    mime_type: 'audio/mp4',
  });
  const message = {
    activity_only: false,
    message: 'ciphertext',
    key_epoch: 1,
    message_type: 'voice',
    attachments: [{ id: 44, media_type: 'audio', byte_size: 2048 }],
  } as unknown as EncryptedMessage;
  const decoded = decodeMessageForDisplay(message, new Map([[1, new Uint8Array(32)]]), () => payload);
  assert.equal(decoded.plaintext, 'Голосовое сообщение');
  assert.equal(decoded.voiceData?.duration, 12);
  assert.equal(decoded.voiceData?.mime_type, 'audio/mp4');
  assert.equal(decoded.voiceData?.audio_nonce, 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA');
});


test('link preview URL extraction ignores trailing punctuation and rejects non-URLs', () => {
  assert.equal(extractFirstHttpUrl('Смотри: https://example.com/path?q=1).'), 'https://example.com/path?q=1');
  assert.equal(extractFirstHttpUrl('Обычный текст без ссылки'), null);
  assert.equal(extractFirstHttpUrl('javascript:alert(1)'), null);
});
