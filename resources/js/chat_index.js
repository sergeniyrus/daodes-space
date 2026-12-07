import { initChatStories } from './chat/stories.js';

import nacl from 'tweetnacl';
import { ensureCurrentDevice } from './chat/device-keys.js';

const onMessengerPageMounted = callback => {
    document.addEventListener('messenger:page-mounted', callback);
    if (document.readyState !== 'complete') {
        document.addEventListener('DOMContentLoaded', callback, { once: true });
    }
};

(function () {
    // === Base64 ⇄ Uint8Array ===
    function b64ToU8(b64) {
        return Uint8Array.from(atob(b64), (c) => c.charCodeAt(0));
    }
    function u8ToB64(u8) {
        return btoa(String.fromCharCode(...u8));
    }

    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    // === Проверяем приватный ключ ===
    let privKey = localStorage.getItem("userPrivateKey");

    if (!privKey) {
        console.log("🔑 Нет приватного ключа — генерируем новый");

        const pair = nacl.box.keyPair();
        privKey = u8ToB64(pair.secretKey);
        const pubKey = u8ToB64(pair.publicKey);

        localStorage.setItem("userPrivateKey", privKey);

        fetch("/profile/set-public-key", {
            method: "POST",
            credentials: "include",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": csrf,
            },
            body: JSON.stringify({ public_key: pubKey }),
        });

        return;
    }

    // === Проверяем публичный ключ на сервере ===
    fetch("/profile/has-public-key", {
        method: "GET",
        credentials: "include",
        headers: { Accept: "application/json" },
    })
        .then((r) => r.json())
        .then((data) => {
            if (data.has_public_key) {
                console.log("🟢 Публичный ключ уже есть на сервере");
                return;
            }

            console.log(
                "🔴 Сервер не имеет публичного ключа — восстанавливаем",
            );

            const secret = b64ToU8(privKey);

            if (secret.length !== 32) {
                console.error("❌ Приватный ключ повреждён. Удаляю…");
                localStorage.removeItem("userPrivateKey");
                return;
            }

            const pair = nacl.box.keyPair.fromSecretKey(secret);
            const pubKey = u8ToB64(pair.publicKey);

            fetch("/profile/set-public-key", {
                method: "POST",
                credentials: "include",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": csrf,
                },
                body: JSON.stringify({ public_key: pubKey }),
            }).then((res) => {
                if (res.ok) {
                    console.log(
                        "🟢 Публичный ключ успешно восстановлен и сохранён",
                    );
                } else {
                    console.error("❌ Ошибка при сохранении:", res.status);
                }
            });
        })
        .catch((err) => console.error("🚨 Ошибка запроса:", err));
})();


// Создание «Избранного»: ключ чата генерируется и шифруется только в браузере.
onMessengerPageMounted(() => {
    const button = document.getElementById('openSavedMessages');
    if (!button) return;

    const toBytes = value => Uint8Array.from(atob(value), char => char.charCodeAt(0));
    const toBase64 = value => btoa(String.fromCharCode(...value));

    button.addEventListener('click', async () => {
        const userId = Number(button.dataset.userId);
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        const currentDeviceId = localStorage.getItem(`messengerDeviceId_${userId}`);

        if (!currentDeviceId || !csrf) {
            window.alert('Не найден ключ шифрования. Сначала настройте ключи устройства.');
            window.location.href = '/setup-keys?new_device=1';
            return;
        }

        button.disabled = true;
        const originalText = button.textContent;

        try {
            const deviceContext = await ensureCurrentDevice({ userId, csrfToken: csrf }, nacl);
            const deviceResponse = await fetch('/messenger/devices', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            });
            const deviceData = await deviceResponse.json();
            if (!deviceResponse.ok) throw new Error(deviceData.message || 'Не удалось получить список устройств');

            const activeDevices = (deviceData.devices || []).filter(device => !device.revoked_at);
            if (!activeDevices.length) throw new Error('Нет зарегистрированных устройств аккаунта');

            const chatKey = nacl.randomBytes(nacl.secretbox.keyLength);
            const encryptedDeviceKeys = activeDevices.map(device => {
                const nonce = nacl.randomBytes(nacl.box.nonceLength);
                const encryptedKey = nacl.box(chatKey, nonce, toBytes(device.public_key), deviceContext.devicePrivateKey);
                if (!encryptedKey) throw new Error('Не удалось зашифровать ключ для устройства');
                return {
                    device_id: device.id,
                    encrypted_key: toBase64(encryptedKey),
                    nonce: toBase64(nonce),
                };
            });

            const response = await fetch('/chats/saved', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-DAODES-DEVICE-ID': deviceContext.deviceId,
                    Accept: 'application/json',
                },
                body: JSON.stringify({ encrypted_device_keys: encryptedDeviceKeys }),
            });

            const data = await response.json();
            if (!response.ok || data.status !== 'success' || !data.redirect_url) {
                throw new Error(data.message || 'Не удалось открыть Избранное');
            }

            window.location.href = data.redirect_url;
        } catch (error) {
            console.error('[SavedMessages] Open failed:', error);
            window.alert(error.message || 'Не удалось открыть Избранное');
            button.disabled = false;
            button.textContent = originalText;
        }
    });
});


