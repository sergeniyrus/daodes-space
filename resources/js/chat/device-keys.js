import nacl from 'tweetnacl';
import { b64ToU8, u8ToB64 } from './utils.js';
import { loadDevicePrivateKey } from './device-key-storage.js';
import { deriveAccountKeyPair } from '../crypto/seed-v2.js';

const requestJson = async (url, config, body = null) => {
    const response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': config.csrfToken,
            ...(body ? { 'Content-Type': 'application/json' } : {}),
        },
        ...(body ? { body: JSON.stringify(body) } : {}),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || data.error || `Ошибка запроса: ${response.status}`);
    return data;
};

let accountPrivateKeyCache = null;
let accountPublicKeyCache = null;
let accountUnlockPromise = null;

const requestRecoveryKey = () => new Promise((resolve, reject) => {
    const dialog = document.createElement('dialog');
    dialog.style.cssText = 'max-width:560px;width:calc(100% - 32px);padding:24px;border:1px solid gold;border-radius:14px;background:#0b0c18;color:#fff;';
    dialog.innerHTML = `
        <form>
            <h2 style="color:gold;margin:0 0 12px;">Подтверждение Seed v2</h2>
            <p style="line-height:1.5;color:#a0ff08;">Для этого действия введите 24 слова BIP-39 и отдельную passphrase. Секреты останутся в памяти браузера и не будут отправлены.</p>
            <label style="display:block;margin:12px 0 6px;">24 слова BIP-39</label>
            <textarea name="mnemonic" required autocomplete="off" autocapitalize="off" spellcheck="false" style="box-sizing:border-box;width:100%;min-height:90px;padding:10px;background:#171717;color:#fff;border:1px solid gold;border-radius:8px;"></textarea>
            <label style="display:block;margin:12px 0 6px;">Секретная passphrase</label>
            <input name="passphrase" type="password" required autocomplete="off" autocapitalize="off" spellcheck="false" style="box-sizing:border-box;width:100%;padding:10px;background:#171717;color:#fff;border:1px solid gold;border-radius:8px;">
            <div data-error role="alert" style="min-height:1.4em;color:#ff7777;margin:10px 0;"></div>
            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" data-cancel style="padding:9px 14px;background:#222;color:#fff;border:1px solid #777;border-radius:8px;">Отмена</button>
                <button type="submit" data-submit style="padding:9px 14px;background:#0b0c18;color:#fff;border:1px solid gold;border-radius:8px;">Подтвердить</button>
            </div>
        </form>`;
    document.body.append(dialog);

    const form = dialog.querySelector('form');
    const error = dialog.querySelector('[data-error]');
    const submit = dialog.querySelector('[data-submit]');
    let settled = false;

    const cancel = () => {
        if (settled) return;
        settled = true;
        form.elements.mnemonic.value = '';
        form.elements.passphrase.value = '';
        dialog.close();
        dialog.remove();
        reject(new Error('Подтверждение отменено.'));
    };

    dialog.querySelector('[data-cancel]').addEventListener('click', cancel);
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        cancel();
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        error.textContent = '';
        submit.disabled = true;
        try {
            const keys = await deriveAccountKeyPair(
                form.elements.mnemonic.value,
                form.elements.passphrase.value
            );
            if (settled) {
                keys.secret_key.fill(0);
                return;
            }
            settled = true;
            form.elements.mnemonic.value = '';
            form.elements.passphrase.value = '';
            dialog.close();
            dialog.remove();
            resolve(keys);
        } catch (exception) {
            error.textContent = exception?.message || 'Не удалось проверить секреты.';
            submit.disabled = false;
        }
    });

    dialog.showModal();
});

const redirectToSeedSetup = () => {
    sessionStorage.setItem('url.intended', location.href);
    location.href = '/setup-keys?new_device=1';
};

