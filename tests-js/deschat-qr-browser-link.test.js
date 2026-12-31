import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import nacl from 'tweetnacl';

test('QR Seed v2 transfer and browser device backup stay encrypted client-side', () => {
    const accountSecret = new Uint8Array(32).fill(17);
    const qrPair = nacl.box.keyPair();
    const browserDevicePair = nacl.box.keyPair();
    const accountPublicKey = nacl.scalarMult.base(accountSecret);
    const qrNonce = nacl.randomBytes(nacl.box.nonceLength);

    const encryptedAccountSecret = nacl.box(accountSecret, qrNonce, qrPair.publicKey, accountSecret);
    const browserSecret = nacl.box.open(encryptedAccountSecret, qrNonce, accountPublicKey, qrPair.secretKey);
    assert.deepEqual(browserSecret, accountSecret);

    const backupNonce = nacl.randomBytes(nacl.secretbox.nonceLength);
    const encryptedDevicePrivateKey = nacl.secretbox(browserDevicePair.secretKey, backupNonce, browserSecret);
    const restoredDevicePrivateKey = nacl.secretbox.open(encryptedDevicePrivateKey, backupNonce, accountSecret);
    assert.deepEqual(restoredDevicePrivateKey, browserDevicePair.secretKey);

    const wrongQrPair = nacl.box.keyPair();
    assert.equal(
        nacl.box.open(encryptedAccountSecret, qrNonce, accountPublicKey, wrongQrPair.secretKey),
        null
    );

    accountSecret.fill(0);
    browserSecret.fill(0);
    browserDevicePair.secretKey.fill(0);
    qrPair.secretKey.fill(0);
    wrongQrPair.secretKey.fill(0);
});

test('QR browser enrollment uses authenticated web-session routes, not mobile-only API routes', async () => {
    const source = await readFile(new URL('../resources/js/chat/device-management.js', import.meta.url), 'utf8');
    assert.match(source, /requestJson\('\/setup-keys\/challenge'/);
    assert.match(source, /requestJson\('\/setup-keys\/verify'/);
    assert.match(source, /requestJson\('\/messenger\/devices'/);
    assert.doesNotMatch(source, /requestJson\('\/messenger\/devices\/(?:seed-challenge|enroll)'/);
});

test('primary login QR provisions a separate browser device and transfers Seed v2 only encrypted', async () => {
    const source = await readFile(new URL('../resources/js/chat/qr-login.js', import.meta.url), 'utf8');
    assert.match(source, /browser_public_key/);
    assert.match(source, /browser_device_id/);
    assert.match(source, /nacl\.box\.open/);
    assert.match(source, /nacl\.secretbox\(deviceKeys\.secretKey/);
    assert.match(source, /storeDevicePrivateKey/);
    assert.match(source, /messengerDeviceId_/);
    assert.match(source, /let result = completedResult/);
    assert.match(source, /completedResult = result/);
    assert.match(source, /\[409, 422, 423\]\.includes\(error\.status\)/);
    assert.match(source, /error\.status === 419/);
    assert.match(source, /защищённое устройство браузера не зарегистрировано/);
    assert.doesNotMatch(source, /localStorage\.setItem\([^\n]*(?:mnemonic|passphrase|accountSecret)/i);
});
