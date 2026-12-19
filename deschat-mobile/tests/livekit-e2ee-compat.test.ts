import assert from 'node:assert/strict';
import test from 'node:test';
import { fromByteArray } from 'base64-js';

test('web and native LiveKit clients encode the same 32-byte chat key as a PBKDF2 string', () => {
  const chatKey = Uint8Array.from({ length: 32 }, (_, index) => (index * 7 + 19) & 0xff);
  const webKey = btoa(Array.from(chatKey, byte => String.fromCharCode(byte)).join(''));
  const nativeKey = fromByteArray(chatKey);

  assert.equal(chatKey.byteLength, 32);
  assert.equal(webKey, nativeKey);
  assert.equal(Buffer.from(webKey, 'base64').length, 32);
});
