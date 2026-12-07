# DAODES Seed v2 cryptographic format

Status: implementation foundation; not yet wired into registration or device enrollment.

## Recovery material

- Generate exactly 256 bits using the browser Web Crypto CSPRNG.
- Encode as a standard 24-word BIP-39 English mnemonic (11-bit word indexes, 8-bit checksum).
- The user separately chooses a recovery passphrase. DAODES requires at least six words; the UI should recommend six words generated uniformly from the BIP-39 list (about 66 bits when selected independently and uniformly).
- The mnemonic and passphrase are entered and processed only in the browser. Neither is sent to the server or persisted in localStorage, sessionStorage, IndexedDB, cookies, logs, or analytics.
- Losing either recovery component means the account encryption keys cannot be reconstructed.

## Deterministic derivation

1. Normalize mnemonic and passphrase with Unicode NFKD.
2. Validate the 24-word mnemonic and BIP-39 checksum.
3. Derive the standard 64-byte BIP-39 seed with PBKDF2-HMAC-SHA512, 2048 iterations, salt `mnemonic` + passphrase.
4. Derive a 32-byte account X25519 secret using HKDF-SHA256:
   - salt: `DAODES Seed v2`
   - info: `account-box-x25519:v1`
5. Derive the public key with TweetNaCl X25519 scalar multiplication.

The fixed HKDF domain labels are versioned. Changing the mnemonic, KDF parameters, key type, salt, or info requires a new seed format version.

## Security notes

- The six-word policy is meaningful only when the words are selected randomly. A memorable sentence or common phrase can have far less entropy. The generator must use Web Crypto randomness.
- BIP-39's 2048 PBKDF2 iterations are part of the standard and are not a password-hardening substitute. The additional passphrase must therefore be high entropy.
- A deterministic public key can act as an offline guess verifier if an attacker knows the mnemonic. No server-side rate limit can prevent offline guesses. The random six-word passphrase is intended to make such guessing infeasible.
- Never store the derived account secret. Keep it in memory only for the operation that needs it, then clear mutable byte buffers where practical.
- This format is not yet a production migration. Existing registration, setup-keys, device enrollment, and Messenger data cleanup must be migrated in later reviewed steps.
