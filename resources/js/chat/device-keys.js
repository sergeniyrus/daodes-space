import nacl from 'tweetnacl';
import { b64ToU8, u8ToB64 } from './utils.js';

const makeDeviceUuid = () => {
    const bytes = nacl.randomBytes(16);
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, value => value.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
};

const requestJson = async (url, config, body = null) => {
    const response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': config.csrfToken,
            ...(body ? { 'Content-Type': 'application/json' } : {}),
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
    const accountPrivateB64 = localStorage.getItem(`userPrivateKey_${userId}`);
    if (!accountPrivateB64) throw new Error('Сначала подтвердите сид-фразу аккаунта.');

    const accountPrivateKey = b64ToU8(accountPrivateB64);
    if (accountPrivateKey.length !== naclInstance.box.secretKeyLength) {
        throw new Error('Сохранённый приватный ключ аккаунта имеет неверный формат.');
    }

    const uuidKey = `messengerDeviceId_${userId}`;
    const encryptedKeyName = `devicePrivateKeyEncrypted_${userId}_`;
    const nonceName = `devicePrivateKeyNonce_${userId}_`;
    const publicName = `devicePublicKey_${userId}_`;
    let deviceUuid = localStorage.getItem(uuidKey);

    if (deviceUuid) {
        const devices = await requestJson('/messenger/devices', config);
        const device = (devices.devices || []).find(item => item.device_uuid === deviceUuid && !item.revoked_at);
        const encrypted = localStorage.getItem(encryptedKeyName + deviceUuid);
        const nonce = localStorage.getItem(nonceName + deviceUuid);
        const publicKey = localStorage.getItem(publicName + deviceUuid);

        if (device && encrypted && nonce && publicKey) {
            const privateKey = naclInstance.secretbox.open(
                b64ToU8(encrypted),
                b64ToU8(nonce),
                accountPrivateKey
            );
            if (!privateKey || privateKey.length !== naclInstance.box.secretKeyLength) {
                throw new Error('Не удалось открыть локальный ключ устройства. Повторно подтвердите сид-фразу.');
            }
            return { deviceId: deviceUuid, devicePrivateKey: privateKey, devicePublicKey: b64ToU8(publicKey) };
        }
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

    const pair = naclInstance.box.keyPair();
    const deviceNonce = naclInstance.randomBytes(naclInstance.secretbox.nonceLength);
    const encryptedPrivateKey = naclInstance.secretbox(pair.secretKey, deviceNonce, accountPrivateKey);
    deviceUuid = makeDeviceUuid();

    await requestJson('/messenger/devices', config, {
        device_id: deviceUuid,
        device_name: `DAODES Web · ${navigator.platform || 'Device'}`.slice(0, 120),
        public_key: u8ToB64(pair.publicKey),
        encrypted_private_key: u8ToB64(encryptedPrivateKey),
        nonce: u8ToB64(deviceNonce),
    });

    localStorage.setItem(uuidKey, deviceUuid);
    localStorage.setItem(encryptedKeyName + deviceUuid, u8ToB64(encryptedPrivateKey));
    localStorage.setItem(nonceName + deviceUuid, u8ToB64(deviceNonce));
    localStorage.setItem(publicName + deviceUuid, u8ToB64(pair.publicKey));

    return { deviceId: deviceUuid, devicePrivateKey: pair.secretKey, devicePublicKey: pair.publicKey };
}

/**
 * Require a fresh cryptographic proof of the account key for sensitive actions.
 * No seed phrase or plaintext private key is sent to the server.
 */
export async function verifyAccountKeyPossession(config, naclInstance = nacl) {
    const userId = Number(config.userId);
    const accountPrivateB64 = localStorage.getItem(`userPrivateKey_${userId}`);
    if (!accountPrivateB64) throw new Error('Локальный ключ аккаунта не найден. Сначала подтвердите сид-фразу.');

    const accountPrivateKey = b64ToU8(accountPrivateB64);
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
