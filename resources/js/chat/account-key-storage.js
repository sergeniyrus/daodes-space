import { b64ToU8, u8ToB64 } from './utils.js';

const DB_NAME = 'daodes-account-key-storage';
const STORE_NAME = 'wrapped-account-keys';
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

const recordKey = userId => `account-key:${Number(userId)}`;
const aadFor = userId => new TextEncoder().encode(`daodes-account-key:${Number(userId)}`);

const readRecord = async userId => {
    const database = await openDatabase();
    try {
        return await new Promise((resolve, reject) => {
            const transaction = database.transaction(STORE_NAME, 'readonly');
            const request = transaction.objectStore(STORE_NAME).get(recordKey(userId));
            request.onsuccess = () => resolve(request.result || null);
            request.onerror = () => reject(request.error);
        });
    } finally {
        database.close();
    }
};

const decryptRecord = async (userId, record) => {
    const decrypted = await crypto.subtle.decrypt(
        { name: 'AES-GCM', iv: b64ToU8(record.nonce), additionalData: aadFor(userId) },
        record.wrappingKey,
        b64ToU8(record.encrypted)
    );
    const bytes = new Uint8Array(decrypted);
    if (bytes.length !== 32) throw new Error('Сохранённый ключ аккаунта имеет неверный формат.');
    return bytes;
};

const equalBytes = (left, right) => {
    if (!left || !right || left.length !== right.length) return false;
    let difference = 0;
    for (let index = 0; index < left.length; index++) difference |= left[index] ^ right[index];
    return difference === 0;
};

/**
 * Store the seed-derived account private key encrypted with a non-extractable
 * AES-GCM CryptoKey in the same IndexedDB record. A unique add prevents
 * concurrent tabs from replacing each other's wrapping key or ciphertext.
 */
export async function storeAccountPrivateKey(userId, privateKey) {
    const bytes = typeof privateKey === 'string' ? b64ToU8(privateKey) : privateKey;
    if (!(bytes instanceof Uint8Array) || bytes.length !== 32) {
        throw new Error('Приватный ключ аккаунта имеет неверный формат.');
    }

    const existing = await readRecord(userId);
    if (existing) {
        const stored = await decryptRecord(userId, existing);
        if (!equalBytes(stored, bytes)) {
            throw new Error('В локальном хранилище уже находится другой ключ аккаунта.');
        }
        localStorage.setItem(`userPrivateKeyStorageVersion_${userId}`, '2');
        localStorage.removeItem(`userPrivateKey_${userId}`);
        return true;
    }

    const wrappingKey = await crypto.subtle.generateKey(
        { name: 'AES-GCM', length: 256 },
        false,
        ['encrypt', 'decrypt']
    );
    const nonce = crypto.getRandomValues(new Uint8Array(12));
    const encrypted = await crypto.subtle.encrypt(
        { name: 'AES-GCM', iv: nonce, additionalData: aadFor(userId) },
        wrappingKey,
        bytes
    );
    const record = {
        wrappingKey,
        encrypted: u8ToB64(new Uint8Array(encrypted)),
        nonce: u8ToB64(nonce),
        version: 2,
    };

    const database = await openDatabase();
    try {
        await new Promise((resolve, reject) => {
            const transaction = database.transaction(STORE_NAME, 'readwrite');
            const request = transaction.objectStore(STORE_NAME).add(record, recordKey(userId));
            request.onerror = () => reject(request.error);
            transaction.oncomplete = resolve;
            transaction.onerror = () => reject(transaction.error || new Error('Не удалось сохранить ключ аккаунта.'));
            transaction.onabort = () => reject(transaction.error || new Error('Не удалось сохранить ключ аккаунта.'));
        });
    } catch (error) {
        // Another tab may have completed the same migration first.
        if (error?.name !== 'ConstraintError') throw error;
        const winner = await readRecord(userId);
        if (!winner || !equalBytes(await decryptRecord(userId, winner), bytes)) throw error;
    } finally {
        database.close();
    }

    localStorage.setItem(`userPrivateKeyStorageVersion_${userId}`, '2');
    localStorage.removeItem(`userPrivateKey_${userId}`);
    return true;
}

/**
 * Migrate an existing plaintext localStorage value without loading the
 * decrypted account key into the page that performs the global key check.
 */
export async function migrateLegacyAccountPrivateKey(userId) {
    const legacy = localStorage.getItem(`userPrivateKey_${userId}`);
    if (!legacy) return false;

    const bytes = b64ToU8(legacy);
    if (bytes.length !== 32) {
        throw new Error('Сохранённый ключ аккаунта имеет неверный формат. Повторно подтвердите сид-фразу.');
    }

    await storeAccountPrivateKey(userId, bytes);
    return true;
}

/**
 * Load the account key into memory. Legacy plaintext entries are migrated
 * automatically on first successful read.
 */
export async function loadAccountPrivateKey(userId) {
    const record = await readRecord(userId);
    if (record) {
        try {
            const bytes = await decryptRecord(userId, record);
            const legacy = localStorage.getItem(`userPrivateKey_${userId}`);
            if (legacy && !equalBytes(bytes, b64ToU8(legacy))) {
                throw new Error('Локальный ключ аккаунта не совпадает с защищённой копией.');
            }
            localStorage.setItem(`userPrivateKeyStorageVersion_${userId}`, '2');
            localStorage.removeItem(`userPrivateKey_${userId}`);
            return bytes;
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

export async function replaceAccountPrivateKey(userId, privateKey) {
    const database = await openDatabase();
    try {
        await new Promise((resolve, reject) => {
            const transaction = database.transaction(STORE_NAME, 'readwrite');
            transaction.objectStore(STORE_NAME).delete(recordKey(userId));
            transaction.oncomplete = resolve;
            transaction.onerror = () => reject(transaction.error || new Error('Не удалось заменить защищённый ключ аккаунта.'));
            transaction.onabort = () => reject(transaction.error || new Error('Не удалось заменить защищённый ключ аккаунта.'));
        });
    } finally {
        database.close();
    }

    localStorage.removeItem(`userPrivateKey_${Number(userId)}`);
    localStorage.removeItem(`userPrivateKeyStorageVersion_${Number(userId)}`);
    return storeAccountPrivateKey(userId, privateKey);
}

if (typeof window !== 'undefined') {
    window.DAODESAccountKeyStorage = {
        store: storeAccountPrivateKey,
        replace: replaceAccountPrivateKey,
        load: loadAccountPrivateKey,
        migrateLegacy: migrateLegacyAccountPrivateKey,
    };
}
