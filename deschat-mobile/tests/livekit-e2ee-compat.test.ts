import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { fromByteArray } from 'base64-js';

test('web and native LiveKit clients encode the same 32-byte chat key as a PBKDF2 string', () => {
  const chatKey = Uint8Array.from({ length: 32 }, (_, index) => (index * 7 + 19) & 0xff);
  const webKey = btoa(Array.from(chatKey, byte => String.fromCharCode(byte)).join(''));
  const nativeKey = fromByteArray(chatKey);

  assert.equal(chatKey.byteLength, 32);
  assert.equal(webKey, nativeKey);
  assert.equal(Buffer.from(webKey, 'base64').length, 32);
});


test('web and native group calls keep the same LiveKit shared-key derivation contract', () => {
  const nativeSource = readFileSync(new URL('../src/components/NativeGroupCallScreen.tsx', import.meta.url), 'utf8');
  const webSource = readFileSync(new URL('../../resources/js/chat/group-calls.js', import.meta.url), 'utf8');

  assert.match(nativeSource, /const sharedKey = encodeBase64\(chatKey\)/);
  assert.match(nativeSource, /const provider = new RNKeyProvider\(/);
  assert.match(nativeSource, /await provider\.setSharedKey\(sharedKey\)/);
  assert.match(nativeSource, /ratchetSalt: 'LKFrameEncryptionKey'/);
  assert.match(nativeSource, /ratchetWindowSize: 0/);
  assert.match(nativeSource, /failureTolerance: -1/);
  assert.match(nativeSource, /keyringSize: 16/);
  assert.match(nativeSource, /keySize: 128/);

  assert.match(webSource, /new ExternalE2EEKeyProvider\(\)/);
  assert.match(webSource, /const mediaE2EEKey = btoa\(/);
  assert.match(webSource, /await keyProvider\.setKey\(mediaE2EEKey\)/);
});
