import test from 'node:test';
import assert from 'node:assert/strict';
import { entropyToMnemonic, mnemonicToSeedSync, validateMnemonic } from '@scure/bip39';
import { wordlist } from '@scure/bip39/wordlists/english';
import { deriveAccountSecret, validateSeedPassphrase } from '../src/seed';
import nacl from 'tweetnacl';

test('BIP-39 PBKDF2 matches the published TREZOR seed vector', () => {
  const phrase = [...Array(11).fill('abandon'), 'about'].join(' ');
  const seed = mnemonicToSeedSync(phrase, 'TREZOR');
  assert.equal(
    Buffer.from(seed).toString('hex'),
    'c55257c360c07c72029aebc1b53c05ed0362ada38ead3e3e9efa3708e53495531f09a6987599d18264c1e1c92f2cf141630c7a3c4ab7c81b2f001698e7463b04',
  );
});

test('DAODES Seed v2 derives the same account key for the same recovery material', () => {
  const mnemonic = entropyToMnemonic(new Uint8Array(32), wordlist);
  const passphrase = 'ability orbit velvet maple canyon forest';
  assert.equal(validateMnemonic(mnemonic, wordlist), true);

  const first = deriveAccountSecret(mnemonic, passphrase);
  const second = deriveAccountSecret(mnemonic, passphrase);
  const changed = deriveAccountSecret(mnemonic, 'ability orbit velvet maple canyon meadow');

  assert.equal(first.length, 32);
  assert.deepEqual(first, second);
  assert.notDeepEqual(first, changed);
  assert.equal(nacl.scalarMult.base(first).length, 32);
  first.fill(0);
  second.fill(0);
  changed.fill(0);
});

test('DAODES Seed v2 enforces six distinct BIP-39 recovery words', () => {
  assert.throws(() => validateSeedPassphrase('correct horse battery staple'));
  assert.throws(() => validateSeedPassphrase('ability ability velvet maple canyon forest'));
  assert.equal(validateSeedPassphrase('ability orbit velvet maple canyon forest').split(' ').length, 6);
});


test('QR Seed v2 transfer is decryptable only by the browser ephemeral key', () => {
  const accountSecret = Uint8Array.from({ length: 32 }, (_, index) => index + 1);
  const browserSecret = Uint8Array.from({ length: 32 }, (_, index) => 255 - index);
  const browserPublicKey = nacl.scalarMult.base(browserSecret);
  const accountPublicKey = nacl.scalarMult.base(accountSecret);
  const nonce = new Uint8Array(nacl.box.nonceLength).fill(19);

  const encrypted = nacl.box(accountSecret, nonce, browserPublicKey, accountSecret);
  const decrypted = nacl.box.open(encrypted, nonce, accountPublicKey, browserSecret);
  const wrongBrowserSecret = new Uint8Array(32).fill(42);
  const rejected = nacl.box.open(encrypted, nonce, accountPublicKey, wrongBrowserSecret);

  assert.ok(encrypted);
  assert.deepEqual(decrypted, accountSecret);
  assert.equal(rejected, null);
  accountSecret.fill(0);
  browserSecret.fill(0);
  wrongBrowserSecret.fill(0);
});
