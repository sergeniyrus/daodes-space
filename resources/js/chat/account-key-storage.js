import { b64ToU8, u8ToB64 } from './utils.js';

const DB_NAME = 'daodes-account-key-storage';
const STORE_NAME = 'wrapping-keys';
const STORE_VERSION = 1;

const openDatabase = () => new Promise((resolve, reject) => {
    const request = indexedDB.open(DB_NAME, STORE_VERSION);
    request.onupgradeneeded = () => {
        const database = request.result;
        if (!database.objectStoreNames.contains(STORE_NAME)) {
            database.createObjectStore(STORE_NAME);
        }
    };
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error || new Error('Не удалось открыть хранилище ключей.'));
});

const getWrappingKey = async (userId, create = false) => {
    const database = await openDatabase();
    const keyId = `account-key-wrap:${Number(userId)}`;
    const existing = await new Promise((resolve, reject) => {
        const transaction = database.transaction(STORE_NAME, 'readonly');
        const request = transaction.objectStore(STORE_NAME).get(keyId);
        request.onsuccess = () => resolve(request.result || null);
        request.onerror = () => reject(request.error);
    });

    if (existing || !create) {
        database.close();
        return existing;
    }

    const wrappingKey = await crypto.subtle.generateKey(
        { name: 'AES-GCM', length: 256 },
        false,
        ['encrypt', 'decrypt']
    );

    await new Promise((resolve, reject) => {
        const transaction = database.transaction(STORE_NAME, 'readwrite');
        transaction.objectStore(STORE_NAME).put(wrappingKey, keyId);
        transaction.oncomplete = resolve;
        transaction.onerror = () => reject(transaction.error);
        transaction.onabort = () => reject(transaction.error || new Error('Не удалось сохранить ключ хранилища.'));
    });
    database.close();
    return wrappingKey;
};

/**
 * Store the seed-derived account private key encrypted with a non-extractable
 * AES-GCM CryptoKey kept in IndexedDB. The raw NaCl key is never left in
 * localStorage after a successful wrap.
 */
export async function storeAccountPrivateKey(userId, privateKey) {
    const bytes = typeof privateKey === 'string' ? b64ToU8(privateKey) : privateKey;
    if (!(bytes instanceof Uint8Array) || bytes.length !== 32) {
        throw new Error('Приватный ключ аккаунта имеет неверный формат.');
    }

    const wrappingKey = await getWrappingKey(userId, true);
    const nonce = crypto.getRandomValues(new Uint8Array(12));
    const additionalData = new TextEncoder().encode(`daodes-account-key:${Number(userId)}`);
    const encrypted = await crypto.subtle.encrypt(
        { name: 'AES-GCM', iv: nonce, additionalData },
        wrappingKey,
        bytes
    );

    localStorage.setItem(`userPrivateKeyEncrypted_${userId}`, u8ToB64(new Uint8Array(encrypted)));
    localStorage.setItem(`userPrivateKeyNonce_${userId}`, u8ToB64(nonce));
    localStorage.setItem(`userPrivateKeyStorageVersion_${userId}`, '2');
    localStorage.removeItem(`userPrivateKey_${userId}`);

    return true;
}

/**
 * Load the account key into memory. Legacy plaintext entries are migrated
 * automatically on first successful read.
 */
export async function loadAccountPrivateKey(userId) {
    const version = localStorage.getItem(`userPrivateKeyStorageVersion_${userId}`);
    if (version === '2') {
        const encrypted = localStorage.getItem(`userPrivateKeyEncrypted_${userId}`);
        const nonce = localStorage.getItem(`userPrivateKeyNonce_${userId}`);
        if (!encrypted || !nonce) return null;

        const wrappingKey = await getWrappingKey(userId, false);
        if (!wrappingKey) return null;

        try {
            const additionalData = new TextEncoder().encode(`daodes-account-key:${Number(userId)}`);
            const privateKey = await crypto.subtle.decrypt(
                { name: 'AES-GCM', iv: b64ToU8(nonce), additionalData },
                wrappingKey,
                b64ToU8(encrypted)
            );
            const bytes = new Uint8Array(privateKey);
            return bytes.length === 32 ? bytes : null;
        } catch {
            throw new Error('Не удалось открыть ключ аккаунта из локального хранилища. Повторно подтвердите сид-фразу.');
        }
    }

    const legacy = localStorage.getItem(`userPrivateKey_${userId}`);
    if (!legacy) return null;

    const bytes = b64ToU8(legacy);
    if (bytes.length !== 32) {
        throw new Error('Сохранённый ключ аккаунта имеет неверный формат. Повторно подтвердите сид-фразу.');
    }

    await storeAccountPrivateKey(userId, bytes);
    return bytes;
}

if (typeof window !== 'undefined') {
    window.DAODESAccountKeyStorage = {
        store: storeAccountPrivateKey,
        load: loadAccountPrivateKey,
    };
}
