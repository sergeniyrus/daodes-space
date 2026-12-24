import * as FileSystem from 'expo-file-system/legacy';
import nacl from 'tweetnacl';
import { decodeBase64, encodeBase64 } from './crypto';

const directory = `${FileSystem.documentDirectory ?? ''}deschat-drafts/`;

function draftPath(userId: number, chatId: number, topicId: number | null): string {
  return `${directory}draft-${userId}-${chatId}-${topicId ?? 'main'}.json`;
}

export async function saveEncryptedDraft(
  userId: number,
  chatId: number,
  topicId: number | null,
  text: string,
  chatKey: Uint8Array,
): Promise<void> {
  const path = draftPath(userId, chatId, topicId);
  if (!text.trim()) {
    await FileSystem.deleteAsync(path, { idempotent: true }).catch(() => {});
    return;
  }
  if (!FileSystem.documentDirectory) return;

  await FileSystem.makeDirectoryAsync(directory, { intermediates: true });
  const nonce = nacl.randomBytes(nacl.secretbox.nonceLength);
  const plaintext = new TextEncoder().encode(text);
  const ciphertext = nacl.secretbox(plaintext, nonce, chatKey);
  try {
    await FileSystem.writeAsStringAsync(path, JSON.stringify({
      version: 1,
      nonce: encodeBase64(nonce),
      ciphertext: encodeBase64(ciphertext),
    }));
  } finally {
    plaintext.fill(0);
    ciphertext.fill(0);
    nonce.fill(0);
  }
}

export async function loadEncryptedDraft(
  userId: number,
  chatId: number,
  topicId: number | null,
  chatKey: Uint8Array,
): Promise<string> {
  try {
    const raw = await FileSystem.readAsStringAsync(draftPath(userId, chatId, topicId));
    const payload = JSON.parse(raw) as { version?: number; nonce?: string; ciphertext?: string };
    if (payload.version !== 1 || !payload.nonce || !payload.ciphertext) return '';
    const nonce = decodeBase64(payload.nonce);
    const ciphertext = decodeBase64(payload.ciphertext);
    const plaintext = nacl.secretbox.open(ciphertext, nonce, chatKey);
    nonce.fill(0);
    ciphertext.fill(0);
    if (!plaintext) return '';
    try {
      return new TextDecoder().decode(plaintext);
    } finally {
      plaintext.fill(0);
    }
  } catch {
    return '';
  }
}
