import nacl from 'tweetnacl';
import { deriveAccountKeyPair } from './crypto/seed-v2.js';
import { b64ToU8, u8ToB64 } from './chat/utils.js';

const config = window.DAODESSeedSetupConfig;
const button = document.getElementById('confirmSeedV2Button');
const errorElement = document.getElementById('seedSetupError');

const showError = message => {
    errorElement.textContent = message;
    button.disabled = false;
    button.textContent = 'Подтвердить';
};

const requestJson = async (url, method = 'GET', body = null) => {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            ...(body ? { 'Content-Type': 'application/json' } : {}),
        },
        ...(body ? { body: JSON.stringify(body) } : {}),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || `Ошибка запроса: ${response.status}`);
    return data;
};

const createDeviceUuid = () => {
    const bytes = nacl.randomBytes(16);
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
};

button?.addEventListener('click', async () => {
    errorElement.textContent = '';
    button.disabled = true;
    button.textContent = 'Проверка ключей…';

    let accountKeys = null;
    try {
        const mnemonic = document.getElementById('seedPhraseInput').value.trim();
        const passphrase = document.getElementById('seedPassphraseInput').value;
        const currentPassword = document.getElementById('seedCurrentPassword')?.value || '';

        accountKeys = await deriveAccountKeyPair(mnemonic, passphrase);

        const challengeData = await requestJson('/setup-keys/challenge', 'POST', {
            public_key: accountKeys.public_key,
        });
        const challenge = nacl.box.open(
            b64ToU8(challengeData.encrypted_challenge),
            b64ToU8(challengeData.nonce),
            b64ToU8(challengeData.server_public_key),
            accountKeys.secret_key
        );
        if (!challenge) throw new Error('Сид-фраза или passphrase не подходят этому аккаунту.');

        const verifyBody = {
            public_key: accountKeys.public_key,
            challenge_response: u8ToB64(challenge),
        };
        if (config.needsSeedMigration) verifyBody.current_password = currentPassword;

        const verification = await requestJson('/setup-keys/verify', 'POST', verifyBody);
        if (verification.status !== 'success') throw new Error('Не удалось подтвердить ключ аккаунта.');

        const deviceIdKey = `messengerDeviceId_${config.userId}`;
        const devicesData = await requestJson('/messenger/devices');
        const previousDeviceId = localStorage.getItem(deviceIdKey);
        const previousDevice = (devicesData.devices || []).find(device =>
            device.device_uuid === previousDeviceId && !device.revoked_at
        );

        const previousEncrypted = previousDeviceId
            ? localStorage.getItem(`devicePrivateKeyEncrypted_${config.userId}_${previousDeviceId}`)
            : null;
        const previousNonce = previousDeviceId
            ? localStorage.getItem(`devicePrivateKeyNonce_${config.userId}_${previousDeviceId}`)
            : null;
        const previousPublic = previousDeviceId
            ? localStorage.getItem(`devicePublicKey_${config.userId}_${previousDeviceId}`)
            : null;

        let previousDeviceKeyIsValid = false;
        if (previousDevice && previousEncrypted && previousNonce && previousPublic) {
            const recovered = nacl.secretbox.open(
                b64ToU8(previousEncrypted),
                b64ToU8(previousNonce),
                accountKeys.secret_key
            );
            previousDeviceKeyIsValid = Boolean(
                recovered
                && recovered.length === nacl.box.secretKeyLength
                && u8ToB64(nacl.scalarMult.base(recovered)) === previousPublic
            );
        }

        if (previousDeviceKeyIsValid) {
            if (config.needsSeedMigration) {
                await window.DAODESAccountKeyStorage.replace(config.userId, accountKeys.secret_key);
            } else {
                await window.DAODESAccountKeyStorage.store(config.userId, accountKeys.secret_key);
            }
            accountKeys.secret_key.fill(0);
            window.location.href = config.intendedUrl || '/chats';
            return;
        }

        const deviceId = createDeviceUuid();
        const deviceKeyPair = nacl.box.keyPair();
        const deviceNonce = nacl.randomBytes(nacl.secretbox.nonceLength);
        const encryptedDevicePrivateKey = nacl.secretbox(
            deviceKeyPair.secretKey,
            deviceNonce,
            accountKeys.secret_key
        );
        if (!encryptedDevicePrivateKey) throw new Error('Не удалось зашифровать ключ устройства.');

        const deviceResponse = await requestJson('/messenger/devices', 'POST', {
            device_id: deviceId,
            device_name: `DAODES Web · ${navigator.platform || 'Device'}`.slice(0, 120),
            public_key: u8ToB64(deviceKeyPair.publicKey),
            encrypted_private_key: u8ToB64(encryptedDevicePrivateKey),
            nonce: u8ToB64(deviceNonce),
        });
        if (deviceResponse.status !== 'success') throw new Error('Не удалось зарегистрировать устройство.');

        localStorage.setItem(deviceIdKey, deviceId);
        localStorage.setItem(`devicePrivateKeyEncrypted_${config.userId}_${deviceId}`, u8ToB64(encryptedDevicePrivateKey));
        localStorage.setItem(`devicePrivateKeyNonce_${config.userId}_${deviceId}`, u8ToB64(deviceNonce));
        localStorage.setItem(`devicePublicKey_${config.userId}_${deviceId}`, u8ToB64(deviceKeyPair.publicKey));

        if (config.needsSeedMigration) {
            await window.DAODESAccountKeyStorage.replace(config.userId, accountKeys.secret_key);
        } else {
            await window.DAODESAccountKeyStorage.store(config.userId, accountKeys.secret_key);
        }

        accountKeys.secret_key.fill(0);
        deviceKeyPair.secretKey.fill(0);
        window.location.href = config.intendedUrl || '/chats';
    } catch (error) {
        if (accountKeys?.secret_key) accountKeys.secret_key.fill(0);
        console.error('Seed v2 setup failed:', error);
        showError(error?.message || 'Не удалось подтвердить ключи. Проверьте введённые данные.');
    }
});
