import { b64ToU8, u8ToB64 } from './utils.js';

const DB_NAME = 'daodes-device-key-storage';
const STORE_NAME = 'encrypted-device-keys';
const STORE_VERSION = 1;
const encoder = new TextEncoder();

const recordKey = (userId, deviceId) => `device-key:${Number(userId)}:${deviceId}`;
const aadFor = (userId, deviceId, publicKey) =>
    encoder.encode(`daodes-device-key:v1:${Number(userId)}:${deviceId}:${publicKey}`);

const openDatabase = () => new Promise((resolve, reject) => {
    const request = indexedDB.open(DB_NAME, STORE_VERSION);
    request.onupgradeneeded = () => {
        if (!request.result.objectStoreNames.contains(STORE_NAME)) {
            request.result.createObjectStore(STORE_NAME);
        }
    };
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error || new Error('Не удалось открыть хранилище ключей устройства.'));
});

const readRecord = async (userId, deviceId) => {
    const database = await openDatabase();
    try {
        return await new Promise((resolve, reject) => {
            const transaction = database.transaction(STORE_NAME, 'readonly');
            const request = transaction.objectStore(STORE_NAME).get(recordKey(userId, deviceId));
            request.onsuccess = () => resolve(request.result || null);
            request.onerror = () => reject(request.error);
        });
    } finally {
        database.close();
    }
};

/**
 * Encrypt a device private key using a non-extractable, device-local AES-GCM
 * CryptoKey. The root recovery key is not used as a persistent storage key.
 */
export async function encryptDevicePrivateKey(userId, deviceId, privateKey, publicKey) {
    if (!(privateKey instanceof Uint8Array) || privateKey.length !== 32) {
        throw new Error('Приватный ключ устройства должен содержать 32 байта.');
    }
    if (typeof publicKey !== 'string' || !publicKey) {
        throw new Error('Не указан публичный ключ устройства.');
    }

    const wrappingKey = await crypto.subtle.generateKey(
        { name: 'AES-GCM', length: 256 },
        false,
        ['encrypt', 'decrypt']
    );
    const nonce = crypto.getRandomValues(new Uint8Array(12));
    const encrypted = await crypto.subtle.encrypt(
        { name: 'AES-GCM', iv: nonce, additionalData: aadFor(userId, deviceId, publicKey) },
        wrappingKey,
        privateKey
    );

    return {
        version: 1,
        wrappingKey,
        encrypted: u8ToB64(new Uint8Array(encrypted)),
        nonce: u8ToB64(nonce),
        publicKey,
    };
}

export async function decryptDevicePrivateKey(userId, deviceId, record) {
    if (!record || record.version !== 1 || !record.wrappingKey || !record.encrypted || !record.nonce || !record.publicKey) {
        throw new Error('Локальная запись ключа устройства имеет неверный формат.');
    }

    const decrypted = await crypto.subtle.decrypt(
        {
            name: 'AES-GCM',
            iv: b64ToU8(record.nonce),
            additionalData: aadFor(userId, deviceId, record.publicKey),
        },
        record.wrappingKey,
        b64ToU8(record.encrypted)
    );
    const privateKey = new Uint8Array(decrypted);
    if (privateKey.length !== 32) throw new Error('Приватный ключ устройства имеет неверный формат.');
    return privateKey;
}

export async function storeDevicePrivateKey(userId, deviceId, privateKey, publicKey) {
    const record = await encryptDevicePrivateKey(userId, deviceId, privateKey, publicKey);
    const database = await openDatabase();
    try {
        await new Promise((resolve, reject) => {
            const transaction = database.transaction(STORE_NAME, 'readwrite');
            transaction.objectStore(STORE_NAME).put(record, recordKey(userId, deviceId));
            transaction.oncomplete = resolve;
            transaction.onerror = () => reject(transaction.error || new Error('Не удалось сохранить ключ устройства.'));
            transaction.onabort = () => reject(transaction.error || new Error('Не удалось сохранить ключ устройства.'));
        });
    } finally {
        database.close();
    }
    return true;
}

export async function loadDevicePrivateKey(userId, deviceId) {
    const record = await readRecord(userId, deviceId);
    if (!record) return null;
    return decryptDevicePrivateKey(userId, deviceId, record);
}

export async function deleteDevicePrivateKey(userId, deviceId) {
    const database = await openDatabase();
    try {
        await new Promise((resolve, reject) => {
            const transaction = database.transaction(STORE_NAME, 'readwrite');
            transaction.objectStore(STORE_NAME).delete(recordKey(userId, deviceId));
            transaction.oncomplete = resolve;
            transaction.onerror = () => reject(transaction.error || new Error('Не удалось удалить локальный ключ устройства.'));
            transaction.onabort = () => reject(transaction.error || new Error('Не удалось удалить локальный ключ устройства.'));
        });
    } finally {
        database.close();
    }
}

export async function clearLegacyAccountKeyStorage(userId) {
    const id = Number(userId);
    try {
        const request = indexedDB.open('daodes-account-key-storage', 1);
        await new Promise(resolve => {
            request.onsuccess = () => {
                const database = request.result;
                if (!database.objectStoreNames.contains('wrapped-account-keys')) {
                    database.close();
                    resolve();
                    return;
                }
                const transaction = database.transaction('wrapped-account-keys', 'readwrite');
                transaction.objectStore('wrapped-account-keys').delete(`account-key:${id}`);
                transaction.oncomplete = () => { database.close(); resolve(); };
                transaction.onerror = () => { database.close(); resolve(); };
                transaction.onabort = () => { database.close(); resolve(); };
            };
            request.onerror = () => resolve();
        });
    } catch {
        // Legacy cleanup is best-effort; it must not block a successfully enrolled device.
    }

    localStorage.removeItem(`userPrivateKey_${id}`);
    localStorage.removeItem(`userPrivateKeyStorageVersion_${id}`);

    for (const key of Object.keys(localStorage)) {
        if (
            key.startsWith(`devicePrivateKeyEncrypted_${id}_`)
            || key.startsWith(`devicePrivateKeyNonce_${id}_`)
            || key.startsWith(`devicePublicKey_${id}_`)
        ) {
            localStorage.removeItem(key);
        }
    }
}
