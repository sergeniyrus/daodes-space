import nacl from 'tweetnacl';
import { BIP39_ENGLISH_WORDS } from './bip39-english.js';

const WORD_INDEX = new Map(BIP39_ENGLISH_WORDS.map((word, index) => [word, index]));
const textEncoder = new TextEncoder();
const utf8 = (value) => textEncoder.encode(value);
const concatBytes = (...arrays) => {
    const result = new Uint8Array(arrays.reduce((sum, item) => sum + item.length, 0));
    let offset = 0;
    for (const item of arrays) {
        result.set(item, offset);
        offset += item.length;
    }
    return result;
};
const bytesToBits = (bytes) => Array.from(bytes, byte => byte.toString(2).padStart(8, '0')).join('');
const bitsToBytes = (bits) => {
    const bytes = new Uint8Array(bits.length / 8);
    for (let i = 0; i < bytes.length; i++) bytes[i] = Number.parseInt(bits.slice(i * 8, i * 8 + 8), 2);
    return bytes;
};
const normalizeMnemonic = (phrase) => String(phrase).normalize('NFKD').trim().toLowerCase().split(/\s+/u).join(' ');

export function generateMnemonic() {
    const entropy = crypto.getRandomValues(new Uint8Array(32));
    return entropyToMnemonic(entropy);
}

export async function entropyToMnemonic(entropy) {
    if (!(entropy instanceof Uint8Array) || entropy.length !== 32) {
        throw new TypeError('BIP-39 v2 requires exactly 256 bits of entropy.');
    }
    const checksum = new Uint8Array(await crypto.subtle.digest('SHA-256', entropy));
    const bits = bytesToBits(entropy) + bytesToBits(checksum).slice(0, 8);
    const words = [];
    for (let offset = 0; offset < bits.length; offset += 11) {
        words.push(BIP39_ENGLISH_WORDS[Number.parseInt(bits.slice(offset, offset + 11), 2)]);
    }
    return words.join(' ');
}

export async function mnemonicToEntropy(phrase) {
    const normalized = normalizeMnemonic(phrase);
    const words = normalized.split(' ');
    if (![12, 15, 18, 21, 24].includes(words.length)) {
        throw new Error('Некорректное количество слов BIP-39.');
    }
    let bits = '';
    for (const word of words) {
        const index = WORD_INDEX.get(word);
        if (index === undefined) throw new Error(`Неизвестное слово BIP-39: ${word}`);
        bits += index.toString(2).padStart(11, '0');
    }
    const entropyLength = Math.floor(bits.length * 32 / 33);
    const checksumLength = bits.length - entropyLength;
    const entropyBits = bits.slice(0, entropyLength);
    const checksumBits = bits.slice(entropyLength, entropyLength + checksumLength);
    const entropy = bitsToBytes(entropyBits);
    const expectedChecksum = bytesToBits(new Uint8Array(await crypto.subtle.digest('SHA-256', entropy))).slice(0, checksumLength);
    if (checksumBits !== expectedChecksum) throw new Error('Контрольная сумма BIP-39 не совпадает.');
    return entropy;
}

export async function validateMnemonic(phrase) {
    try {
        if (normalizeMnemonic(phrase).split(' ').length !== 24) return false;
        await mnemonicToEntropy(phrase);
        return true;
    } catch {
        return false;
    }
}

export function validateRecoveryPassphrase(passphrase) {
    const normalized = String(passphrase).normalize('NFKD').trim().split(/\s+/u).join(' ');
    const words = normalized.split(/\s+/u).filter(Boolean);
    if (
        words.length < 6
        || words.some(word => !WORD_INDEX.has(word))
        || new Set(words).size !== words.length
    ) {
        throw new Error('Passphrase должна состоять минимум из шести разных слов списка BIP-39. Для высокой энтропии используйте генератор случайных слов.');
    }
    return normalized;
}

export function generateRecoveryPassphrase(wordCount = 6) {
    if (!Number.isInteger(wordCount) || wordCount < 6 || wordCount > 12) {
        throw new RangeError('Количество слов passphrase должно быть от 6 до 12.');
    }
    const selected = new Set();
    while (selected.size < wordCount) {
        const random = crypto.getRandomValues(new Uint32Array(wordCount - selected.size));
        // 2^32 is exactly divisible by 2048, so modulo selection has no bias.
        for (const value of random) {
            selected.add(BIP39_ENGLISH_WORDS[value % BIP39_ENGLISH_WORDS.length]);
            if (selected.size === wordCount) break;
        }
    }
    return [...selected].join(' ');
}

/**
 * BIP-39 seed derivation: PBKDF2-HMAC-SHA512, 2048 iterations, 64-byte output.
 * The mnemonic and passphrase are normalized with Unicode NFKD as required by BIP-39.
 */
export async function deriveBip39Seed(phrase, passphrase) {
    const normalizedMnemonic = normalizeMnemonic(phrase);
    await mnemonicToEntropy(normalizedMnemonic);
    // BIP-39 itself permits any passphrase; the DAODES UI separately enforces
    // a high-entropy policy before calling this standards-compatible primitive.
    const normalizedPassphrase = String(passphrase).normalize('NFKD');
    const key = await crypto.subtle.importKey('raw', utf8(normalizedMnemonic), 'PBKDF2', false, ['deriveBits']);
    const bits = await crypto.subtle.deriveBits({
        name: 'PBKDF2',
        hash: 'SHA-512',
        salt: utf8('mnemonic' + normalizedPassphrase),
        iterations: 2048,
    }, key, 512);
    return new Uint8Array(bits);
}

/**
 * Derive a domain-separated X25519 account secret from the BIP-39 seed.
 * The returned secret is memory-only and must never be persisted or transmitted.
 */
export async function deriveAccountKeyPair(phrase, passphrase, naclInstance = nacl) {
    if (!(await validateMnemonic(phrase))) {
        throw new Error('Для DAODES Seed v2 требуется корректная 24-словная фраза BIP-39.');
    }
    const normalizedPassphrase = validateRecoveryPassphrase(passphrase);
    const seed = await deriveBip39Seed(phrase, normalizedPassphrase);
    try {
        const key = await crypto.subtle.importKey('raw', seed, 'HKDF', false, ['deriveBits']);
        const secret = new Uint8Array(await crypto.subtle.deriveBits({
            name: 'HKDF',
            hash: 'SHA-256',
            salt: utf8('DAODES Seed v2'),
            info: utf8('account-box-x25519:v1'),
        }, key, 256));
        return {
            public_key: encodeBase64(naclInstance.scalarMult.base(secret)),
            secret_key: secret,
        };
    } finally {
        seed.fill(0);
    }
}

export function encodeBase64(bytes) {
    let binary = '';
    for (let offset = 0; offset < bytes.length; offset += 0x8000) {
        binary += String.fromCharCode(...bytes.subarray(offset, offset + 0x8000));
    }
    return btoa(binary);
}
