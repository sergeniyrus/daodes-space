import nacl from 'tweetnacl';
import { fromByteArray, toByteArray } from 'base64-js';

// Keep signaling's pure codec independent from crypto.ts, which initializes
// Expo Crypto and React Native-specific runtime dependencies.
const encodeBase64 = (bytes: Uint8Array): string => fromByteArray(bytes);
const decodeBase64 = (value: string): Uint8Array => toByteArray(value);

export function encryptCallSignal(value: unknown, chatKey: Uint8Array): string {
  if (!(chatKey instanceof Uint8Array) || chatKey.byteLength !== 32) {
    throw new Error('Для защищённого звонка нужен 32-байтовый ключ чата.');
  }

  const nonce = nacl.randomBytes(nacl.secretbox.nonceLength);
  const plaintext = new TextEncoder().encode(JSON.stringify(value));
  const ciphertext = nacl.secretbox(plaintext, nonce, chatKey);
  if (!ciphertext) throw new Error('Не удалось зашифровать сигнал звонка.');

  return JSON.stringify({
    nonce: encodeBase64(nonce),
    ciphertext: encodeBase64(ciphertext),
  });
}

export function decryptCallSignal(value: string, chatKey: Uint8Array): unknown {
  if (!(chatKey instanceof Uint8Array) || chatKey.byteLength !== 32) {
    throw new Error('Для защищённого звонка нужен 32-байтовый ключ чата.');
  }

  const packet = JSON.parse(value) as { nonce?: unknown; ciphertext?: unknown };
  if (typeof packet.nonce !== 'string' || typeof packet.ciphertext !== 'string') {
    throw new Error('Неверный формат зашифрованного сигнала звонка.');
  }

  const nonce = decodeBase64(packet.nonce);
  const ciphertext = decodeBase64(packet.ciphertext);
  if (nonce.byteLength !== nacl.secretbox.nonceLength) {
    throw new Error('Неверная длина nonce сигнала звонка.');
  }

  const plaintext = nacl.secretbox.open(ciphertext, nonce, chatKey);
  if (!plaintext) throw new Error('Не удалось проверить зашифрованный сигнал звонка.');

  return JSON.parse(new TextDecoder().decode(plaintext));
}
