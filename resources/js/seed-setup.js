import nacl from 'tweetnacl';
import { deriveAccountKeyPair, generateMnemonic, generateRecoveryPassphrase, validateRecoveryPassphrase } from './crypto/seed-v2.js';
import { b64ToU8, u8ToB64 } from './chat/utils.js';
import {
    loadDevicePrivateKey,
    storeDevicePrivateKey,
    deleteDevicePrivateKey,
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
    const copyPassphraseButton = document.getElementById('copySeedPassphraseButton');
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

    const fallbackCopy = value => {
        const helper = document.createElement('textarea');
        helper.value = value;
        helper.setAttribute('readonly', '');
        helper.style.position = 'fixed';
        helper.style.top = '0';
        helper.style.left = '0';
        helper.style.width = '2px';
        helper.style.height = '2px';
        helper.style.padding = '0';
        helper.style.border = '0';
        helper.style.outline = '0';
        helper.style.boxShadow = 'none';
        helper.style.background = 'transparent';
        helper.style.opacity = '0';
        document.body.appendChild(helper);

        let copied = false;
        try {
            helper.focus();
            helper.select();
            helper.setSelectionRange(0, helper.value.length);
            copied = document.execCommand('copy') === true;
        } catch (_) {
            copied = false;
        } finally {
            helper.remove();
        }

        return copied;
    };

    const copyToClipboard = async value => {
        // Start the modern clipboard request directly in the click handler,
        // before any other asynchronous work can consume the user activation.
        if (navigator.clipboard?.writeText && window.isSecureContext) {
            try {
                await navigator.clipboard.writeText(value);
                return true;
            } catch (_) {
                // Fall through to the legacy selection-based implementation.
            }
        }

        return fallbackCopy(value);
    };

    const showCopyAlert = copied => {
        window.alert(copied
            ? 'Скопировано в буфер обмена!'
            : 'Не удалось скопировать в буфер обмена. Выделите текст и скопируйте вручную.');
    };

    copyPassphraseButton?.addEventListener('click', async () => {
        const value = passphraseInput?.value ?? '';
        if (!value.trim()) {
            window.alert('Сначала введите или сгенерируйте секретную passphrase.');
            passphraseInput?.focus();
            return;
        }

        const copied = await copyToClipboard(value);
        showCopyAlert(copied);
    });

    generateMnemonic().then(phrase => {
        generatedMnemonic = phrase;
        phraseDisplay.textContent = phrase;
        refreshMigrationReady();
    }).catch(error => {
        phraseDisplay.textContent = message('seed_phrase_generation_failed');
        errorElement.textContent = error?.message || message('seed_generation_error');
    });

    document.getElementById('copySeedPhraseButton')?.addEventListener('click', async () => {
        if (!generatedMnemonic) {
            window.alert('24 слова ещё генерируются. Повторите попытку через секунду.');
            return;
        }

        const copied = await copyToClipboard(generatedMnemonic);
        showCopyAlert(copied);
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
        const previousDeviceId = localStorage.getItem(deviceIdKey);
        const previousDevice = (devicesData.devices || []).find(device =>
            device.device_uuid === previousDeviceId && !device.revoked_at
        );

        if (!config.needsSeedMigration && previousDevice) {
            try {
                const existingPrivateKey = await loadDevicePrivateKey(config.userId, previousDeviceId);
                const existingPublicKey = existingPrivateKey
                    ? u8ToB64(nacl.scalarMult.base(existingPrivateKey))
                    : null;
                if (existingPrivateKey && existingPublicKey === previousDevice.public_key) {
                    existingPrivateKey.fill(0);
                    await clearLegacyAccountKeyStorage(config.userId);
                    accountKeys.secret_key.fill(0);
                    window.location.href = config.intendedUrl || '/chats';
                    return;
                }
                existingPrivateKey?.fill(0);
            } catch {
                // Missing/corrupt local device storage requires a fresh device enrollment.
            }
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
        if (previousDeviceId && previousDeviceId !== deviceId) {
            await deleteDevicePrivateKey(config.userId, previousDeviceId).catch(() => {});
        }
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