onMessengerPageMounted(() => {
    const storiesBar = document.getElementById('chatStoriesBar');
    if (!storiesBar) return;

    initChatStories({
        userId: Number(storiesBar.dataset.userId),
        csrfToken: storiesBar.dataset.csrf,
        labels: {
            myStory: storiesBar.dataset.labelMyStory,
            views: storiesBar.dataset.labelStoryViews,
            delete: storiesBar.dataset.labelStoryDelete,
            empty: storiesBar.dataset.labelStoriesEmpty,
            uploadError: storiesBar.dataset.labelStoryUploadError,
        },
    });
});


// Per-user favorite chat toggle (membership pivot, no message payload access).
onMessengerPageMounted(() => {
    const root = document.querySelector('[data-messenger-root]');
    if (!root || root.dataset.favoriteHandlerReady === '1') return;
    root.dataset.favoriteHandlerReady = '1';
    root.addEventListener('click', async event => {
        const button = event.target.closest('.chat-favorite-toggle');
        if (!button || !root.contains(button)) return;
        event.preventDefault();
        if (button.disabled) return;
        const next = button.dataset.favorite !== '1';
        button.disabled = true;
        try {
            const response = await fetch(`/chats/${encodeURIComponent(button.dataset.chatId)}/favorite`, {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    Accept: 'application/json',
                },
                body: JSON.stringify({ is_favorite: next }),
            });
            const data = await response.json();
            if (!response.ok || data.status !== 'success') throw new Error(data.message || 'Не удалось изменить избранное');
            button.dataset.favorite = data.is_favorite ? '1' : '0';
            button.setAttribute('aria-label', data.is_favorite ? 'Убрать из избранного' : 'Добавить в избранное');
            button.title = data.is_favorite ? 'В избранном' : 'Избранное';
        } catch (error) {
            console.error('[ChatFavorite] Update failed:', error);
            window.alert(error.message || 'Не удалось изменить избранное');
        } finally {
            button.disabled = false;
        }
    });
});


/* Personal chat folders: no encrypted message bodies are accessed. */
onMessengerPageMounted(() => {
    const root = document.querySelector('[data-messenger-root]');
    if (!root || root.dataset.chatFolderHandlersReady === '1') return;
    root.dataset.chatFolderHandlersReady = '1';
    root.addEventListener('click', async event => {
        const button = event.target.closest('[data-create-folder]');
        if (!button || !root.contains(button)) return;
        const name = window.prompt('Название папки (до 40 символов):');
        if (name === null || !name.trim()) return;
        button.disabled = true;
        try {
            const response = await fetch('/chat-folders', {
                method: 'POST', credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    Accept: 'application/json',
                },
                body: JSON.stringify({ name: name.trim() }),
            });
            const data = await response.json();
            if (!response.ok || data.status !== 'success') throw new Error(data.message || 'Не удалось создать папку');
            window.location.reload();
        } catch (error) {
            window.alert(error.message || 'Ошибка создания папки');
            button.disabled = false;
        }
    });
    root.addEventListener('click', async event => {
        const editButton = event.target.closest('[data-edit-folder]');
        const deleteButton = event.target.closest('[data-delete-folder]');
        const button = editButton || deleteButton;
        if (!button || !root.contains(button)) return;

        const folderId = button.dataset.editFolder || button.dataset.deleteFolder;
        const folderName = button.dataset.folderName || '';
        if (deleteButton) {
            if (!window.confirm('Удалить папку «' + folderName + '»? Чаты останутся, но будут перемещены в «Все папки».')) return;
        } else {
            const nextName = window.prompt('Новое название папки:', folderName);
            if (nextName === null || !nextName.trim() || nextName.trim() === folderName) return;
            button.disabled = true;
            try {
                const response = await fetch('/chat-folders/' + encodeURIComponent(folderId), {
                    method: 'PATCH', credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        Accept: 'application/json',
                    },
                    body: JSON.stringify({ name: nextName.trim() }),
                });
                const data = await response.json();
                if (!response.ok || data.status !== 'success') throw new Error(data.message || 'Не удалось переименовать папку');
                window.location.reload();
            } catch (error) {
                window.alert(error.message || 'Ошибка переименования папки');
                button.disabled = false;
            }
            return;
        }

        button.disabled = true;
        try {
            const response = await fetch('/chat-folders/' + encodeURIComponent(folderId), {
                method: 'DELETE', credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    Accept: 'application/json',
                },
            });
            const data = await response.json();
            if (!response.ok || data.status !== 'success') throw new Error(data.message || 'Не удалось удалить папку');
            window.location.reload();
        } catch (error) {
            window.alert(error.message || 'Ошибка удаления папки');
            button.disabled = false;
        }
    });
    root.addEventListener('change', async event => {
        const select = event.target.closest('.chat-folder-select');
        if (!select || !root.contains(select)) return;
        const previous = select.dataset.current || '';
        select.disabled = true;
        try {
            const response = await fetch('/chats/' + encodeURIComponent(select.dataset.chatId) + '/folder', {
                method: 'PATCH', credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    Accept: 'application/json',
                },
                body: JSON.stringify({ folder_id: select.value || null }),
            });
            const data = await response.json();
            if (!response.ok || data.status !== 'success') throw new Error(data.message || 'Не удалось изменить папку');
            select.dataset.current = data.folder_id === null ? '' : String(data.folder_id);
        } catch (error) {
            select.value = previous;
            window.alert(error.message || 'Ошибка изменения папки');
        } finally {
            select.disabled = false;
        }
    });
});
