import test from 'node:test';
import assert from 'node:assert/strict';
import nacl from 'tweetnacl';
import { decryptDevicePrivateKeyBackup } from '../resources/js/chat/device-key-recovery.js';

const toBase64 = value => Buffer.from(value).toString('base64');

const createBackup = () => {
    const accountPrivateKey = nacl.randomBytes(nacl.secretbox.keyLength);
    const deviceKeyPair = nacl.box.keyPair();
    const nonce = nacl.randomBytes(nacl.secretbox.nonceLength);
    const encryptedPrivateKey = nacl.secretbox(deviceKeyPair.secretKey, nonce, accountPrivateKey);
    const expectedDevice = {
        device_uuid: 'd8f09bd3-7850-4b2b-97b5-48a5c1f3a710',
        public_key: toBase64(deviceKeyPair.publicKey),
    };
    const backup = {
        device_uuid: expectedDevice.device_uuid,
        public_key: expectedDevice.public_key,
        encrypted_private_key: toBase64(encryptedPrivateKey),
        nonce: toBase64(nonce),
    };
    return { accountPrivateKey, deviceKeyPair, expectedDevice, backup };
};

test('Seed v2 backup restores the original device private key and public identity', () => {
    const { accountPrivateKey, deviceKeyPair, expectedDevice, backup } = createBackup();
    const restored = decryptDevicePrivateKeyBackup(backup, expectedDevice, accountPrivateKey, nacl);
    assert.deepEqual(restored, deviceKeyPair.secretKey);
    assert.equal(toBase64(nacl.scalarMult.base(restored)), expectedDevice.public_key);
});

test('device backup rejects a wrong account recovery key', () => {
    const { expectedDevice, backup } = createBackup();
    const wrongAccountKey = nacl.randomBytes(nacl.secretbox.keyLength);
    assert.throws(
        () => decryptDevicePrivateKeyBackup(backup, expectedDevice, wrongAccountKey, nacl),
        /Не удалось восстановить прежний ключ устройства/
    );
});

test('device backup rejects a different device identity before decrypting', () => {
    const { accountPrivateKey, expectedDevice, backup } = createBackup();
    assert.throws(
        () => decryptDevicePrivateKeyBackup(
            backup,
            { ...expectedDevice, device_uuid: '00000000-0000-4000-8000-000000000000' },
            accountPrivateKey,
            nacl
        ),
        /не соответствует зарегистрированному устройству/
    );
});

test('device backup rejects a public key that does not match the decrypted private key', () => {
    const { accountPrivateKey, expectedDevice, backup } = createBackup();
    assert.throws(
        () => decryptDevicePrivateKeyBackup(
            backup,
            { ...expectedDevice, public_key: toBase64(nacl.box.keyPair().publicKey) },
            accountPrivateKey,
            nacl
        ),
        /не соответствует зарегистрированному устройству/
    );
});
