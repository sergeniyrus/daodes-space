import { initChatStories } from './chat/stories.js';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

import nacl from 'tweetnacl';
import { ensureCurrentDevice } from './chat/device-keys.js';
import { u8ToB64 } from './chat/utils.js';

const onMessengerPageMounted = callback => {
    document.addEventListener('messenger:page-mounted', callback);
    if (document.readyState !== 'complete') {
        document.addEventListener('DOMContentLoaded', callback, { once: true });
    }
};

// Reverb updates only visible chat-list metadata. Encrypted payloads are never requested.
let chatListRealtimeCleanup = null;

const formatChatListTimestamp = value => {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return null;
    const today = new Date();
    const isToday = date.getFullYear() === today.getFullYear()
        && date.getMonth() === today.getMonth()
        && date.getDate() === today.getDate();
    return {
        visible: isToday
            ? new Intl.DateTimeFormat(undefined, { hour: '2-digit', minute: '2-digit' }).format(date)
            : new Intl.DateTimeFormat(undefined, { day: '2-digit', month: '2-digit' }).format(date),
        title: new Intl.DateTimeFormat(undefined, {
            day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit',
        }).format(date),
    };
};

onMessengerPageMounted(() => {
    const root = document.querySelector('[data-messenger-root]');
    if (!root || root.dataset.chatRealtimeReady === '1') return;
    const rows = Array.from(root.querySelectorAll('.chat-row[data-chat-id]'));
    if (!rows.length) return;

    const key = import.meta.env.VITE_REVERB_APP_KEY;
    const host = import.meta.env.VITE_REVERB_HOST;
    if (!key || !host) {
        console.warn('[ChatRealtime] Reverb is not configured for this frontend build.');
        return;
    }

    root.dataset.chatRealtimeReady = '1';
    window.Pusher = Pusher;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const scheme = import.meta.env.VITE_REVERB_SCHEME || 'https';
    const port = Number(import.meta.env.VITE_REVERB_PORT || (scheme === 'https' ? 443 : 80));
    const echo = new Echo({
        broadcaster: 'reverb',
        key,
        wsHost: host,
        wsPort: port,
        wssPort: port,
        forceTLS: scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        authEndpoint: '/broadcasting/auth',
        auth: { headers: { 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' } },
    });
    window.Echo = echo;

    const subscribedChatIds = [];
    const userId = Number(root.dataset.userId || 0);
    rows.forEach(row => {
        const chatId = String(row.dataset.chatId || '');
        if (!/^\d+$/.test(chatId)) return;
        echo.join('chat.' + chatId).listen('.chat.message.created', event => {
            if (String(event.chat_id) !== chatId || !event.created_at) return;
            const incomingTimestamp = Date.parse(event.created_at);
            const currentTimestamp = Date.parse(row.dataset.lastMessageAt || '');
            if (!Number.isFinite(incomingTimestamp)) return;
            if (Number.isFinite(currentTimestamp) && incomingTimestamp < currentTimestamp) return;
            row.dataset.lastMessageAt = event.created_at;
            const formatted = formatChatListTimestamp(event.created_at);
            if (!formatted) return;
            const info = row.querySelector('.chat-main-info');
            if (!info) return;
            let metadata = info.querySelector('.chat-last-message');
            if (!metadata) {
                metadata = document.createElement('div');
                metadata.className = 'chat-last-message';
                info.appendChild(metadata);
            }
            const author = document.createElement('span');
            author.className = 'chat-last-message-author';
            author.textContent = event.sender_name || root.dataset.labelLastMessage || 'Последнее сообщение';
            const separator = document.createElement('span');
            separator.className = 'chat-last-message-separator';
            separator.setAttribute('aria-hidden', 'true');
            separator.textContent = '·';
            const time = document.createElement('time');
            time.dateTime = event.created_at;
            time.title = formatted.title;
            time.textContent = formatted.visible;
            metadata.classList.remove('chat-last-message-empty');
            metadata.replaceChildren(author, separator, time);
            // Keep group and private sections separate; reorder within the current table.
            row.parentElement?.prepend(row);
        });
        subscribedChatIds.push(chatId);
    });

    if (Number.isSafeInteger(userId) && userId > 0) {
        echo.private('user.' + userId).listen('.chat.unread.count.updated', event => {
            const row = rows.find(item => String(item.dataset.chatId) === String(event.chat_id));
            if (!row) return;
            const unreadCount = Math.max(0, Number(event.unread_count) || 0);
            const nameLine = row.querySelector('.chat-name-line');
            let nameBadge = nameLine?.querySelector('.chat-message-badge');
            if (unreadCount > 0 && nameLine && !nameBadge) {
                nameBadge = document.createElement('span');
                nameBadge.className = 'badge chat-message-badge';
                nameLine.appendChild(nameBadge);
            }
            if (nameBadge) {
                if (unreadCount > 0) nameBadge.textContent = String(unreadCount);
                else nameBadge.remove();
            }

            const countCell = row.querySelector('.chat-count-cell');
            let countBadge = countCell?.querySelector('.badge');
            if (unreadCount > 0 && countCell && !countBadge) {
                countBadge = document.createElement('span');
                countBadge.className = 'badge';
                countCell.appendChild(countBadge);
            }
            if (countBadge) {
                if (unreadCount > 0) countBadge.textContent = String(unreadCount);
                else countBadge.remove();
            }
        });
    }

    const cleanup = () => {
        subscribedChatIds.forEach(chatId => echo.leave('chat.' + chatId));
        if (Number.isSafeInteger(userId) && userId > 0) echo.leave('user.' + userId);
        echo.disconnect();
        if (window.Echo === echo) window.Echo = null;
        if (chatListRealtimeCleanup === cleanup) chatListRealtimeCleanup = null;
    };
    chatListRealtimeCleanup?.();
    chatListRealtimeCleanup = cleanup;
    document.addEventListener('messenger:page-leave', cleanup, { once: true });
});

;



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

    const userId = Number(storiesBar.dataset.userId);
    const csrfToken = storiesBar.dataset.csrf;
    let deviceContextPromise = null;
    const getDeviceContext = () => {
        if (!deviceContextPromise) {
            deviceContextPromise = ensureCurrentDevice({ userId, csrfToken }, nacl);
        }
        return deviceContextPromise;
    };

    initChatStories({
        userId,
        csrfToken,
        getDeviceContext,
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
