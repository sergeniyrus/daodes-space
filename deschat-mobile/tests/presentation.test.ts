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