export async function ensureCurrentDevice(config, naclInstance = nacl) {
    const userId = Number(config.userId);
    const deviceUuid = localStorage.getItem(`messengerDeviceId_${userId}`);

    if (!deviceUuid) {
        redirectToSeedSetup();
        throw new Error('Это устройство не зарегистрировано. Требуется настройка Seed v2.');
    }

    const devices = await requestJson('/messenger/devices', config);
    const device = (devices.devices || []).find(item =>
        item.device_uuid === deviceUuid && !item.revoked_at
    );

    if (!device) {
        redirectToSeedSetup();
        throw new Error('Это устройство отозвано или не зарегистрировано. Требуется повторная регистрация.');
    }

    const privateKey = await loadDevicePrivateKey(userId, deviceUuid);
    if (!privateKey || privateKey.length !== naclInstance.box.secretKeyLength) {
        redirectToSeedSetup();
        throw new Error('Локальный ключ устройства не найден или повреждён. Требуется повторная регистрация.');
    }

    const derivedPublicKey = u8ToB64(naclInstance.scalarMult.base(privateKey));
    if (derivedPublicKey !== device.public_key) {
        privateKey.fill(0);
        redirectToSeedSetup();
        throw new Error('Локальный ключ устройства не соответствует публичному ключу сервера.');
    }

    return {
        deviceId: deviceUuid,
        devicePrivateKey: privateKey,
        devicePublicKey: b64ToU8(device.public_key),
    };
}

/**
 * Require a fresh proof of account recovery material for sensitive actions.
 * The account root secret is derived for this operation only and is never persisted.
 */
const loadAccountPrivateKey = async (config = null) => {
    if (!accountPrivateKeyCache) {
        if (!accountUnlockPromise) {
            accountUnlockPromise = requestRecoveryKey().then(keys => {
                accountPrivateKeyCache = keys.secret_key;
                accountPublicKeyCache = keys.public_key;
                return accountPrivateKeyCache;
            }).finally(() => {
                accountUnlockPromise = null;
            });
        }
        await accountUnlockPromise;
    }

    if (config) {
        const publicKeyData = await requestJson('/profile/public-key', config);
        const storedPublicKey = typeof publicKeyData === 'string'
            ? publicKeyData
            : (publicKeyData.public_key || publicKeyData.publicKey);
        if (!storedPublicKey || storedPublicKey !== accountPublicKeyCache) {
            accountPrivateKeyCache?.fill(0);
            accountPrivateKeyCache = null;
            accountPublicKeyCache = null;
            throw new Error('Введённые секреты не соответствуют публичному ключу аккаунта.');
        }
    }

    return accountPrivateKeyCache;
};

if (typeof window !== 'undefined') {
    window.addEventListener('pagehide', () => {
        accountPrivateKeyCache?.fill(0);
        accountPrivateKeyCache = null;
        accountPublicKeyCache = null;
    }, { once: true });
}

export async function verifyAccountKeyPossession(config, naclInstance = nacl) {
    const accountPrivateKey = await loadAccountPrivateKey(config);
    const publicKeyData = await requestJson('/profile/public-key', config);
    const accountPublicB64 = typeof publicKeyData === 'string'
        ? publicKeyData
        : (publicKeyData.public_key || publicKeyData.publicKey);

    if (!accountPublicB64) throw new Error('Публичный ключ аккаунта не найден.');
    if (accountPublicKeyCache !== accountPublicB64) {
        accountPrivateKeyCache.fill(0);
        accountPrivateKeyCache = null;
        accountPublicKeyCache = null;
        throw new Error('Введённые секреты не соответствуют публичному ключу аккаунта.');
    }

    const challengeData = await requestJson('/setup-keys/challenge', config, { public_key: accountPublicB64 });
    const challenge = naclInstance.box.open(
        b64ToU8(challengeData.encrypted_challenge),
        b64ToU8(challengeData.nonce),
        b64ToU8(challengeData.server_public_key),
        accountPrivateKey
    );
    if (!challenge) {
        accountPrivateKey.fill(0);
        accountPrivateKeyCache = null;
        accountPublicKeyCache = null;
        throw new Error('Не удалось подтвердить владение ключом аккаунта.');
    }

    await requestJson('/setup-keys/verify', config, {
        public_key: accountPublicB64,
        challenge_response: u8ToB64(challenge),
    });
    return true;
}

if (typeof window !== 'undefined') {
    window.ensureCurrentDevice = config => ensureCurrentDevice(config, nacl);
}

/** Unlock the Seed v2 account key only in memory for legacy account-wrapped chat keys. */
export async function unlockAccountPrivateKey(config, naclInstance = nacl) {
    const key = await loadAccountPrivateKey(config);
    if (!key || key.length !== naclInstance.box.secretKeyLength) {
        throw new Error('Не удалось получить ключ восстановления аккаунта.');
    }
    return key.slice();
}
