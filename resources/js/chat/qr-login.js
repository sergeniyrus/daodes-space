import QRCode from 'qrcode';
import nacl from 'tweetnacl';
import { b64ToU8, u8ToB64 } from './utils.js';
import { storeDevicePrivateKey } from './device-key-storage.js';

(() => {
    const start = document.getElementById('qr-login-start');
    const panel = document.getElementById('qr-login-panel');
    const box = document.getElementById('qr-login-code');
    const status = document.getElementById('qr-login-message');
    const retry = document.getElementById('qr-login-retry');
    const remember = document.querySelector('input[name="remember"]');
    if (!start || !panel || !box || !status) return;

    let csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let timer = null, challengeId = null, browserKey = null, qrKeys = null, deviceKeys = null, deviceId = null, retryAt = 0, completedResult = null;

    const stop = () => { if (timer) clearTimeout(timer); timer = null; };
    const wipe = () => {
        qrKeys?.secretKey?.fill(0);
        deviceKeys?.secretKey?.fill(0);
        qrKeys = null;
        deviceKeys = null;
        completedResult = null;
    };
    const expired = text => {
        stop();
        status.textContent = text;
        if (retry) retry.hidden = false;
        wipe();
    };
    const api = async (url, options = {}) => {
        const { headers = {}, ...rest } = options;
        const response = await fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store',
            ...rest,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
                ...(rest.body ? { 'Content-Type': 'application/json' } : {}),
                ...headers,
            },
        });
        const refreshedCsrf = response.headers.get('X-CSRF-TOKEN');
        if (refreshedCsrf) {
            csrf = refreshedCsrf;
            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            if (csrfMeta) csrfMeta.content = refreshedCsrf;
        }
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            const error = new Error(data.message || data.error || `HTTP ${response.status}`);
            error.status = response.status;
            error.retryAfter = response.headers.get('Retry-After');
            throw error;
        }
        return data;
    };

    const enroll = async result => {
        if (!qrKeys || !deviceKeys || !deviceId || Number(result.user_id) <= 0
            || result.browser_device_id !== deviceId
            || result.browser_public_key !== u8ToB64(qrKeys.publicKey)
            || !result.encrypted_account_secret || !result.account_secret_nonce) {
            throw new Error('Ответ QR-входа не содержит корректную привязку нового браузера.');
        }

        const profile = await api('/profile/public-key');
        const accountPublic = typeof profile === 'string' ? profile : (profile.public_key || profile.publicKey);
        if (!accountPublic) throw new Error('Публичный ключ Seed v2 аккаунта не найден.');

        const accountSecret = nacl.box.open(
            b64ToU8(result.encrypted_account_secret),
            b64ToU8(result.account_secret_nonce),
            b64ToU8(accountPublic),
            qrKeys.secretKey
        );
        if (!accountSecret) throw new Error('Не удалось расшифровать Seed v2 в этом браузере.');

        let proof = null;
        try {
            const challenge = await api('/setup-keys/challenge', {
                method: 'POST',
                body: JSON.stringify({ public_key: accountPublic }),
            });
            proof = nacl.box.open(
                b64ToU8(challenge.encrypted_challenge),
                b64ToU8(challenge.nonce),
                b64ToU8(challenge.server_public_key),
                accountSecret
            );
            if (!proof) throw new Error('Seed v2 не прошёл проверку владения аккаунтом.');
            await api('/setup-keys/verify', {
                method: 'POST',
                body: JSON.stringify({ public_key: accountPublic, challenge_response: u8ToB64(proof) }),
            });

            const nonce = nacl.randomBytes(nacl.secretbox.nonceLength);
            const encrypted = nacl.secretbox(deviceKeys.secretKey, nonce, accountSecret);
            const devicePublic = u8ToB64(deviceKeys.publicKey);
            await storeDevicePrivateKey(Number(result.user_id), deviceId, deviceKeys.secretKey, devicePublic);
            await api('/messenger/devices', {
                method: 'POST',
                body: JSON.stringify({
                    device_id: deviceId,
                    device_name: `DAODES DESChat · Browser · ${navigator.platform || 'Device'}`.slice(0, 120),
                    public_key: devicePublic,
                    encrypted_private_key: u8ToB64(encrypted),
                    nonce: u8ToB64(nonce),
                }),
            });
            localStorage.setItem(`messengerDeviceId_${Number(result.user_id)}`, deviceId);
        } finally {
            accountSecret.fill(0);
            proof?.fill(0);
        }
    };

    const finishLogin = async () => {
        try {
            let result = completedResult;
            if (!result) {
                result = await api(`/login/qr/${encodeURIComponent(challengeId)}/complete`, {
                    method: 'POST',
                    headers: { 'X-QR-Browser-Key': browserKey },
                    body: JSON.stringify({}),
                });
                if (result.status !== 'authenticated' || !result.redirect) throw new Error('Сервер не подтвердил QR-вход.');
                completedResult = result;
            }
            status.textContent = 'Вход подтверждён. Регистрируем защищённое устройство браузера…';
            await enroll(result);
            await api(`/login/qr/${encodeURIComponent(challengeId)}/transfer/ack`, {
                method: 'POST',
                headers: { 'X-QR-Browser-Key': browserKey },
                body: JSON.stringify({}),
            });
            stop();
            wipe();
            status.textContent = 'Браузер зарегистрирован. Перенаправляем…';
            location.assign(result.redirect);
            return true;
        } catch (error) {
            if (error.status === 429) {
                const seconds = Number(error.retryAfter);
                retryAt = Date.now() + Math.min(Math.max((Number.isFinite(seconds) && seconds > 0 ? seconds : 60) * 1000, 5000), 120000);
                status.textContent = 'Вход подтверждён. Ожидаем разрешения сервера на повторный запрос…';
                return false;
            }
            if ([401, 403, 410].includes(error.status)) {
                expired((error.message || 'Сервер отклонил вход.') + ' Создайте новый QR-код.');
                return true;
            }
            if ([409, 422, 423].includes(error.status)) {
                expired(
                    'Вход подтверждён, но защищённое устройство браузера не зарегистрировано: '
                    + (error.message || 'сервер отклонил регистрацию ключей.')
                    + ' Создайте новый QR-код после устранения причины.'
                );
                return true;
            }
            if (error.status === 419) {
                expired('Сессия безопасности браузера изменилась. Обновите страницу входа и повторите QR-подключение.');
                return true;
            }
            status.textContent = (error.message || 'Не удалось завершить подключение.') + ' Повторяем…';
            return false;
        }
    };

    const poll = async () => {
        if (!challengeId || !browserKey) return;
        try {
            const state = await api(`/login/qr/${encodeURIComponent(challengeId)}/status`, {
                headers: { 'X-QR-Browser-Key': browserKey },
            });
            if (['approved', 'consumed'].includes(state.status) && Date.now() >= retryAt) {
                status.textContent = 'Вход подтверждён. Выполняем авторизацию…';
                if (await finishLogin()) return;
            } else if (state.status === 'expired') {
                expired('Срок действия QR-кода истёк. Создайте новый код.');
                return;
            } else if (state.status !== 'pending' && !['approved', 'consumed'].includes(state.status)) {
                expired('Неизвестный статус QR-запроса. Создайте новый код.');
                return;
            }
        } catch (error) {
            status.textContent = (error.message || 'Ошибка соединения.') + ' Повторяем проверку…';
        }
        timer = setTimeout(poll, 1800);
    };

    const create = async () => {
        stop();
        wipe();
        challengeId = browserKey = deviceId = null;
        retryAt = 0;
        box.replaceChildren();
        if (retry) retry.hidden = true;
        panel.hidden = false;
        status.textContent = 'Создаём защищённый запрос…';
        start.disabled = true;
        if (retry) retry.disabled = true;
        try {
            qrKeys = nacl.box.keyPair();
            deviceKeys = nacl.box.keyPair();
            deviceId = crypto.randomUUID();
            const created = await api('/login/qr', {
                method: 'POST',
                body: JSON.stringify({
                    remember: !!remember?.checked,
                    browser_public_key: u8ToB64(qrKeys.publicKey),
                    browser_device_id: deviceId,
                }),
            });
            if (!created.challenge_id || !created.confirm_url || !created.browser_key) {
                throw new Error('Сервер не вернул параметры QR-кода.');
            }
            challengeId = created.challenge_id;
            browserKey = created.browser_key;
            const canvas = document.createElement('canvas');
            await QRCode.toCanvas(canvas, created.confirm_url, { width: 240, margin: 2, errorCorrectionLevel: 'M' });
            box.appendChild(canvas);
            status.textContent = 'Отсканируйте код в приложении DAODES DESChat и подтвердите вход. Код действует 2 минуты.';
            timer = setTimeout(poll, 1000);
        } catch (error) {
            wipe();
            status.textContent = error.message || 'Не удалось создать QR-код.';
            if (retry) retry.hidden = false;
        } finally {
            start.disabled = false;
            if (retry) retry.disabled = false;
        }
    };

    start.addEventListener('click', create);
    retry?.addEventListener('click', create);
    window.addEventListener('pagehide', () => { stop(); wipe(); }, { once: true });
})();
