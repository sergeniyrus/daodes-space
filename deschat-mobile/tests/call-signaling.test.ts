import assert from 'node:assert/strict';
import test from 'node:test';
import { randomFillSync } from 'node:crypto';
import nacl from 'tweetnacl';

nacl.setPRNG((target, length) => { randomFillSync(target, 0, length); });
import { decryptCallSignal, encryptCallSignal } from '../src/call-signaling';

test('direct-call signaling is encrypted and round-trips with the chat key', () => {
  const key = Uint8Array.from({ length: 32 }, (_, index) => (index * 11 + 7) & 0xff);
  const payload = {
    type: 'offer',
    sdp: 'v=0\r\no=- synthetic-call-sdp',
    candidates: [{ candidate: 'candidate:synthetic', sdpMid: '0' }],
  };

  const encrypted = encryptCallSignal(payload, key);
  assert.equal(encrypted.includes(payload.sdp), false);
  assert.deepEqual(decryptCallSignal(encrypted, key), payload);
});

test('direct-call signaling rejects a wrong key and modified ciphertext', () => {
  const key = new Uint8Array(32).fill(0x31);
  const wrongKey = new Uint8Array(32).fill(0x32);
  const encrypted = encryptCallSignal({ type: 'answer', sdp: 'synthetic-answer' }, key);
  const packet = JSON.parse(encrypted) as { nonce: string; ciphertext: string };
  const bytes = Buffer.from(packet.ciphertext, 'base64');
  bytes[bytes.length - 1] ^= 0x01;
  const tampered = JSON.stringify({ ...packet, ciphertext: bytes.toString('base64') });

  assert.throws(() => decryptCallSignal(encrypted, wrongKey));
  assert.throws(() => decryptCallSignal(tampered, key));
});

test('direct-call signaling rejects invalid chat-key lengths', () => {
  assert.throws(() => encryptCallSignal({ type: 'ice' }, new Uint8Array(31)));
  assert.throws(() => decryptCallSignal('{}', new Uint8Array(33)));
});
