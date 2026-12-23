import { entropyToMnemonic } from '@scure/bip39';
import { wordlist } from '@scure/bip39/wordlists/english';
import { getRandomBytes } from 'expo-crypto';

export function generateNewSeed(): { mnemonic: string; passphrase: string } {
  const mnemonic = entropyToMnemonic(getRandomBytes(32), wordlist);
  const selected = new Set<string>();
  while (selected.size < 6) {
    const bytes = getRandomBytes(4);
    const value = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength).getUint32(0, false);
    selected.add(wordlist[value % wordlist.length]);
  }
  return { mnemonic, passphrase: [...selected].join(' ') };
}
