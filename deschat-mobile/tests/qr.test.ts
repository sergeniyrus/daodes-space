import test from 'node:test';
import assert from 'node:assert/strict';
import { calculateDevicePairingSafetyCode, parseBrowserLoginQr, parseDevicePairingQr } from '../src/qr';

const id = '804b7982-2535-4b38-841f-30958d127d79';

test('accepts canonical DAODES browser QR URLs', () => {
  assert.equal(parseBrowserLoginQr(`https://daodes.space/login/qr/${id}`), id);
  assert.equal(parseBrowserLoginQr(`https://www.daodes.space/login/qr/${id}/?source=desktop#confirm`), id);
});

test('rejects insecure, lookalike and unrelated QR payloads', () => {
  assert.equal(parseBrowserLoginQr(`http://daodes.space/login/qr/${id}`), null);
  assert.equal(parseBrowserLoginQr(`https://daodes.space.evil.example/login/qr/${id}`), null);
  assert.equal(parseBrowserLoginQr(`https://evil.example/login/qr/${id}`), null);
  assert.equal(parseBrowserLoginQr(`https://daodes.space/login/qr/${id}/approve`), null);
  assert.equal(parseBrowserLoginQr('not a url'), null);
  assert.equal(parseBrowserLoginQr('   '), null);
});


test('parses only an unexpired canonical new-device pairing QR fragment', () => {
  const capability = 'A'.repeat(43);
  const url = `https://daodes.space/deschat/download#device-pair=v1&challenge=${id}&cap=${capability}&expires=2000000120`;
  assert.deepEqual(parseDevicePairingQr(url, 2000000000), {
    challengeId: id,
    joinCapability: capability,
    expiresAt: 2000000120,
  });
  assert.equal(parseDevicePairingQr(url, 2000000121), null);
  assert.equal(parseDevicePairingQr(url.replace('https://', 'http://'), 2000000000), null);
  assert.equal(parseDevicePairingQr(url.replace('daodes.space', 'daodes.space.evil.example'), 2000000000), null);
  assert.equal(parseDevicePairingQr(url.replace('/deschat/download', '/login/qr/' + id), 2000000000), null);
});

test('derives a six-word pairing safety code from the complete transcript', () => {
  const state = {
    origin: 'https://daodes.space',
    challenge_id: id,
    join_nonce: 'N'.repeat(43),
    authorized_device: {
      device_id: '00000000-0000-4000-8000-000000000002',
      device_name: 'DAODES Web',
      device_public_key: 'A'.repeat(44),
    },
    device: {
      device_id: '00000000-0000-4000-8000-000000000001',
      device_name: 'DAODES DESChat · Android',
      device_public_key: 'P'.repeat(44),
      client_nonce: 'C'.repeat(22),
    },
  };
  const code = calculateDevicePairingSafetyCode(state);
  assert.equal(code.split(' · ').length, 6);
  assert.equal(code, calculateDevicePairingSafetyCode(state));
  assert.notEqual(code, calculateDevicePairingSafetyCode({
    ...state,
    device: { ...state.device, device_public_key: 'Q'.repeat(44) },
  }));
});
