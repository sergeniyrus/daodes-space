import test from 'node:test';
import assert from 'node:assert/strict';
import { webcrypto } from 'node:crypto';
import {
    encryptDevicePrivateKey,
    decryptDevicePrivateKey,
} from '../resources/js/chat/device-key-storage.js';

if (!globalThis.crypto) globalThis.crypto = webcrypto;
if (!globalThis.btoa) globalThis.btoa = value => Buffer.from(value, 'binary').toString('base64');
if (!globalThis.atob) globalThis.atob = value => Buffer.from(value, 'base64').toString('binary');

test('device private key is encrypted with a non-extractable local CryptoKey', async () => {
    const privateKey = new Uint8Array(32).fill(37);
    const record = await encryptDevicePrivateKey(7, 'device-uuid', privateKey, 'public-key');
    assert.equal(record.wrappingKey.extractable, false);
    assert.deepEqual(await decryptDevicePrivateKey(7, 'device-uuid', record), privateKey);
});

test('device key ciphertext is bound to account, device id, and public key', async () => {
    const privateKey = new Uint8Array(32).fill(91);
    const record = await encryptDevicePrivateKey(7, 'device-uuid', privateKey, 'public-key');
    await assert.rejects(decryptDevicePrivateKey(8, 'device-uuid', record));
    await assert.rejects(decryptDevicePrivateKey(7, 'other-device', record));
    await assert.rejects(decryptDevicePrivateKey(7, 'device-uuid', { ...record, publicKey: 'other-public-key' }));
});
