import nacl from 'tweetnacl';
import { b64ToU8, u8ToB64 } from './chat/utils.js';
import {
    generateMnemonic,
    generateRecoveryPassphrase,
    deriveAccountKeyPair,
    validateRecoveryPassphrase,
} from './crypto/seed-v2.js';

const form = document.getElementById('seedRegistrationForm');
if (form) {
    const mnemonicElement = document.getElementById('seedV2Mnemonic');
    const passphraseInput = document.getElementById('seedV2Passphrase');
    const passphraseConfirm = document.getElementById('seedV2PassphraseConfirm');
    const publicKeyInput = document.getElementById('seedV2PublicKey');
    const challengeResponseInput = document.getElementById('seedV2ChallengeResponse');
    const backupConfirmed = document.getElementById('seedV2BackupConfirmed');
    const saveButton = document.getElementById('saveSeedV2Button');
    const errorElement = document.getElementById('seedRegistrationError');
    let mnemonic = '';

    const showError = message => {
        errorElement.textContent = message;
        saveButton.disabled = false;
    };

    const copyText = async (value, label) => {
        try {
            await navigator.clipboard.writeText(value);
            errorElement.textContent = `${label}: скопировано.`;
        } catch {
            showError('Не удалось скопировать. Выделите текст и скопируйте вручную.');
        }
    };

    const refreshReadyState = () => {
        saveButton.disabled = !mnemonic || !backupConfirmed.checked;
    };

    try {
        mnemonic = await generateMnemonic();
        mnemonicElement.textContent = mnemonic;
        refreshReadyState();
    } catch (error) {
        showError('Не удалось создать сид-фразу. Обновите страницу и попробуйте снова.');
        console.error('Seed v2 mnemonic generation failed:', error);
    }

    document.getElementById('copySeedV2Mnemonic').addEventListener('click', () =>
        copyText(mnemonic, 'Сид-фраза')
    );

    document.getElementById('generateSeedV2Passphrase').addEventListener('click', () => {
        const generated = generateRecoveryPassphrase(6);
        passphraseInput.value = generated;
        passphraseConfirm.value = generated;
        errorElement.textContent = 'Создана новая случайная passphrase. Сохраните её отдельно от 24 слов.';
        refreshReadyState();
    });

    document.getElementById('copySeedV2Passphrase').addEventListener('click', () =>
        copyText(passphraseInput.value, 'Passphrase')
    );

    backupConfirmed.addEventListener('change', refreshReadyState);

    form.addEventListener('submit', async event => {
        event.preventDefault();
        errorElement.textContent = '';

        if (!mnemonic) {
            showError('Сид-фраза ещё не создана. Обновите страницу.');
            return;
        }

        if (!backupConfirmed.checked) {
            showError('Подтвердите, что сохранили оба секрета.');
            return;
        }

        let passphrase;
        let keys = null;
        try {
            passphrase = validateRecoveryPassphrase(passphraseInput.value);
            const confirmation = validateRecoveryPassphrase(passphraseConfirm.value);
            if (passphrase !== confirmation) {
                showError('Passphrase и её повторный ввод не совпадают.');
                return;
            }
            saveButton.disabled = true;
            saveButton.textContent = 'Проверка и создание аккаунта…';
            keys = await deriveAccountKeyPair(mnemonic, passphrase);
            publicKeyInput.value = keys.public_key;

            const csrfToken = form.querySelector('input[name="_token"]')?.value || '';
            const challengeResponse = await fetch('/seed/challenge', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ public_key: keys.public_key }),
            });
            const challengeData = await challengeResponse.json().catch(() => ({}));
            if (!challengeResponse.ok) {
                throw new Error(challengeData.message || 'Не удалось создать проверку ключа регистрации.');
            }

            const challenge = nacl.box.open(
                b64ToU8(challengeData.encrypted_challenge),
                b64ToU8(challengeData.nonce),
                b64ToU8(challengeData.server_public_key),
                keys.secret_key
            );
            if (!challenge) throw new Error('Браузер не смог подтвердить владение приватным ключом.');
            challengeResponseInput.value = u8ToB64(challenge);
            keys.secret_key.fill(0);

            // The recovery phrase and passphrase are never form fields and are
            // never included in the HTTP request. Only the derived public key is sent.
            mnemonic = '';
            mnemonicElement.textContent = 'Секрет сохранён локально пользователем. После создания аккаунта эта страница очистится.';
            passphraseInput.value = '';
            passphraseConfirm.value = '';
            HTMLFormElement.prototype.submit.call(form);
        } catch (error) {
            if (keys?.secret_key) keys.secret_key.fill(0);
            console.error('Seed v2 registration failed:', error);
            showError(error?.message || 'Не удалось подготовить ключ аккаунта.');
            saveButton.textContent = 'Подтвердить и создать аккаунт';
        }
    });
}
