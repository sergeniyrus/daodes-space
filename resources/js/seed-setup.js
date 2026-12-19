import nacl from 'tweetnacl';
import { deriveAccountKeyPair, generateMnemonic, generateRecoveryPassphrase, validateRecoveryPassphrase } from './crypto/seed-v2.js';
import { b64ToU8, u8ToB64 } from './chat/utils.js';
import { decryptDevicePrivateKeyBackup } from './chat/device-key-recovery.js';
import {
    loadDevicePrivateKey,
    deleteDevicePrivateKey,
    storeDevicePrivateKey,
    clearLegacyAccountKeyStorage,
} from './chat/device-key-storage.js';

const config = window.DAODESSeedSetupConfig;
const button = document.getElementById('confirmSeedV2Button');
const errorElement = document.getElementById('seedSetupError');
const messages = config.messages || {};
const message = (key, fallback = '') => messages[key] || fallback;

let generatedMnemonic = '';

const refreshMigrationReady = () => {
    if (!config.needsSeedMigration) return;
    button.disabled = !generatedMnemonic
        || !document.getElementById('seedBackupConfirmed')?.checked
        || !document.getElementById('seedPassphraseInput')?.value
        || !document.getElementById('seedPassphraseConfirm')?.value;
};

if (config.needsSeedMigration) {
    const phraseDisplay = document.getElementById('seedPhraseDisplay');
    const passphraseInput = document.getElementById('seedPassphraseInput');
    const passphraseConfirm = document.getElementById('seedPassphraseConfirm');
    const backupConfirmed = document.getElementById('seedBackupConfirmed');
    const passphraseNotice = document.getElementById('seedPassphraseNotice');

    const notify = (key, kind = 'success') => {
        if (!passphraseNotice) return;
        const fallbacks = {
            seed_notice_copying: 'Копирование в буфер обмена…',
            seed_notice_copied: 'Passphrase скопирована в буфер обмена.',
            seed_words_copied: '24 слова скопированы в буфер обмена.',
            seed_notice_empty: 'Нет данных для копирования.',
            seed_notice_copy_failed: 'Не удалось скопировать. Выделите текст и скопируйте вручную.',
            seed_words_copy_failed: 'Не удалось скопировать 24 слова. Выделите их и скопируйте вручную.',
        };
        passphraseNotice.textContent = message(key, fallbacks[key] || key);
        passphraseNotice.dataset.kind = kind;
        passphraseNotice.style.display = 'block';
        passphraseNotice.setAttribute('role', 'status');
    };

    generateMnemonic().then(phrase => {
        generatedMnemonic = phrase;
        phraseDisplay.textContent = phrase;
        refreshMigrationReady();
    }).catch(error => {
        phraseDisplay.textContent = message('seed_phrase_generation_failed');
        errorElement.textContent = error?.message || message('seed_generation_error');
    });

    document.getElementById('generateSeedPassphraseButton')?.addEventListener('click', () => {
        const phrase = generateRecoveryPassphrase(6);
        passphraseInput.value = phrase;
        passphraseConfirm.value = phrase;
        passphraseInput.type = 'text';
        passphraseConfirm.type = 'text';
        notify('seed_passphrase_generated');
        refreshMigrationReady();
    });

    [passphraseInput, passphraseConfirm].forEach(input => input?.addEventListener('input', refreshMigrationReady));
    backupConfirmed?.addEventListener('change', refreshMigrationReady);
}

const showError = errorMessage => {
    errorElement.textContent = errorMessage;
    button.disabled = false;
    button.textContent = message('seed_setup_confirm');
};

const requestJson = async (url, method = 'GET', body = null) => {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            ...(body ? { 'Content-Type': 'application/json' } : {}),
        },
        ...(body ? { body: JSON.stringify(body) } : {}),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || message('seed_setup_request_error').replace(':status', response.status));
    return data;
};

const createDeviceUuid = () => {
    const bytes = nacl.randomBytes(16);
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
};

