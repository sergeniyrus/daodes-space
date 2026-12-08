import nacl from 'tweetnacl';
import { deriveAccountKeyPair } from './crypto/seed-v2.js';
import { b64ToU8, u8ToB64 } from './chat/utils.js';

const form = document.getElementById('seedPasswordRecoveryForm');
if (form) {
    const config = window.DAODESPasswordRecoveryConfig || {};
    const errorElement = document.getElementById('seedRecoveryError');
    const submitButton = document.getElementById('seedRecoverySubmit');

    const postJson = async (url, body) => {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': config.csrfToken || '',
            },
            body: JSON.stringify(body),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.message || 'Не удалось подтвердить данные. Проверьте введённые секреты.');
        return data;
    };

    form.addEventListener('submit', async event => {
        event.preventDefault();
        errorElement.textContent = '';
        submitButton.disabled = true;
        submitButton.textContent = 'Проверка Seed V2…';
        let keys = null;

        try {
            const username = document.getElementById('recoveryUsername').value.trim();
            const mnemonic = document.getElementById('recoveryMnemonic').value.trim();
            const passphrase = document.getElementById('recoveryPassphrase').value;
            if (!username || !mnemonic || !passphrase) throw new Error('Заполните имя аккаунта, 24 слова и passphrase.');

            keys = await deriveAccountKeyPair(mnemonic, passphrase);
            const challengeData = await postJson(config.challengeUrl, { username });
            const challenge = nacl.box.open(
                b64ToU8(challengeData.encrypted_challenge),
                b64ToU8(challengeData.nonce),
                b64ToU8(challengeData.server_public_key),
                keys.secret_key
            );
            if (!challenge) throw new Error('Сид-фраза или passphrase не подходят этому аккаунту.');

            const verified = await postJson(config.verifyUrl, { challenge_response: u8ToB64(challenge) });
            document.getElementById('recoveryMnemonic').value = '';
            document.getElementById('recoveryPassphrase').value = '';
            window.location.assign(verified.redirect || config.resetUrl);
        } catch (error) {
            console.error('Seed V2 password recovery failed:', error);
            errorElement.textContent = error?.message || 'Не удалось восстановить доступ.';
        } finally {
            if (keys?.secret_key) keys.secret_key.fill(0);
            submitButton.disabled = false;
            submitButton.textContent = 'Проверить Seed V2';
        }
    });
}
