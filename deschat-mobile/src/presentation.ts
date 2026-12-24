import type { EncryptedMessage } from './api';

export type UiMessage = EncryptedMessage & {
  plaintext: string;
  pollData?: { question: string; options: Array<{ id: number; text: string }> };
  attachmentData?: { file_nonce: string; file_name: string; media_type: string; mime_type: string };
  voiceData?: { audio_nonce: string; duration: number; mime_type: string };
};

export function localizedError(message: string): string {
  const value = message.trim();
  if (!value) return 'Не удалось выполнить операцию. Повторите попытку.';
  if (/[А-Яа-яЁё]/.test(value)) return value;

  const normalized = value.toLowerCase();
  if (
    normalized.includes('network request failed')
    || normalized.includes('network error')
    || normalized.includes('failed to fetch')
    || normalized.includes('internet connection')
  ) return 'Нет соединения с сервером. Проверьте интернет и повторите попытку.';
  if (normalized.includes('timeout') || normalized.includes('timed out')) return 'Сервер долго не отвечает. Повторите попытку позже.';
  if (normalized.includes('unauthorized') || normalized.includes('unauthenticated')) return 'Сеанс завершён. Войдите в аккаунт снова.';
  if (normalized.includes('forbidden') || normalized.includes('permission')) return 'Недостаточно прав для выполнения этого действия.';
  if (normalized.includes('not found')) return 'Запрошенные данные не найдены.';

  // Do not hide API validation/authentication failures behind a misleading
  // "check your connection" message. Keep the server's actual response visible.
  return value;
}

export function translateMediaType(value: string): string {
  const labels: Record<string, string> = { image: 'ФОТО', video: 'ВИДЕО', audio: 'АУДИО', file: 'ФАЙЛ' };
  return labels[value.toLowerCase()] ?? 'ВЛОЖЕНИЕ';
}

export function translateReportReason(value: string): string {
  const labels: Record<string, string> = { spam: 'СПАМ', abuse: 'ОСКОРБЛЕНИЯ', harassment: 'ПРИТЕСНЕНИЕ', scam: 'МОШЕННИЧЕСТВО', inappropriate: 'НЕПРИЕМЛЕМОЕ', other: 'ДРУГОЕ' };
  return labels[value.toLowerCase()] ?? 'ДРУГАЯ ПРИЧИНА';
}

export function translateReportStatus(value: string): string {
  const labels: Record<string, string> = { new: 'Новая', reviewing: 'На рассмотрении', resolved: 'Решена', rejected: 'Отклонена' };
  return labels[value.toLowerCase()] ?? 'Неизвестный статус';
}

export function translateMeetingResponse(value: string): string {
  const labels: Record<string, string> = { accepted: 'Принято', pending: 'Ожидает ответа', maybe: 'Возможно', declined: 'Отклонено' };
  return labels[value.toLowerCase()] ?? 'Нет ответа';
}

export function translateScheduledStatus(value: string): string {
  const labels: Record<string, string> = { pending: 'Ожидает отправки', failed: 'Ошибка отправки' };
  return labels[value.toLowerCase()] ?? 'Неизвестный статус';
}

export function displayMessageText(plaintext: string, messageType: string): string {
  if (messageType === 'media' || messageType === 'file' || messageType === 'video_note') {
    try {
      const payload = JSON.parse(plaintext);
      if (payload?.type === 'attachment') return `📎 ${payload.file_name || 'Вложение'}`;
    } catch {
      // Ordinary encrypted text payload.
    }
  }
  return plaintext;
}

export function mergeMessagesPreservingHistory(previous: UiMessage[], incoming: UiMessage[]): UiMessage[] {
  const merged = new Map<number, UiMessage>();
  previous.forEach(message => merged.set(message.id, message));
  for (const message of incoming) {
    const existing = merged.get(message.id);
    if (message.activity_only && existing) {
      merged.set(message.id, { ...existing, reactions: message.reactions ?? existing.reactions });
    } else {
      merged.set(message.id, message);
    }
  }
  return [...merged.values()].sort((left, right) => left.id - right.id);
}

export function decodeMessageForDisplay(
  message: EncryptedMessage,
  keys: Map<number, Uint8Array>,
  decrypt: (ciphertext: string, key: Uint8Array) => string,
): UiMessage {
  let plaintext = '';
  let pollData: UiMessage['pollData'];
  let attachmentData: UiMessage['attachmentData'];
  let voiceData: UiMessage['voiceData'];
  if (!message.activity_only && message.message) {
    const key = keys.get(Number(message.key_epoch) || 1);
    if (!key) {
      plaintext = 'Ключ этой версии истории недоступен на устройстве.';
    } else {
      try {
        plaintext = decrypt(message.message, key);
        if (message.message_type === 'voice') {
          const payload = JSON.parse(plaintext);
          if (payload?.type === 'voice' && payload.audio_nonce) {
            voiceData = {
              audio_nonce: String(payload.audio_nonce),
              duration: Math.max(0, Number(payload.duration) || 0),
              mime_type: String(payload.mime_type || 'audio/mp4'),
            };
            plaintext = 'Голосовое сообщение';
          }
        } else if (message.message_type === 'poll') {
          const payload = JSON.parse(plaintext);
          if (payload?.type === 'poll' && Array.isArray(payload.options)) {
            pollData = {
              question: String(payload.question || ''),
              options: payload.options.map((option: any, index: number) => ({
                id: Number(option?.id ?? index),
                text: String(option?.text ?? option),
              })).filter((option: { id: number; text: string }) => option.text.trim()),
            };
            plaintext = pollData.question;
          }
        } else if (message.message_type === 'media' || message.message_type === 'file' || message.message_type === 'video_note') {
          const payload = JSON.parse(plaintext);
          if (payload?.type === 'attachment' && payload.file_nonce) {
            attachmentData = {
              file_nonce: String(payload.file_nonce),
              file_name: String(payload.file_name || 'Вложение'),
              media_type: String(payload.media_type || 'file'),
              mime_type: String(payload.mime_type || 'application/octet-stream'),
            };
            plaintext = `📎 ${attachmentData.file_name}`;
          }
        } else {
          plaintext = displayMessageText(plaintext, message.message_type);
        }
      } catch {
        plaintext = 'Не удалось расшифровать сообщение.';
      }
    }
  }
  return { ...message, plaintext, pollData, attachmentData, voiceData };
}



export function extractFirstHttpUrl(text: string): string | null {
  const match = text.match(/\\bhttps?[:][/][/][^\\s<>"'`]+/i);
  if (!match) return null;
  const url = match[0].replace(/[),.!?;:]+$/, '');
  return /^https?[:][/][/]/i.test(url) ? url : null;
}