const chooseRecoveryDevice = devices => new Promise(resolve => {
    const dialog = document.createElement('dialog');
    dialog.style.cssText = 'width:min(560px,calc(100vw - 32px));max-height:80vh;border:1px solid #334155;border-radius:18px;padding:22px;background:#101923;color:#f8fafc;box-shadow:0 24px 80px #0009;';
    const title = document.createElement('h2');
    title.textContent = 'Восстановить прежнее устройство?';
    title.style.cssText = 'font-size:20px;margin:0 0 10px;';
    const description = document.createElement('p');
    description.textContent = 'Выберите браузер или устройство, на котором раньше открывались ваши чаты. Это восстановит прежнюю криптографическую идентичность и доступ к существующим ключам.';
    description.style.cssText = 'color:#aab8c7;line-height:1.5;margin:0 0 16px;';
    const list = document.createElement('div');
    list.style.cssText = 'display:grid;gap:8px;max-height:42vh;overflow:auto;';
    let finished = false;
    const finish = result => {
        if (finished) return;
        finished = true;
        dialog.close();
        dialog.remove();
        resolve(result);
    };

    devices.forEach(device => {
        const option = document.createElement('button');
        option.type = 'button';
        option.style.cssText = 'display:block;width:100%;text-align:left;padding:13px;border:1px solid #334155;border-radius:12px;background:#1a2633;color:#f8fafc;cursor:pointer;';
        const name = document.createElement('strong');
        name.textContent = device.device_name || 'Устройство DESChat';
        const details = document.createElement('small');
        details.style.cssText = 'display:block;color:#aab8c7;margin-top:5px;';
        const lastSeen = device.last_seen_at ? new Date(device.last_seen_at).toLocaleString() : 'активность неизвестна';
        details.textContent = `${lastSeen} · ID ${String(device.device_uuid).slice(0, 8)}…`;
        option.append(name, details);
        option.addEventListener('click', () => finish({ device, cancelled: false }));
        list.appendChild(option);
    });

    const actions = document.createElement('div');
    actions.style.cssText = 'display:flex;flex-wrap:wrap;gap:10px;margin-top:16px;';
    const newDevice = document.createElement('button');
    newDevice.type = 'button';
    newDevice.textContent = 'Создать новую идентичность';
    newDevice.style.cssText = 'padding:11px 14px;border:1px solid #9dbb5b;border-radius:11px;background:#c9f36a;color:#101923;font-weight:700;cursor:pointer;';
    newDevice.addEventListener('click', () => finish({ device: null, cancelled: false }));
    const cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.textContent = 'Отмена';
    cancel.style.cssText = 'padding:11px 14px;border:1px solid #475569;border-radius:11px;background:transparent;color:#f8fafc;cursor:pointer;';
    cancel.addEventListener('click', () => finish({ device: null, cancelled: true }));
    actions.append(newDevice, cancel);
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        finish({ device: null, cancelled: true });
    });
    dialog.append(title, description, list, actions);
    document.body.appendChild(dialog);
    dialog.showModal();
});

