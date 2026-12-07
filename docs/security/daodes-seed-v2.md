# DAODES Seed v2 cryptographic format

Status: implemented in the Seed v2 registration and device-enrollment branch. Production rollout and the one-time Messenger data reset remain separate deployment steps.

## Recovery material

- Generate exactly 256 bits using the browser Web Crypto CSPRNG.
- Encode as a standard 24-word BIP-39 English mnemonic (11-bit word indexes, 8-bit checksum).
- The user separately chooses a recovery passphrase of at least six distinct words from the BIP-39 English word list.
- The UI can generate six distinct words uniformly using Web Crypto randomness (about 66 bits when selected independently and uniformly). This generator is the recommended way to create the passphrase.
- A user-created memorable phrase may have much less entropy even if it contains six different dictionary words.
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

## Account and device lifecycle

- Registration generates the 24-word mnemonic in the browser and requires confirmation that both recovery components were backed up.
- The browser derives the account key pair locally and proves possession through a one-time encrypted challenge. The server stores only the public key and the existing password-reset keyword encrypted with the application's existing encryption service.
- Existing accounts are upgraded by generating a new Seed v2 phrase in the browser. The transition requires the current account password and an explicit backup confirmation before the new public key is committed.
- Each browser/device generates an independent random device key pair. The device private key is stored locally in IndexedDB encrypted with a non-extractable AES-GCM CryptoKey; the account root private key is not persisted.
- Story encryption keys are wrapped separately for every active recipient device using the sender device key. Viewing or publishing a story does not require the account root private key.
- The one-time Messenger reset command defaults to dry-run. It enumerates Messenger-owned tables and related rows, discovers IPFS CIDs, and retains CIDs referenced outside Messenger. Applying the reset requires a recent readable gzip database backup and an explicit confirmation token.
- Legacy `seed` table rows are not deleted by the normal Messenger reset. An optional purge is blocked until every account has Seed v2 and a public key.

## Security notes

- The six-word policy is meaningful only when the words are selected randomly. A memorable sentence or common phrase can have far less entropy. The generator must use Web Crypto randomness.
- BIP-39's 2048 PBKDF2 iterations are part of the standard and are not a password-hardening substitute. The additional passphrase must therefore be high entropy.
- A deterministic public key can act as an offline guess verifier if an attacker knows the mnemonic. No server-side rate limit can prevent offline guesses. The random six-word passphrase is intended to make such guessing infeasible.
- Never store the derived account secret. Keep it in memory only for the operation that needs it, then clear mutable byte buffers where practical.
- The Seed v2 format is versioned. Old 23-word-plus-keyword recovery material is not BIP-39 and is not accepted as Seed v2.
