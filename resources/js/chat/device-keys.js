import nacl from 'tweetnacl';
import { b64ToU8, u8ToB64 } from './utils.js';
import { loadAccountPrivateKey } from './account-key-storage.js';

const requestJson = async (url, config, body = null, deviceId = null) => {
    const response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': config.csrfToken,
            ...(body ? { 'Content-Type': 'application/json' } : {}),
            ...(deviceId ? { 'X-DAODES-DEVICE-ID': deviceId } : {}),
        },
        ...(body ? { body: JSON.stringify(body) } : {}),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || data.error || `Ошибка запроса: ${response.status}`);
    return data;
};

/**
 * Ensure this browser has its own registered X25519/NaCl device keypair.
 * The private key is stored locally only as a secretbox encrypted with the
 * account seed-derived private key already held by the client.
 */
export async function ensureCurrentDevice(config, naclInstance = nacl) {
    const userId = Number(config.userId);
    const uuidKey = `messengerDeviceId_${userId}`;
    const deviceUuid = localStorage.getItem(uuidKey);

    // Enrollment must be an explicit seed-setup action. Never silently create a
    // replacement device here: that would let a revoked browser re-enroll itself.
    if (!deviceUuid) {
        throw new Error('Это устройство не зарегистрировано. Откройте /setup-keys и подтвердите сид-фразу для регистрации.');
    }

    const devices = await requestJson('/messenger/devices', config);
    const device = (devices.devices || []).find(item =>
        item.device_uuid === deviceUuid && !item.revoked_at
    );

    if (!device) {
        throw new Error('Это устройство отозвано или не зарегистрировано. Чтобы продолжить, откройте /setup-keys и выполните явную регистрацию.');
    }

    const encryptedKeyName = `devicePrivateKeyEncrypted_${userId}_`;
    const nonceName = `devicePrivateKeyNonce_${userId}_`;
    const publicName = `devicePublicKey_${userId}_`;
    const encrypted = localStorage.getItem(encryptedKeyName + deviceUuid);
    const nonce = localStorage.getItem(nonceName + deviceUuid);
    const publicKey = localStorage.getItem(publicName + deviceUuid);

    if (!encrypted || !nonce || !publicKey) {
        throw new Error('Локальный ключ этого устройства не найден. Повторно зарегистрируйте браузер через /setup-keys.');
    }

    const accountPrivateKey = await loadAccountPrivateKey(userId);
    if (!accountPrivateKey) {
        throw new Error('Не найден локальный ключ аккаунта. Откройте /setup-keys и подтвердите сид-фразу.');
    }
    if (accountPrivateKey.length !== naclInstance.box.secretKeyLength) {
        throw new Error('Сохранённый приватный ключ аккаунта имеет неверный формат.');
    }

    const privateKey = naclInstance.secretbox.open(
        b64ToU8(encrypted),
        b64ToU8(nonce),
        accountPrivateKey
    );
    if (!privateKey || privateKey.length !== naclInstance.box.secretKeyLength) {
        throw new Error('Не удалось открыть локальный ключ устройства. Повторно зарегистрируйте браузер через /setup-keys.');
    }

    return {
        deviceId: deviceUuid,
        devicePrivateKey: privateKey,
        devicePublicKey: b64ToU8(publicKey),
    };
}

/**
 * Prove possession of this browser's registered device private key.
 * The server encrypts a one-time challenge to the device public key; the
 * plaintext challenge is returned only after this device successfully opens it.
 */
export async function verifyCurrentDevicePossession(config, deviceContext = null, naclInstance = nacl) {
    const currentDevice = deviceContext || await ensureCurrentDevice(config, naclInstance);
    const headersDeviceId = currentDevice.deviceId;

    const challengeData = await requestJson(
        '/messenger/devices/current/challenge',
        config,
        {},
        headersDeviceId
    );
    const challenge = naclInstance.box.open(
        b64ToU8(challengeData.encrypted_challenge),
        b64ToU8(challengeData.nonce),
        b64ToU8(challengeData.server_public_key),
        currentDevice.devicePrivateKey
    );
    if (!challenge) throw new Error('Не удалось подтвердить владение текущим устройством.');

    await requestJson(
        '/messenger/devices/current/verify',
        config,
        { challenge_response: u8ToB64(challenge) },
        headersDeviceId
    );

    return true;
}

/**
 * Require a fresh cryptographic proof of the account key for sensitive actions.
 * No seed phrase or plaintext private key is sent to the server.
 */
export async function verifyAccountKeyPossession(config, naclInstance = nacl) {
    const userId = Number(config.userId);
    const accountPrivateKey = await loadAccountPrivateKey(userId);
    if (!accountPrivateKey) throw new Error('Локальный ключ аккаунта не найден. Сначала подтвердите сид-фразу.');
    if (accountPrivateKey.length !== naclInstance.box.secretKeyLength) {
        throw new Error('Сохранённый приватный ключ аккаунта имеет неверный формат.');
    }

    const publicKeyData = await requestJson('/profile/public-key', config);
    const accountPublicB64 = typeof publicKeyData === 'string'
        ? publicKeyData
        : (publicKeyData.public_key || publicKeyData.publicKey);
    if (!accountPublicB64) throw new Error('Публичный ключ аккаунта не найден.');

    const challengeData = await requestJson('/setup-keys/challenge', config, { public_key: accountPublicB64 });
    const challenge = naclInstance.box.open(
        b64ToU8(challengeData.encrypted_challenge),
        b64ToU8(challengeData.nonce),
        b64ToU8(challengeData.server_public_key),
        accountPrivateKey
    );
    if (!challenge) throw new Error('Не удалось подтвердить владение ключом аккаунта.');

    await requestJson('/setup-keys/verify', config, {
        public_key: accountPublicB64,
        challenge_response: u8ToB64(challenge),
    });

    return true;
}

// Expose the helper for the standalone chat creation Blade entrypoint.
if (typeof window !== 'undefined') {
    window.ensureCurrentDevice = (config) => ensureCurrentDevice(config, nacl);
}