button?.addEventListener('click', async () => {
    errorElement.textContent = '';
    button.disabled = true;
    button.textContent = message('seed_setup_checking');

    let accountKeys = null;
    let pendingDeviceId = null;
    try {
        const mnemonic = config.needsSeedMigration
            ? generatedMnemonic
            : document.getElementById('seedPhraseInput').value.trim();
        const passphraseInput = document.getElementById('seedPassphraseInput');
        const passphrase = passphraseInput.value;
        const currentPassword = document.getElementById('seedCurrentPassword')?.value || '';

        if (config.needsSeedMigration) {
            if (!document.getElementById('seedBackupConfirmed')?.checked) {
                throw new Error(message('seed_backup_required'));
            }
            const normalizedPassphrase = validateRecoveryPassphrase(passphrase);
            const confirmation = validateRecoveryPassphrase(document.getElementById('seedPassphraseConfirm').value);
            if (normalizedPassphrase !== confirmation) {
                throw new Error(message('seed_passphrase_mismatch'));
            }
            if (!currentPassword) throw new Error(message('seed_current_password_required'));
        }

        accountKeys = await deriveAccountKeyPair(mnemonic, passphrase);

        const challengeData = await requestJson('/setup-keys/challenge', 'POST', {
            public_key: accountKeys.public_key,
        });
        const challenge = nacl.box.open(
            b64ToU8(challengeData.encrypted_challenge),
            b64ToU8(challengeData.nonce),
            b64ToU8(challengeData.server_public_key),
            accountKeys.secret_key
        );
        if (!challenge) throw new Error(message('seed_invalid_account_secret'));

        const verifyBody = {
            public_key: accountKeys.public_key,
            challenge_response: u8ToB64(challenge),
        };
        if (config.needsSeedMigration) verifyBody.current_password = currentPassword;

        const verification = await requestJson('/setup-keys/verify', 'POST', verifyBody);
        if (verification.status !== 'success') throw new Error(message('seed_key_verify_failed'));

        const deviceIdKey = `messengerDeviceId_${config.userId}`;
        const devicesData = await requestJson('/messenger/devices');
        let previousDeviceId = localStorage.getItem(deviceIdKey);
        const activeDevices = (devicesData.devices || []).filter(device => !device.revoked_at);
        let previousDevice = activeDevices.find(device => device.device_uuid === previousDeviceId) || null;

        // localStorage/IndexedDB may have been cleared by logout, browser cleanup or QR login.
        // Never silently create a new identity while recoverable device backups still exist.
        if (!config.needsSeedMigration && activeDevices.length > 0 && !previousDevice) {
            const choice = await chooseRecoveryDevice(activeDevices);
            if (choice.cancelled) {
                throw new Error('Восстановление отменено. Старые устройства и ключи не изменены.');
            }
            previousDevice = choice.device;
            previousDeviceId = previousDevice?.device_uuid || null;
        }

        if (!config.needsSeedMigration && previousDevice && previousDeviceId) {
            let existingPrivateKey = null;
            try {
                existingPrivateKey = await loadDevicePrivateKey(config.userId, previousDeviceId);
            } catch {
                // The server-side encrypted backup below is the recovery source.
            }

            const existingPublicKey = existingPrivateKey
                ? u8ToB64(nacl.scalarMult.base(existingPrivateKey))
                : null;

            if (existingPrivateKey && existingPublicKey === previousDevice.public_key) {
                existingPrivateKey.fill(0);
                localStorage.setItem(deviceIdKey, previousDeviceId);
                await clearLegacyAccountKeyStorage(config.userId);
                accountKeys.secret_key.fill(0);
                window.location.href = config.intendedUrl || '/chats';
                return;
            }
            existingPrivateKey?.fill(0);

            // Restore the exact previous device identity before considering enrollment.
            // This preserves the public key to which existing chat-key envelopes are encrypted.
            const backup = await requestJson(
                `/messenger/devices/${encodeURIComponent(previousDeviceId)}/recovery-backup`
            );
            const restoredPrivateKey = decryptDevicePrivateKeyBackup(
                backup,
                previousDevice,
                accountKeys.secret_key,
                nacl
            );

            try {
                await storeDevicePrivateKey(
                    config.userId,
                    previousDeviceId,
                    restoredPrivateKey,
                    previousDevice.public_key
                );
            } finally {
                restoredPrivateKey.fill(0);
            }

            localStorage.setItem(deviceIdKey, previousDeviceId);
            await clearLegacyAccountKeyStorage(config.userId);
            accountKeys.secret_key.fill(0);
            window.location.href = config.intendedUrl || '/chats';
            return;
        }

        // A new device key is generated independently of the account recovery key.
        // The account key is used only to create the server-side encrypted envelope.
        const deviceId = createDeviceUuid();
        pendingDeviceId = deviceId;
        const deviceKeyPair = nacl.box.keyPair();
        const deviceNonce = nacl.randomBytes(nacl.secretbox.nonceLength);
        const encryptedDevicePrivateKey = nacl.secretbox(
            deviceKeyPair.secretKey,
            deviceNonce,
            accountKeys.secret_key
        );
        if (!encryptedDevicePrivateKey) throw new Error(message('seed_device_key_encrypt_failed'));

        await storeDevicePrivateKey(
            config.userId,
            deviceId,
            deviceKeyPair.secretKey,
            u8ToB64(deviceKeyPair.publicKey)
        );

        const deviceResponse = await requestJson('/messenger/devices', 'POST', {
            device_id: deviceId,
            device_name: `DAODES Web · ${navigator.platform || 'Device'}`.slice(0, 120),
            public_key: u8ToB64(deviceKeyPair.publicKey),
            encrypted_private_key: u8ToB64(encryptedDevicePrivateKey),
            nonce: u8ToB64(deviceNonce),
        });
        if (deviceResponse.status !== 'success') throw new Error(message('seed_device_register_failed'));

        localStorage.setItem(deviceIdKey, deviceId);
        await clearLegacyAccountKeyStorage(config.userId);

        accountKeys.secret_key.fill(0);
        deviceKeyPair.secretKey.fill(0);
        generatedMnemonic = '';
        const phraseDisplay = document.getElementById('seedPhraseDisplay');
        if (phraseDisplay) phraseDisplay.textContent = message('seed_setup_success_closing');
        window.location.href = config.intendedUrl || '/chats';
    } catch (error) {
        if (pendingDeviceId) {
            await deleteDevicePrivateKey(config.userId, pendingDeviceId).catch(() => {});
        }
        if (accountKeys?.secret_key) accountKeys.secret_key.fill(0);
        console.error('Seed v2 setup failed:', error);
        showError(error?.message || message('seed_setup_failed'));
    }
});
