import test from 'node:test';
import assert from 'node:assert/strict';
import { webcrypto } from 'node:crypto';
import nacl from 'tweetnacl';
import {
    entropyToMnemonic,
    mnemonicToEntropy,
    validateMnemonic,
    deriveBip39Seed,
    generateRecoveryPassphrase,
    validateRecoveryPassphrase,
    deriveAccountKeyPair,
} from '../resources/js/crypto/seed-v2.js';

if (!globalThis.crypto) globalThis.crypto = webcrypto;
if (!globalThis.btoa) globalThis.btoa = value => Buffer.from(value, 'binary').toString('base64');

test('BIP-39 256-bit zero entropy produces the standard 24-word vector', async () => {
    const phrase = await entropyToMnemonic(new Uint8Array(32));
    assert.equal(phrase, Array(23).fill('abandon').concat('art').join(' '));
    assert.equal(await validateMnemonic(phrase), true);
    assert.deepEqual(await mnemonicToEntropy(phrase), new Uint8Array(32));
});

test('BIP-39 rejects wrong checksum and unknown words', async () => {
    const valid = Array(23).fill('abandon').concat('art').join(' ');
    assert.equal(await validateMnemonic(valid), true);
    assert.equal(await validateMnemonic(Array(24).fill('abandon').join(' ')), false);
    assert.equal(await validateMnemonic(Array(23).fill('abandon').concat('notaword').join(' ')), false);
});

test('BIP-39 PBKDF2 seed matches the published TREZOR vector', async () => {
    const phrase = Array(11).fill('abandon').concat('about').join(' ');
    const seed = await deriveBip39Seed(phrase, 'TREZOR');
    assert.equal(
        Buffer.from(seed).toString('hex'),
        'c55257c360c07c72029aebc1b53c05ed0362ada38ead3e3e9efa3708e53495531f09a6987599d18264c1e1c92f2cf141630c7a3c4ab7c81b2f001698e7463b04'
    );
});

test('recovery passphrase requires six distinct words from the BIP-39 list', () => {
    assert.throws(() => validateRecoveryPassphrase('correct horse battery staple'));
    assert.throws(() => validateRecoveryPassphrase('ability ability velvet maple canyon forest'));
    assert.throws(() => validateRecoveryPassphrase('ability orbit velvet maple canyon notaword'));
    assert.equal(validateRecoveryPassphrase('ability orbit velvet maple canyon forest').split(' ').length, 6);
});

test('generated recovery passphrase contains six distinct words selected from the BIP-39 list', () => {
    const words = generateRecoveryPassphrase().split(' ');
    assert.equal(words.length, 6);
    assert.equal(new Set(words).size, 6);
});

test('DAODES account key derivation is deterministic and passphrase-sensitive', async () => {
    const mnemonic = Array(23).fill('abandon').concat('art').join(' ');
    const passphrase = 'ability orbit velvet maple canyon forest';
    const first = await deriveAccountKeyPair(mnemonic, passphrase, nacl);
    const second = await deriveAccountKeyPair(mnemonic, passphrase, nacl);
    const changed = await deriveAccountKeyPair(mnemonic, 'ability orbit velvet maple canyon meadow', nacl);

    assert.equal(first.public_key, second.public_key);
    assert.deepEqual(first.secret_key, second.secret_key);
    assert.notEqual(first.public_key, changed.public_key);
    assert.equal(first.secret_key.length, 32);
});
