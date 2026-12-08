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

    generateMnemonic().then(phrase => {
        generatedMnemonic = phrase;
        phraseDisplay.textContent = phrase;
        refreshMigrationReady();
    }).catch(error => {
        phraseDisplay.textContent = 'Не удалось создать сид-фразу. Обновите страницу.';
        errorElement.textContent = error?.message || 'Ошибка генерации Seed v2.';
    });

    document.getElementById('copySeedPhraseButton')?.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(generatedMnemonic);
            errorElement.textContent = '24 слова скопированы. Сохраните их в надёжном месте.';
        } catch {
            errorElement.textContent = 'Не удалось скопировать. Выделите 24 слова и скопируйте вручную.';
        }
    });

    const passphraseVisibilityButton = document.getElementById('toggleSeedPassphraseVisibility');
    const copyPassphraseButton = document.getElementById('copySeedPassphraseButton');

    passphraseVisibilityButton?.addEventListener('click', () => {
        const isVisible = passphraseInput.type === 'text';
        passphraseInput.type = isVisible ? 'password' : 'text';
        passphraseConfirm.type = isVisible ? 'password' : 'text';
        passphraseVisibilityButton.textContent = isVisible ? 'Показать passphrase' : 'Скрыть passphrase';
        passphraseVisibilityButton.setAttribute('aria-pressed', String(!isVisible));
    });

    copyPassphraseButton?.addEventListener('click', async () => {
        if (!passphraseInput.value) {
            errorElement.textContent = 'Сначала задайте или сгенерируйте passphrase.';
            return;
        }
        try {
            await navigator.clipboard.writeText(passphraseInput.value);
            errorElement.textContent = 'Passphrase скопирована. Сохраните её отдельно от 24 слов.';
        } catch {
            errorElement.textContent = 'Не удалось скопировать. Покажите passphrase и запишите её вручную.';
        }
    });

    document.getElementById('generateSeedPassphraseButton')?.addEventListener('click', () => {
        const phrase = generateRecoveryPassphrase(6);
        passphraseInput.value = phrase;
        passphraseConfirm.value = phrase;
        passphraseInput.type = 'text';
        passphraseConfirm.type = 'text';
        if (passphraseVisibilityButton) {
            passphraseVisibilityButton.textContent = 'Скрыть passphrase';
            passphraseVisibilityButton.setAttribute('aria-pressed', 'true');
        }
        errorElement.textContent = 'Passphrase показана открыто. Сохраните её отдельно от 24 слов.';
        refreshMigrationReady();
    });

    [passphraseInput, passphraseConfirm].forEach(input => input?.addEventListener('input', refreshMigrationReady));
    backupConfirmed?.addEventListener('change', refreshMigrationReady);
}

const showError = message => {
    errorElement.textContent = message;
    button.disabled = false;
    button.textContent = 'Подтвердить';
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
    if (!response.ok) throw new Error(data.message || `Ошибка запроса: ${response.status}`);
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
    button.textContent = 'Проверка ключей…';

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
                throw new Error('Сначала подтвердите, что сохранили 24 слова и passphrase.');
            }
            const normalizedPassphrase = validateRecoveryPassphrase(passphrase);
            const confirmation = validateRecoveryPassphrase(document.getElementById('seedPassphraseConfirm').value);
            if (normalizedPassphrase !== confirmation) {
                throw new Error('Passphrase и её повторный ввод не совпадают.');
            }
            if (!currentPassword) throw new Error('Введите текущий пароль аккаунта.');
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
        if (!challenge) throw new Error('Сид-фраза или passphrase не подходят этому аккаунту.');

        const verifyBody = {
            public_key: accountKeys.public_key,
            challenge_response: u8ToB64(challenge),
        };
        if (config.needsSeedMigration) verifyBody.current_password = currentPassword;

        const verification = await requestJson('/setup-keys/verify', 'POST', verifyBody);
        if (verification.status !== 'success') throw new Error('Не удалось подтвердить ключ аккаунта.');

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
        if (!encryptedDevicePrivateKey) throw new Error('Не удалось зашифровать ключ устройства.');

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
        if (deviceResponse.status !== 'success') throw new Error('Не удалось зарегистрировать устройство.');

        localStorage.setItem(deviceIdKey, deviceId);
        if (previousDeviceId && previousDeviceId !== deviceId) {
            await deleteDevicePrivateKey(config.userId, previousDeviceId).catch(() => {});
        }
        await clearLegacyAccountKeyStorage(config.userId);

        accountKeys.secret_key.fill(0);
        deviceKeyPair.secretKey.fill(0);
        generatedMnemonic = '';
        const phraseDisplay = document.getElementById('seedPhraseDisplay');
        if (phraseDisplay) phraseDisplay.textContent = 'Секреты сохранены локально. Страница закрывается…';
        window.location.href = config.intendedUrl || '/chats';
    } catch (error) {
        if (pendingDeviceId) {
            await deleteDevicePrivateKey(config.userId, pendingDeviceId).catch(() => {});
        }
        if (accountKeys?.secret_key) accountKeys.secret_key.fill(0);
        console.error('Seed v2 setup failed:', error);
        showError(error?.message || 'Не удалось подтвердить ключи. Проверьте введённые данные.');
    }
});
