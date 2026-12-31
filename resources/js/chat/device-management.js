import QRCode from 'qrcode';
import nacl from 'tweetnacl';
import { ensureCurrentDevice, verifyAccountKeyPossession, unlockAccountPrivateKey } from './device-keys.js';
import { b64ToU8, u8ToB64 } from './utils.js';
import { storeDevicePrivateKey } from './device-key-storage.js';

const root = document.querySelector('[data-messenger-devices]');
if (root) {
    const userId = Number(root.dataset.userId);
    const csrfToken = root.dataset.csrf;
    const currentDeviceId = localStorage.getItem(`messengerDeviceId_${userId}`);
    const status = root.querySelector('[data-device-status]');
    const pendingButton = root.querySelector('[data-rotate-pending]');

    const requestJson = async (url, options = {}) => {
        const response = await fetch(url, {
            ...options,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
                ...(options.body ? { 'Content-Type': 'application/json' } : {}),
                ...(options.headers || {}),
            },
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.message || data.error || `Ошибка запроса: ${response.status}`);
        return data;
    };

    const qrLogin = root.querySelector('[data-qr-device-login]');
    if (qrLogin) {
        const createButton = qrLogin.querySelector('[data-qr-create]');
        const refreshButton = qrLogin.querySelector('[data-qr-refresh]');
        const panel = qrLogin.querySelector('[data-qr-panel]');
        const canvas = qrLogin.querySelector('[data-qr-canvas]');
        const qrStatus = qrLogin.querySelector('[data-qr-status]');
        let pollTimer = null;
        let polling = false;

        const stopQrPolling = () => {
            if (pollTimer) window.clearTimeout(pollTimer);
            pollTimer = null;
            polling = false;
        };

        const enrollQrBrowserDevice = async (result, browserDeviceId, qrPair, browserDevicePair) => {
            if (!result.encrypted_account_secret || !result.account_secret_nonce || !result.browser_public_key) {
                throw new Error('Сервер не вернул зашифрованный Seed v2. Создайте новый QR-код.');
            }

            if (result.browser_device_id !== browserDeviceId || result.browser_public_key !== u8ToB64(qrPair.publicKey)) {
                throw new Error('Параметры QR-подключения не совпадают. Создайте новый QR-код.');
            }

            const profileKeyData = await requestJson('/profile/public-key');
            const accountPublicKey = typeof profileKeyData === 'string'
                ? profileKeyData
                : (profileKeyData.public_key || profileKeyData.publicKey);
            if (!accountPublicKey) throw new Error('Не найден публичный ключ Seed v2 аккаунта.');

            const browserSecret = nacl.box.open(
                b64ToU8(result.encrypted_account_secret),
                b64ToU8(result.account_secret_nonce),
                b64ToU8(accountPublicKey),
                qrPair.secretKey
            );
            if (!browserSecret || browserSecret.length !== nacl.box.secretKeyLength) {
                throw new Error('Не удалось расшифровать Seed v2 этим браузером. Создайте новый QR-код.');
            }

            try {
                const devicePublicKey = u8ToB64(browserDevicePair.publicKey);
                const seedChallenge = await requestJson('/setup-keys/challenge', {
                    method: 'POST',
                    body: JSON.stringify({ public_key: accountPublicKey }),
                });
                const proof = nacl.box.open(
                    b64ToU8(seedChallenge.encrypted_challenge),
                    b64ToU8(seedChallenge.nonce),
                    b64ToU8(seedChallenge.server_public_key),
                    browserSecret
                );
                if (!proof) {
                    throw new Error('Seed v2 не прошёл проверку владения аккаунтом.');
                }

                await requestJson('/setup-keys/verify', {
                    method: 'POST',
                    body: JSON.stringify({
                        public_key: accountPublicKey,
                        challenge_response: u8ToB64(proof),
                    }),
                });

                const backupNonce = nacl.randomBytes(nacl.secretbox.nonceLength);
                const encryptedBackup = nacl.secretbox(browserDevicePair.secretKey, backupNonce, browserSecret);
                if (!encryptedBackup) {
                    throw new Error('Не удалось создать резервную копию ключа браузера.');
                }

                await storeDevicePrivateKey(userId, browserDeviceId, browserDevicePair.secretKey, devicePublicKey);
                await requestJson('/messenger/devices', {
                    method: 'POST',
                    body: JSON.stringify({
                        device_id: browserDeviceId,
                        device_name: 'DAODES DESChat · Browser',
                        public_key: devicePublicKey,
                        encrypted_private_key: u8ToB64(encryptedBackup),
                        nonce: u8ToB64(backupNonce),
                    }),
                });

                localStorage.setItem(`messengerDeviceId_${userId}`, browserDeviceId);
                browserDevicePair.secretKey.fill(0);
                proof.fill(0);
            } finally {
                browserSecret.fill(0);
            }
        };

        const createQrLogin = async () => {
            stopQrPolling();
            createButton.disabled = true;
            if (refreshButton) refreshButton.disabled = true;
            if (qrStatus) qrStatus.textContent = 'Создаём защищённый запрос…';
            panel.hidden = false;
            panel.style.display = 'flex';
            let qrPair = null;
            let browserDevicePair = null;
            try {
                qrPair = nacl.box.keyPair();
                browserDevicePair = nacl.box.keyPair();
                const browserDeviceId = crypto.randomUUID();
                const challenge = await requestJson('/login/qr', {
                    method: 'POST',
                    body: JSON.stringify({
                        remember: true,
                        browser_public_key: u8ToB64(qrPair.publicKey),
                        browser_device_id: browserDeviceId,
                    }),
                });
                const qrUrl = `https://daodes.space/login/qr/${challenge.challenge_id}`;
                await QRCode.toCanvas(canvas, qrUrl, { width: 240, margin: 2, errorCorrectionLevel: 'M' });
                if (qrStatus) qrStatus.textContent = 'Отсканируйте код в DESChat. После подтверждения браузер получит отдельный ключ устройства. Код действует 2 минуты.';
                polling = true;
                let enrolled = false;
                const checkStatus = async () => {
                    if (!polling) return;
                    try {
                        const state = await requestJson(`/login/qr/${challenge.challenge_id}/status`, { headers: { 'X-QR-Browser-Key': challenge.browser_key } });
                        if (state.status === 'approved' || (state.status === 'consumed' && !enrolled)) {
                            if (qrStatus) qrStatus.textContent = 'Подтверждение получено. Регистрируем защищённое устройство…';
                            const result = await requestJson(`/login/qr/${challenge.challenge_id}/complete`, {
                                method: 'POST',
                                headers: { 'X-QR-Browser-Key': challenge.browser_key },
                                body: JSON.stringify({}),
                            });
                            await enrollQrBrowserDevice(result, browserDeviceId, qrPair, browserDevicePair);
                            await requestJson('/login/qr/' + encodeURIComponent(challenge.challenge_id) + '/transfer/ack', {
                                method: 'POST',
                                headers: { 'X-QR-Browser-Key': challenge.browser_key },
                                body: JSON.stringify({}),
                            });
                            enrolled = true;
                            stopQrPolling();
                            qrPair.secretKey.fill(0);
                            if (qrStatus) qrStatus.textContent = 'Браузер зарегистрирован. Перенаправляем…';
                            window.location.assign(result.redirect || '/');
                            return;
                        }
                        if (state.status === 'expired') {
                            stopQrPolling();
                            if (qrStatus) qrStatus.textContent = 'Срок действия QR-кода истёк. Нажмите «Обновить QR».';
                            return;
                        }
                        pollTimer = window.setTimeout(checkStatus, 1500);
                    } catch (error) {
                        if (qrStatus) qrStatus.textContent = error.message || 'Не удалось завершить подключение. Повторяем попытку…';
                        pollTimer = window.setTimeout(checkStatus, 2000);
                    }
                };
                pollTimer = window.setTimeout(checkStatus, 1000);
            } catch (error) {
                qrPair?.secretKey.fill(0);
                browserDevicePair?.secretKey.fill(0);
                if (qrStatus) qrStatus.textContent = error.message || 'Не удалось создать QR-код.';
            } finally {
                createButton.disabled = false;
                if (refreshButton) refreshButton.disabled = false;
            }
        };
        createButton?.addEventListener('click', createQrLogin);
        refreshButton?.addEventListener('click', createQrLogin);
        window.addEventListener('pagehide', stopQrPolling, { once: true });
    }

    // Authorized browser -> fresh DESChat phone pairing.
    const pairingRoot = root.querySelector('[data-device-pairing]');
    if (pairingRoot) {
        const createButton = pairingRoot.querySelector('[data-pairing-create]');
        const panel = pairingRoot.querySelector('[data-pairing-panel]');
        const canvas = pairingRoot.querySelector('[data-pairing-canvas]');
        const pairingStatus = pairingRoot.querySelector('[data-pairing-status]');
        const deviceLabel = pairingRoot.querySelector('[data-pairing-device]');
        const codeLabel = pairingRoot.querySelector('[data-pairing-code]');
        const approveButton = pairingRoot.querySelector('[data-pairing-approve]');
        const words = [
            'абрикос','аврора','адрес','аккорд','алмаз','альфа','апрель','аромат',
            'бабочка','баланс','банан','берег','билет','бирюза','бобр','бриз',
            'вагон','ветер','вишня','вокзал','волна','ворон','восход','выбор',
            'газета','галактика','гвоздика','геометрия','гитара','глобус','голубь','город',
            'дельфин','дерево','дождь','дорога','дракон','дружба','дуб','дым',
            'ежевика','единство','ель','жемчуг','журнал','завтра','закат','звезда',
            'игра','изумруд','июнь','йогурт','кактус','камень','капля','картина',
            'касание','кедр','клен','книга','комета','корабль','космос','кристалл',
        ];
        let pollTimer = null;
        let activeChallenge = null;
        let activeTranscriptHash = null;
        let activeCode = null;
        let polling = false;

        const stopPairingPoll = () => {
            if (pollTimer) window.clearTimeout(pollTimer);
            pollTimer = null;
            polling = false;
        };

        const pairingCode = state => {
            const device = state.device || {};
            const transcript = [
                'DAODES-DESCHAT-PAIRING-V1',
                state.origin,
                state.challenge_id,
                state.authorized_device.device_id,
                state.authorized_device.device_name,
                state.authorized_device.device_public_key,
                state.join_nonce,
                device.device_id,
                device.device_name,
                device.device_public_key,
                device.client_nonce,
            ].join('\n');
            const digest = nacl.hash(new TextEncoder().encode(transcript));
            return Array.from(digest.slice(0, 6), byte => words[byte & 63]).join(' · ');
        };

        const shareNewPhoneKeys = async device => {
            const deviceContext = await ensureCurrentDevice({ userId, csrfToken }, nacl);
            const failures = [];
            let chatsTransferred = 0;
            let storiesTransferred = 0;
            let channelStoriesTransferred = 0;
            try {
                const deviceHeaders = { 'X-DAODES-DEVICE-ID': deviceContext.deviceId };
                const deviceList = await requestJson('/messenger/devices', { headers: deviceHeaders });
                const target = (deviceList.devices || []).find(item =>
                    item.device_uuid === device.device_id && !item.revoked_at
                );
                if (!target) throw new Error('Новое устройство не найдено в списке активных устройств.');
                if (target.public_key !== device.device_public_key) {
                    throw new Error('Публичный ключ нового устройства изменился после подтверждения. Передачу ключей остановили.');
                }
                const targetPublicKey = b64ToU8(target.public_key || '');
                if (targetPublicKey.length !== nacl.box.publicKeyLength) {
                    throw new Error('Публичный ключ нового устройства имеет неверный формат.');
                }

                const shareable = await requestJson('/messenger/devices/shareable-chats', { headers: deviceHeaders });
                const chats = Array.isArray(shareable.chats) ? shareable.chats : [];
                for (const chat of chats) {
                    try {
                        const keyData = await requestJson('/chats/' + chat.id + '/my-key', { headers: deviceHeaders });
                        const envelopes = Array.isArray(keyData.key_epochs) && keyData.key_epochs.length
                            ? keyData.key_epochs
                            : [{
                                key_epoch: keyData.key_epoch || 1,
                                encrypted_key: keyData.encrypted_key,
                                nonce: keyData.nonce,
                                initiator_public_key: keyData.initiator_public_key,
                                key_scope: keyData.key_scope,
                            }];
                        const encryptedDeviceKeys = [];
                        for (const envelope of envelopes) {
                            const scope = envelope.key_scope || keyData.key_scope;
                            // Account-wrapped epochs are already decryptable on the
                            // new phone with its locally entered Seed v2 secret.
                            if (scope === 'account') continue;
                            if (scope !== 'device') throw new Error('Неизвестная область ключа чата.');
                            const chatKey = nacl.box.open(
                                b64ToU8(envelope.encrypted_key),
                                b64ToU8(envelope.nonce),
                                b64ToU8(envelope.initiator_public_key),
                                deviceContext.devicePrivateKey
                            );
                            if (!chatKey) throw new Error('Не удалось открыть ключ чата на авторизованном браузере.');
                            try {
                                const nonce = nacl.randomBytes(nacl.box.nonceLength);
                                const encrypted = nacl.box(chatKey, nonce, targetPublicKey, deviceContext.devicePrivateKey);
                                if (!encrypted) throw new Error('Не удалось зашифровать ключ для нового телефона.');
                                encryptedDeviceKeys.push({
                                    key_epoch: Number(envelope.key_epoch || 1),
                                    encrypted_key: u8ToB64(encrypted),
                                    nonce: u8ToB64(nonce),
                                });
                            } finally {
                                chatKey.fill(0);
                            }
                        }
                        if (encryptedDeviceKeys.length) {
                            await requestJson('/messenger/devices/' + target.id + '/chat-keys', {
                                method: 'POST',
                                headers: deviceHeaders,
                                body: JSON.stringify({ chat_id: Number(chat.id), encrypted_device_keys: encryptedDeviceKeys }),
                            });
                        }
                        chatsTransferred++;
                    } catch (error) {
                        failures.push('Чат ' + (chat.name || chat.id) + ': ' + (error.message || 'ошибка передачи'));
                    }
                }

                const shareStory = async (keyUrl, shareUrl) => {
                    const envelope = await requestJson(keyUrl, { headers: deviceHeaders });
                    const storyKey = nacl.box.open(
                        b64ToU8(envelope.encrypted_key),
                        b64ToU8(envelope.nonce),
                        b64ToU8(envelope.sender_public_key),
                        deviceContext.devicePrivateKey
                    );
                    if (!storyKey) throw new Error('Не удалось открыть ключ истории.');
                    try {
                        const nonce = nacl.randomBytes(nacl.box.nonceLength);
                        const encrypted = nacl.box(storyKey, nonce, targetPublicKey, deviceContext.devicePrivateKey);
                        if (!encrypted) throw new Error('Не удалось зашифровать ключ истории.');
                        await requestJson(shareUrl, {
                            method: 'POST',
                            headers: deviceHeaders,
                            body: JSON.stringify({
                                recipient_device_uuid: device.device_id,
                                encrypted_key: u8ToB64(encrypted),
                                nonce: u8ToB64(nonce),
                            }),
                        });
                    } finally {
                        storyKey.fill(0);
                    }
                };

                const stories = await requestJson('/api/messenger/v1/stories', { headers: deviceHeaders });
                for (const story of (Array.isArray(stories) ? stories : [])) {
                    try {
                        await shareStory(
                            '/api/messenger/v1/stories/' + story.id + '/key',
                            '/api/messenger/v1/stories/' + story.id + '/keys/share'
                        );
                        storiesTransferred++;
                    } catch (error) {
                        failures.push('История ' + story.id + ': ' + (error.message || 'ошибка передачи'));
                    }
                }

                for (const channel of chats.filter(item => item.type === 'channel')) {
                    try {
                        const channelStories = await requestJson('/api/messenger/v1/chats/' + channel.id + '/stories', { headers: deviceHeaders });
                        for (const story of (Array.isArray(channelStories) ? channelStories : [])) {
                            try {
                                await shareStory(
                                    '/api/messenger/v1/chats/' + channel.id + '/stories/' + story.id + '/key',
                                    '/api/messenger/v1/chats/' + channel.id + '/stories/' + story.id + '/keys/share'
                                );
                                channelStoriesTransferred++;
                            } catch (error) {
                                failures.push('История канала ' + channel.id + '/' + story.id + ': ' + (error.message || 'ошибка передачи'));
                            }
                        }
                    } catch (error) {
                        failures.push('Канал ' + (channel.name || channel.id) + ': ' + (error.message || 'ошибка передачи'));
                    }
                }

                return { chatsTransferred, storiesTransferred, channelStoriesTransferred, failures };
            } finally {
                deviceContext.devicePrivateKey.fill(0);
            }
        };

        const createPairing = async () => {
            stopPairingPoll();
            createButton.disabled = true;
            approveButton.disabled = true;
            activeChallenge = activeTranscriptHash = activeCode = null;
            panel.hidden = false;
            panel.style.display = 'flex';
            if (pairingStatus) pairingStatus.textContent = 'Проверяем текущее устройство и создаём запрос…';
            if (codeLabel) codeLabel.textContent = '';
            if (deviceLabel) deviceLabel.textContent = '';

            try {
                const current = await ensureCurrentDevice({ userId, csrfToken }, nacl);
                const created = await requestJson('/messenger/device-pairings', {
                    method: 'POST',
                    body: JSON.stringify({
                        device_id: current.deviceId,
                        device_public_key: u8ToB64(current.devicePublicKey),
                    }),
                });
                activeChallenge = created.challenge_id;
                await QRCode.toCanvas(canvas, created.qr_payload, {
                    width: 240,
                    margin: 2,
                    errorCorrectionLevel: 'M',
                });
                if (pairingStatus) pairingStatus.textContent = 'Отсканируйте QR новым телефоном. Код действует 2 минуты.';
                polling = true;

                const poll = async () => {
                    if (!polling || !activeChallenge) return;
                    try {
                        const state = await requestJson('/messenger/device-pairings/' + encodeURIComponent(activeChallenge));
                        if (state.status === 'joined' || state.status === 'approved') {
                            activeTranscriptHash = state.transcript_hash;
                            activeCode = pairingCode(state);
                            if (deviceLabel) {
                                deviceLabel.textContent = (state.device.device_name || 'Новое устройство') + ' · ' + state.device.device_id;
                            }
                            if (codeLabel) codeLabel.textContent = activeCode;
                            if (state.status === 'joined') {
                                approveButton.disabled = false;
                                if (pairingStatus) pairingStatus.textContent = 'Новое устройство ожидает подтверждения. Сверьте шесть слов на обоих экранах.';
                            } else {
                                approveButton.disabled = true;
                                if (pairingStatus) pairingStatus.textContent = 'Подключение подтверждено. Завершите Seed v2 настройку на новом телефоне.';
                            }
                        } else if (state.status === 'completed') {
                            stopPairingPoll();
                            approveButton.disabled = true;
                            if (pairingStatus) pairingStatus.textContent = 'Устройство добавлено. Передаём ключи доступных чатов и историй…';
                            try {
                                const result = await shareNewPhoneKeys(state.device);
                                if (pairingStatus) {
                                    pairingStatus.textContent = result.failures.length
                                        ? 'Устройство добавлено. Передано чатов: ' + result.chatsTransferred
                                            + ', историй: ' + result.storiesTransferred
                                            + ', историй каналов: ' + result.channelStoriesTransferred
                                            + '. Требуют проверки: ' + result.failures.join(' | ')
                                        : 'Готово: устройство добавлено; переданы ключи ' + result.chatsTransferred
                                            + ' чатов, ' + result.storiesTransferred + ' историй и '
                                            + result.channelStoriesTransferred + ' историй каналов. Обновите список чатов на новом телефоне.';
                                }
                            } catch (error) {
                                if (pairingStatus) pairingStatus.textContent = 'Устройство добавлено, но автоматическая передача ключей не завершилась: '
                                    + (error.message || 'ошибка').toString()
                                    + '. Обновите страницу и используйте «Передать ключи чатов».';
                            }
                            return;
                        } else if (state.status === 'expired' || state.status === 'cancelled') {
                            stopPairingPoll();
                            approveButton.disabled = true;
                            if (pairingStatus) pairingStatus.textContent = 'QR-запрос истёк или отменён. Создайте новый.';
                            return;
                        } else if (pairingStatus) {
                            pairingStatus.textContent = 'Ожидаем сканирования новым устройством…';
                        }
                    } catch (error) {
                        if (pairingStatus) pairingStatus.textContent = error.message || 'Ошибка проверки запроса. Повторяем…';
                    }
                    pollTimer = window.setTimeout(poll, 1500);
                };
                pollTimer = window.setTimeout(poll, 900);
            } catch (error) {
                stopPairingPoll();
                if (pairingStatus) pairingStatus.textContent = error.message || 'Не удалось создать QR-подключение.';
            } finally {
                createButton.disabled = false;
            }
        };

        approveButton?.addEventListener('click', async () => {
            if (!activeChallenge || !activeTranscriptHash || !activeCode) return;
            approveButton.disabled = true;
            try {
                await requestJson('/messenger/device-pairings/' + encodeURIComponent(activeChallenge) + '/approve', {
                    method: 'POST',
                    body: JSON.stringify({ transcript_hash: activeTranscriptHash }),
                });
                if (pairingStatus) pairingStatus.textContent = 'Подтверждено. Новый телефон может завершить локальную проверку Seed v2.';
            } catch (error) {
                approveButton.disabled = false;
                if (pairingStatus) pairingStatus.textContent = error.message || 'Не удалось подтвердить устройство.';
            }
        });

        createButton?.addEventListener('click', createPairing);
        window.addEventListener('pagehide', stopPairingPoll, { once: true });
    }

    const rotateChatKeys = async (chatId, deviceContext) => {
        const deviceHeaders = { 'X-DAODES-DEVICE-ID': deviceContext.deviceId };
        const keyData = await requestJson(`/chats/${chatId}/my-key`, { headers: deviceHeaders });
        const context = await requestJson(`/chats/${chatId}/keys/rotation-context`, { headers: deviceHeaders });
        const currentEpoch = Number(context.current_epoch || 1);

        if (Number(keyData.key_epoch || 1) !== currentEpoch) {
            throw new Error(`Чат #${chatId}: версия ключа изменилась во время подготовки.`);
        }

        const envelopes = Array.isArray(keyData.key_epochs) && keyData.key_epochs.length
            ? keyData.key_epochs
            : [{
                key_epoch: keyData.key_epoch || 1,
                encrypted_key: keyData.encrypted_key,
                nonce: keyData.nonce,
                initiator_public_key: keyData.initiator_public_key,
            }];
        const currentEnvelope = envelopes.find(item => Number(item.key_epoch || 1) === currentEpoch);
        if (!currentEnvelope) {
            throw new Error(`Чат #${chatId}: на этом устройстве нет текущего ключа.`);
        }

        if (keyData.key_scope !== 'device') {
            throw new Error('Этот чат использует устаревший формат ключей. После перехода на Seed v2 старые чаты не поддерживаются.');
        }

        const currentChatKey = nacl.box.open(
            b64ToU8(currentEnvelope.encrypted_key),
            b64ToU8(currentEnvelope.nonce),
            b64ToU8(currentEnvelope.initiator_public_key),
            deviceContext.devicePrivateKey
        );
        if (!currentChatKey) throw new Error(`Чат #${chatId}: не удалось открыть текущий ключ.`);

        const newChatKey = nacl.randomBytes(nacl.secretbox.keyLength);
        const encryptedDeviceKeys = context.devices.map(device => {
            const recipientPublicKey = b64ToU8(device.public_key);
            if (recipientPublicKey.length !== nacl.box.publicKeyLength) {
                throw new Error(`Чат #${chatId}: некорректный публичный ключ устройства #${device.id}.`);
            }
            const nonce = nacl.randomBytes(nacl.box.nonceLength);
            const encrypted = nacl.box(newChatKey, nonce, recipientPublicKey, deviceContext.devicePrivateKey);
            return {
                device_id: device.id,
                encrypted_key: u8ToB64(encrypted),
                nonce: u8ToB64(nonce),
            };
        });

        await requestJson(`/chats/${chatId}/keys/rotate`, {
            method: 'POST',
            headers: deviceHeaders,
            body: JSON.stringify({
                expected_epoch: currentEpoch,
                encrypted_device_keys: encryptedDeviceKeys,
            }),
        });
    };

    const refreshPendingRotations = async () => {
        if (!pendingButton) return [];
        const data = await requestJson('/messenger/devices/rotation-pending');
        const chats = Array.isArray(data.chats) ? data.chats : [];
        pendingButton.hidden = chats.length === 0;
        pendingButton.textContent = chats.length
            ? `Завершить ротацию ключей (${chats.length})`
            : 'Завершить ротацию ключей чатов';
        return chats;
    };

    pendingButton?.addEventListener('click', async () => {
        pendingButton.disabled = true;
        try {
            const deviceContext = await ensureCurrentDevice({ userId, csrfToken }, nacl);
            const pendingChats = await refreshPendingRotations();
            const failedChats = [];

            for (let index = 0; index < pendingChats.length; index++) {
                const chat = pendingChats[index];
                if (status) status.textContent = `Восстанавливаем чат «${chat.name || chat.id}» (${index + 1}/${pendingChats.length})…`;
                try {
                    await rotateChatKeys(Number(chat.id), deviceContext);
                } catch (error) {
                    console.error(`Chat key rotation failed for chat ${chat.id}:`, error);
                    failedChats.push(Number(chat.id));
                }
            }

            const remaining = await refreshPendingRotations();
            if (status) {
                status.textContent = failedChats.length
                    ? `Не удалось обновить чаты: ${failedChats.join(', ')}. Отправка в них остаётся заблокированной.`
                    : (remaining.length
                        ? `Остались чаты, требующие ротации: ${remaining.map(chat => chat.id).join(', ')}.`
                        : 'Ротация завершена. Отправка сообщений снова доступна.');
            }
        } catch (error) {
            if (status) status.textContent = error.message || 'Не удалось завершить ротацию ключей.';
        } finally {
            pendingButton.disabled = false;
        }
    });

    root.querySelectorAll('[data-share-device]').forEach(button => {
        const targetDeviceId = Number(button.dataset.shareDevice);
        const targetUuid = button.dataset.deviceUuid;
        if (targetUuid === currentDeviceId) {
            button.hidden = true;
            return;
        }

        button.addEventListener('click', async () => {
            if (!window.confirm(`Передать зашифрованные ключи чатов и историй на устройство «${button.dataset.deviceName || 'DAODES Web'}»? Открытые ключи чатов останутся только в памяти этого браузера.`)) return;

            button.disabled = true;
            let deviceContext = null;
            let accountPrivateKey = null;
            let transferred = 0;
            const failures = [];
            try {
                deviceContext = await ensureCurrentDevice({ userId, csrfToken }, nacl);
                const targetPublicKey = b64ToU8(button.dataset.devicePublicKey || '');
                if (targetPublicKey.length !== nacl.box.publicKeyLength) {
                    throw new Error('Публичный ключ целевого устройства некорректен.');
                }

                const deviceHeaders = { 'X-DAODES-DEVICE-ID': deviceContext.deviceId };
                const chatData = await requestJson('/messenger/devices/shareable-chats', { headers: deviceHeaders });
                const chats = Array.isArray(chatData.chats) ? chatData.chats : [];
                if (!chats.length) throw new Error('На этом устройстве нет доступных ключей чатов для передачи.');

                for (let index = 0; index < chats.length; index++) {
                    const chat = chats[index];
                    if (status) status.textContent = `Передаём ключи чата «${chat.name || chat.id}» (${index + 1}/${chats.length})…`;
                    try {
                        const keyData = await requestJson(`/chats/${chat.id}/my-key`, { headers: deviceHeaders });
                        const envelopes = Array.isArray(keyData.key_epochs) && keyData.key_epochs.length
                            ? keyData.key_epochs
                            : [{
                                key_epoch: keyData.key_epoch || 1,
                                encrypted_key: keyData.encrypted_key,
                                nonce: keyData.nonce,
                                initiator_public_key: keyData.initiator_public_key,
                                key_scope: keyData.key_scope,
                            }];

                        const encryptedDeviceKeys = [];
                        for (const envelope of envelopes) {
                            const scope = envelope.key_scope || keyData.key_scope;
                            let recipientPrivateKey = deviceContext.devicePrivateKey;
                            if (scope === 'account') {
                                accountPrivateKey ||= await unlockAccountPrivateKey({ userId, csrfToken }, nacl);
                                recipientPrivateKey = accountPrivateKey;
                            }

                            const chatKey = nacl.box.open(
                                b64ToU8(envelope.encrypted_key),
                                b64ToU8(envelope.nonce),
                                b64ToU8(envelope.initiator_public_key),
                                recipientPrivateKey
                            );
                            if (!chatKey) throw new Error(`Не удалось расшифровать ключ эпохи ${envelope.key_epoch || 1}.`);

                            const nonce = nacl.randomBytes(nacl.box.nonceLength);
                            const encrypted = nacl.box(chatKey, nonce, targetPublicKey, deviceContext.devicePrivateKey);
                            chatKey.fill(0);
                            if (!encrypted) throw new Error('Не удалось зашифровать ключ для целевого устройства.');

                            encryptedDeviceKeys.push({
                                key_epoch: Number(envelope.key_epoch || 1),
                                encrypted_key: u8ToB64(encrypted),
                                nonce: u8ToB64(nonce),
                            });
                        }

                        if (!encryptedDeviceKeys.length) throw new Error('Сервер не вернул ключи этого чата.');
                        await requestJson(`/messenger/devices/${targetDeviceId}/chat-keys`, {
                            method: 'POST',
                            headers: deviceHeaders,
                            body: JSON.stringify({ chat_id: Number(chat.id), encrypted_device_keys: encryptedDeviceKeys }),
                        });
                        transferred++;
                    } catch (error) {
                        console.error(`Key sharing failed for chat ${chat.id}:`, error);
                        failures.push(`${chat.name || chat.id}: ${error.message}`);
                    }
                }

                let storiesTransferred = 0;
                let channelStoriesTransferred = 0;
                const shareStoryEnvelope = async (keyUrl, shareUrl) => {
                    const envelope = await requestJson(keyUrl, { headers: deviceHeaders });
                    const storyKey = nacl.box.open(
                        b64ToU8(envelope.encrypted_key),
                        b64ToU8(envelope.nonce),
                        b64ToU8(envelope.sender_public_key),
                        deviceContext.devicePrivateKey
                    );
                    if (!storyKey) throw new Error('Не удалось расшифровать ключ истории.');
                    try {
                        const nonce = nacl.randomBytes(nacl.box.nonceLength);
                        const encrypted = nacl.box(storyKey, nonce, targetPublicKey, deviceContext.devicePrivateKey);
                        if (!encrypted) throw new Error('Не удалось зашифровать ключ истории для нового устройства.');
                        await requestJson(shareUrl, {
                            method: 'POST',
                            headers: deviceHeaders,
                            body: JSON.stringify({
                                recipient_device_uuid: targetUuid,
                                encrypted_key: u8ToB64(encrypted),
                                nonce: u8ToB64(nonce),
                            }),
                        });
                    } finally {
                        storyKey.fill(0);
                    }
                };

                const stories = await requestJson('/api/messenger/v1/stories', { headers: deviceHeaders });
                for (const story of (Array.isArray(stories) ? stories : [])) {
                    try {
                        await shareStoryEnvelope(`/api/messenger/v1/stories/${story.id}/key`, `/api/messenger/v1/stories/${story.id}/keys/share`);
                        storiesTransferred++;
                    } catch (error) {
                        failures.push(`История ${story.id}: ${error.message}`);
                    }
                }

                for (const channel of chats.filter(chat => chat.type === 'channel')) {
                    try {
                        const channelStories = await requestJson(`/api/messenger/v1/chats/${channel.id}/stories`, { headers: deviceHeaders });
                        for (const story of (Array.isArray(channelStories) ? channelStories : [])) {
                            try {
                                await shareStoryEnvelope(
                                    `/api/messenger/v1/chats/${channel.id}/stories/${story.id}/key`,
                                    `/api/messenger/v1/chats/${channel.id}/stories/${story.id}/keys/share`
                                );
                                channelStoriesTransferred++;
                            } catch (error) {
                                failures.push(`История канала ${channel.id}/${story.id}: ${error.message}`);
                            }
                        }
                    } catch (error) {
                        failures.push(`Канал ${channel.name || channel.id}: ${error.message}`);
                    }
                }

                if (status) {
                    status.textContent = failures.length
                        ? `Передано чатов: ${transferred}, историй: ${storiesTransferred}, историй каналов: ${channelStoriesTransferred}. Ошибки: ${failures.join(' | ')}`
                        : `Готово: ключи ${transferred} чатов, ${storiesTransferred} историй и ${channelStoriesTransferred} историй каналов переданы. На целевом устройстве обновите списки.`;
                }
            } catch (error) {
                if (status) status.textContent = error.message || 'Не удалось передать ключи чатов.';
            } finally {
                accountPrivateKey?.fill(0);
                if (deviceContext?.devicePrivateKey) deviceContext.devicePrivateKey.fill(0);
                button.disabled = false;
            }
        });
    });

    refreshPendingRotations().catch(error => {
        console.error('Unable to load pending chat key rotations:', error);
    });

    root.querySelectorAll('[data-revoke-device]').forEach(button => {
        const deviceId = Number(button.dataset.revokeDevice);
        const deviceUuid = button.dataset.deviceUuid;
        const isCurrent = deviceUuid === currentDeviceId;

        if (isCurrent) {
            button.textContent = 'Отозвать это устройство';
            button.classList.add('is-current-device');
        }

        button.addEventListener('click', async () => {
            const deviceName = button.dataset.deviceName || 'устройство';
            const warning = isCurrent
                ? `Отозвать текущее устройство «${deviceName}»? После отзыва другой зарегистрированный браузер должен будет обновить ключи чатов. Продолжить?`
                : `Отозвать «${deviceName}»? Все чаты, в которых участвовало устройство, временно заблокируют отправку до обновления ключей. Уже полученные устройством старые ключи отозвать невозможно. Продолжить?`;
            if (!window.confirm(warning)) return;

            button.disabled = true;
            if (status) status.textContent = 'Подготавливаем безопасный отзыв устройства…';

            try {
                // Capture the active browser key before the target device is revoked.
                const currentDevice = isCurrent
                    ? null
                    : await ensureCurrentDevice({ userId, csrfToken }, nacl);

                await verifyAccountKeyPossession({ userId, csrfToken }, nacl);
                const data = await requestJson(`/messenger/devices/${deviceId}`, {
                    method: 'DELETE',
                });

                if (isCurrent) {
                    localStorage.removeItem(`messengerDeviceId_${userId}`);
                    await refreshPendingRotations();
                    if (status) {
                        status.textContent = 'Текущее устройство отозвано. Откройте страницу устройств на другом зарегистрированном браузере и завершите ротацию ключей.';
                    }
                    button.textContent = 'Отозвано';
                    return;
                }

                const affectedChatIds = Array.isArray(data.affected_chat_ids)
                    ? data.affected_chat_ids.map(Number)
                    : [];
                const failedChats = [];

                for (const chatId of affectedChatIds) {
                    if (status) {
                        status.textContent = `Обновляем ключи чата ${chatId}… (${affectedChatIds.indexOf(chatId) + 1}/${affectedChatIds.length})`;
                    }
                    try {
                        await rotateChatKeys(chatId, currentDevice);
                    } catch (error) {
                        console.error(`Chat key rotation failed for chat ${chatId}:`, error);
                        failedChats.push(chatId);
                    }
                }

                await refreshPendingRotations();
                if (failedChats.length) {
                    if (status) {
                        status.textContent = `Устройство отозвано. Не удалось обновить ключи чатов: ${failedChats.join(', ')}. Отправка в них заблокирована до успешной ротации.`;
                    }
                } else {
                    if (status) {
                        status.textContent = affectedChatIds.length
                            ? `Устройство отозвано. Ключи обновлены в ${affectedChatIds.length} чатах; старые ключи сохранены только для чтения истории.`
                            : 'Устройство отозвано. Затронутых чатов нет.';
                    }
                }

                button.textContent = 'Отозвано';
            } catch (error) {
                if (status) status.textContent = error.message || 'Не удалось отозвать устройство.';
                button.disabled = false;
            }
        });
    });
}
