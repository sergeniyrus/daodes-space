import 'fast-text-encoding';
import nacl from 'tweetnacl';
import { getRandomBytes } from 'expo-crypto';
import { fromByteArray, toByteArray } from 'base64-js';

nacl.setPRNG((target, length) => {
  target.set(getRandomBytes(length));
});

const encoder = new TextEncoder();
const decoder = new TextDecoder();

export const encodeBase64 = (bytes: Uint8Array): string => fromByteArray(bytes);
export const decodeBase64 = (value: string): Uint8Array => toByteArray(value);

export function createDeviceUuid(): string {
  const bytes = getRandomBytes(16);
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

export function createDeviceKeyPair(): { publicKey: Uint8Array; privateKey: Uint8Array } {
  const pair = nacl.box.keyPair();
  return { publicKey: pair.publicKey, privateKey: pair.secretKey };
}

export function encryptDeviceBackup(privateKey: Uint8Array, accountSecret: Uint8Array) {
  const nonce = nacl.randomBytes(nacl.secretbox.nonceLength);
  const encrypted = nacl.secretbox(privateKey, nonce, accountSecret);
  if (!encrypted) throw new Error('Не удалось создать резервную копию ключа устройства.');
  return { encrypted: encodeBase64(encrypted), nonce: encodeBase64(nonce) };
}

export function decryptDeviceBackup(
  encryptedPrivateKey: string,
  nonce: string,
  accountSecret: Uint8Array,
  expectedPublicKey: string,
): Uint8Array {
  const privateKey = nacl.secretbox.open(
    decodeBase64(encryptedPrivateKey),
    decodeBase64(nonce),
    accountSecret,
  );
  if (!privateKey || privateKey.length !== nacl.box.secretKeyLength) {
    throw new Error('Не удалось восстановить ключ устройства. Проверьте Seed v2 и passphrase.');
  }
  const actualPublicKey = encodeBase64(nacl.scalarMult.base(privateKey));
  if (actualPublicKey !== expectedPublicKey) {
    privateKey.fill(0);
    throw new Error('Восстановленный ключ не соответствует публичному ключу устройства.');
  }
  return privateKey;
}

export function openSeedChallenge(
  challenge: { encrypted_challenge: string; nonce: string; server_public_key: string },
  accountSecret: Uint8Array,
): Uint8Array {
  const plaintext = nacl.box.open(
    decodeBase64(challenge.encrypted_challenge),
    decodeBase64(challenge.nonce),
    decodeBase64(challenge.server_public_key),
    accountSecret,
  );
  if (!plaintext) throw new Error('Seed v2 не прошёл криптографическую проверку.');
  return plaintext;
}

export function decryptChatKeyEnvelopes(
  envelopes: Array<{
    key_epoch: number;
    encrypted_key: string;
    nonce: string;
    initiator_public_key: string;
    key_scope?: 'device' | 'account';
  }>,
  devicePrivateKey: Uint8Array,
  accountSecret?: Uint8Array,
): Map<number, Uint8Array> {
  const keys = new Map<number, Uint8Array>();
  for (const envelope of envelopes) {
    const recipientSecret = envelope.key_scope === 'account' ? accountSecret : devicePrivateKey;
    if (!recipientSecret) continue;
    const chatKey = nacl.box.open(
      decodeBase64(envelope.encrypted_key),
      decodeBase64(envelope.nonce),
      decodeBase64(envelope.initiator_public_key),
      recipientSecret,
    );
    if (chatKey && chatKey.length === nacl.secretbox.keyLength) {
      keys.set(Number(envelope.key_epoch) || 1, chatKey);
    }
  }
  return keys;
}

export function decryptMessagePayload(payload: string, chatKey: Uint8Array): string {
  const separator = payload.indexOf('|');
  if (separator <= 0) throw new Error('Зашифрованное сообщение имеет неверный формат.');
  const nonce = decodeBase64(payload.slice(0, separator));
  const ciphertext = decodeBase64(payload.slice(separator + 1));
  const plaintext = nacl.secretbox.open(ciphertext, nonce, chatKey);
  if (!plaintext) throw new Error('Не удалось расшифровать сообщение этим ключом.');
  return decoder.decode(plaintext);
}

export function encryptMessagePayload(plaintext: string, chatKey: Uint8Array, keyEpoch = 1) {
  const nonce = nacl.randomBytes(nacl.secretbox.nonceLength);
  const ciphertext = nacl.secretbox(encoder.encode(plaintext), nonce, chatKey);
  if (!ciphertext) throw new Error('Не удалось зашифровать сообщение.');
  return {
    message: encodeBase64(ciphertext),
    nonce: encodeBase64(nonce),
    keyEpoch,
  };
}

export function createChatKey(): Uint8Array {
  return nacl.randomBytes(nacl.secretbox.keyLength);
}

export function encryptChatKeyForDevice(
  chatKey: Uint8Array,
  recipientPublicKey: string,
  senderPrivateKey: Uint8Array,
): { encrypted_key: string; nonce: string } {
  const nonce = nacl.randomBytes(nacl.box.nonceLength);
  const encrypted = nacl.box(chatKey, nonce, decodeBase64(recipientPublicKey), senderPrivateKey);
  if (!encrypted) throw new Error('Не удалось подготовить ключ для устройства участника.');
  return { encrypted_key: encodeBase64(encrypted), nonce: encodeBase64(nonce) };
}

export function encryptAttachmentBytes(
  fileBytes: Uint8Array,
  chatKey: Uint8Array,
): { encryptedBytes: Uint8Array; fileNonce: string } {
  const nonce = nacl.randomBytes(nacl.secretbox.nonceLength);
  const encryptedBytes = nacl.secretbox(fileBytes, nonce, chatKey);
  if (!encryptedBytes) throw new Error('Не удалось зашифровать файл.');
  return { encryptedBytes, fileNonce: encodeBase64(nonce) };
}

export function decryptAttachmentBytes(
  encryptedBytes: Uint8Array,
  fileNonce: string,
  chatKey: Uint8Array,
): Uint8Array {
  const plaintext = nacl.secretbox.open(encryptedBytes, decodeBase64(fileNonce), chatKey);
  if (!plaintext) throw new Error('Не удалось расшифровать вложение.');
  return plaintext;
}
