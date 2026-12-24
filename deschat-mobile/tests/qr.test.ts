import test from 'node:test';
import assert from 'node:assert/strict';
import { parseBrowserLoginQr } from '../src/qr';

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
