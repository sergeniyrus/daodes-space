import { mnemonicToSeedSync, validateMnemonic } from '@scure/bip39';
import { wordlist } from '@scure/bip39/wordlists/english';
import { hkdf } from '@noble/hashes/hkdf';
import { sha256 } from '@noble/hashes/sha256';
import { generateMnemonic as bip39GenerateMnemonic } from '@scure/bip39';
import { getRandomBytes } from 'expo-crypto';

const encoder = new TextEncoder();
const wordSet = new Set(wordlist);

export function validateSeedPassphrase(value: string): string {
  const normalized = value.normalize('NFKD').trim().split(/\s+/u).join(' ');
  const words = normalized.split(' ').filter(Boolean);
  if (words.length < 6 || words.some(word => !wordSet.has(word)) || new Set(words).size !== words.length) {
    throw new Error('Passphrase должна состоять минимум из шести разных слов BIP-39.');
  }
  return normalized;
}

/** Must remain byte-for-byte compatible with resources/js/crypto/seed-v2.js. */
export function deriveAccountSecret(mnemonic: string, passphrase: string): Uint8Array {
  const normalizedMnemonic = mnemonic.normalize('NFKD').trim().toLowerCase().split(/\s+/u).join(' ');
  if (!validateMnemonic(normalizedMnemonic, wordlist) || normalizedMnemonic.split(' ').length !== 24) {
    throw new Error('Введите корректную 24-словную фразу DAODES Seed v2.');
  }
  const normalizedPassphrase = validateSeedPassphrase(passphrase);
  const seed = mnemonicToSeedSync(normalizedMnemonic, normalizedPassphrase);
  try {
    return hkdf(
      sha256,
      seed,
      encoder.encode('DAODES Seed v2'),
      encoder.encode('account-box-x25519:v1'),
      32,
    );
  } finally {
    seed.fill(0);
  }
}

export function generateNewSeed(): { mnemonic: string; passphrase: string } {
  const mnemonic = bip39GenerateMnemonic(wordlist, 256, size => getRandomBytes(size));
  const selected = new Set<string>();
  while (selected.size < 6) {
    const bytes = getRandomBytes(4);
    const value = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength).getUint32(0, false);
    selected.add(wordlist[value % wordlist.length]);
  }
  return { mnemonic, passphrase: [...selected].join(' ') };
}
