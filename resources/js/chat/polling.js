import { renderEncryptedAttachment } from './media.js';
import { renderPollMessage } from './poll.js';
import { renderVoiceMessage } from './voice.js';
import { hydrateLinkPreview } from './link-preview.js';
import { renderMessageText } from './render.js';
import { b64ToU8 } from './utils.js';
import { updateChatAudioDebug, attachChatAudioDebug } from './audio-debug.js';

export class MessagePoller {
    constructor(config, crypto, ui) {
        this.config = config;
        this.crypto = crypto;
        this.ui = ui;
        this.allMessageIds = new Set();
        this.highestKnownMessageId = 0;
        this.autoScrollEnabled = true;
        this.pollingInterval = null;
        this.deletedCheckInterval = null;
        this.isLoading = false;
        this.initialLoadDone = false;
        this.loadingOlder = false;
        this.hasOlderMessages = true;
        this.pendingReadThroughId = 0;
        this.pendingReadTopicId = this.config.topicId || null;
        this.activitySince = new Date().toISOString();
        this.editedSince = this.activitySince;
        this.latestActivityTimestamp = 0;
        this.activityNotification = null;
        this.seenActivityKeys = new Set();
        this.scrollButton = document.getElementById('chatScrollToBottom');
        this.lastReadReceiptsRefreshAt = 0;
        this.pendingChangedMessageIds = new Set();
        this.pendingSyncCursor = null;
        this.pendingSyncStorageKey = null;
        this.pendingSyncCursorReady = false;

        window.__chatPoller = this;
    }

    initExistingMessages() {
        document.querySelectorAll('.message').forEach(msgEl => {
            const id = parseInt(msgEl.dataset.id);
            if (!isNaN(id)) {
                this.allMessageIds.add(id);
                this.highestKnownMessageId = Math.max(this.highestKnownMessageId, id);
            }
        });
        // Blade выводит заглушки; первый запрос должен получить их содержимое из IPFS.
        console.log('[Poller] Init, highest ID:', this.highestKnownMessageId);
    }

    isAtBottom() {
        const el = document.getElementById('chat-messages');
        if (!el) return true;
        return el.scrollHeight - el.scrollTop <= el.clientHeight + 10;
    }

    scrollToBottom() {
        if (this.autoScrollEnabled) {
            const el = document.getElementById('chat-messages');
            if (el) el.scrollTop = el.scrollHeight;
        }
    }

    decryptAndAttach() {
        if (!this.crypto.chatKey) return;

        document.querySelectorAll('.card-text').forEach(el => {
            const messageEl = el.closest('.message');
            if (!messageEl || el.dataset.decrypted) return;

            const encrypted = el.dataset.encrypted;
            if (!encrypted || !encrypted.includes('|')) return;

            const keyEpoch = Number(messageEl.dataset.keyEpoch || 1);
            const txt = this.crypto.decrypt(encrypted, keyEpoch);
            const messageType = messageEl.dataset.messageType || 'text';

            let searchableText = txt;
            try {
                const decoded = JSON.parse(txt);
                if (decoded?.type === 'poll') {
                    const pollOptions = Array.isArray(decoded.options) ? decoded.options : [];
                    searchableText = [decoded.question, ...pollOptions.map(option => option && typeof option === 'object' ? option.text : option)].join(' ');
                } else if (decoded?.type === 'attachment') {
                    searchableText = decoded.file_name || 'attachment';
                }
            } catch {
                // Обычный текст сообщения.
            }
            messageEl.dataset.searchText = searchableText.toLocaleLowerCase();
            document.dispatchEvent(new Event('chat:message-decrypted'));
            const attachmentId = Number(messageEl.dataset.attachmentId || 0);
            const isVoice = messageType === 'voice'
                && renderVoiceMessage(
                    el,
                    txt,
                    Number(messageEl.dataset.id),
                    attachmentId,
                    this.config,
                    this.crypto,
                    keyEpoch
                );

            const isAttachment = ['media', 'file', 'video_note'].includes(messageType)
                && renderEncryptedAttachment(
                    el,
                    txt,
                    Number(messageEl.dataset.id),
                    attachmentId,
                    this.config,
                    this.crypto,
                    messageType,
                    messageEl.dataset.viewOnce === '1',
                    keyEpoch
                );
            const isPoll = messageType === 'poll'
                && renderPollMessage(el, txt, Number(messageEl.dataset.id), this.config, messageEl);

            if (!isVoice && !isAttachment && !isPoll) {
                renderMessageText(el, txt);
                hydrateLinkPreview(el, this.config.csrfToken);
            }

            el.dataset.rawPlaintext = txt;
            let replyText = txt;
            if (isVoice) {
                replyText = '🎤 Голосовое сообщение';
            } else if (messageType === 'video_note') {
                replyText = '🎥 Видеосообщение';
            } else if (isAttachment) {
                try {
                    const attachmentPayload = JSON.parse(txt);
                    replyText = '📎 ' + (attachmentPayload.file_name || 'Вложение');
                } catch {
                    replyText = '📎 Вложение';
                }
            } else if (isPoll) {
                try {
                    replyText = '📊 ' + (JSON.parse(txt).question || 'Опрос');
                } catch {
                    replyText = '📊 Опрос';
                }
            }

            el.dataset.plaintext = replyText;
            el.dataset.decrypted = '1';

            this.ui.attachMessageMenu(messageEl);
        });

        this.loadReplyPreviews();
    }

    async loadReplyPreviews() {
        if (!this.crypto.chatKey) return;

        const previews = document.querySelectorAll('.reply-preview[data-reply-id]:not([data-loaded])');

        for (const preview of previews) {
            const replyId = preview.dataset.replyId;
            if (!replyId) continue;

            try {
                const res = await fetch(`/messages/${replyId}/reply-info`, {
                    headers: {
                        'X-CSRF-TOKEN': this.config.csrfToken,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });

                const contentEl = preview.querySelector('.reply-content');

                if (res.status === 404) {
                    contentEl.innerHTML = '<em>' + this.config.translations.messageDeleted + '</em>';
                    preview.dataset.loaded = '1';
                    continue;
                }

                if (!res.ok) continue;

                const data = await res.json();
                if (data.status !== 'success') continue;

                const encrypted = data.message.content;
                if (!encrypted || !encrypted.includes('|')) continue;

                let decrypted = this.crypto.decrypt(encrypted, data.message.key_epoch || 1);
                try {
                    const payload = JSON.parse(decrypted);
                    if (payload.type === 'voice') decrypted = '🎤 Голосовое сообщение';
                    else if (payload.type === 'attachment') decrypted = '📎 ' + (payload.file_name || 'Вложение');
                } catch {
                    // Обычный текст сообщения.
                }
                const shortText = decrypted.replace(/\n/g, ' ').substring(0, 100);
                contentEl.innerHTML = `<strong>${this.escapeHtml(data.message.sender.name)}:</strong> ${this.escapeHtml(shortText)}`;

                preview.dataset.loaded = '1';

                preview.onclick = () => {
                    const targetMsg = document.querySelector(`.message[data-id="${replyId}"]`);
                    if (targetMsg) {
                        targetMsg.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        targetMsg.classList.remove('reply-highlight');
                        void targetMsg.offsetWidth;
                        targetMsg.classList.add('reply-highlight');
                        setTimeout(() => targetMsg.classList.remove('reply-highlight'), 3000);
                    }
                };
            } catch (err) {
                console.error('Failed to load reply preview:', err);
            }
        }
    }

    async syncJournal() {
        if (typeof this.config.getDeviceContext !== 'function' || !this.config.userId) return;

        const deviceContext = await this.config.getDeviceContext();
        const deviceId = deviceContext?.deviceId;
        if (!deviceId) return;

        const storageKey = `deschat.sync.v1.${this.config.userId}.${deviceId}.${this.config.chatId}`;
        // Keep cursors tab-scoped: a shared localStorage cursor lets one tab advance
        // past events before another tab has applied them to its own DOM.
        let storedState = { initialized: false, cursor: null };
        try {
            const raw = sessionStorage.getItem(storageKey);
            if (raw) {
                const parsed = JSON.parse(raw);
                if (parsed && parsed.initialized === true
                    && (parsed.cursor === null || typeof parsed.cursor === 'string')) {
                    storedState = parsed;
                }
            }
        } catch {
            // A malformed local cursor is discarded and safely bootstrapped again.
        }

        const fetchPage = async (cursor, bootstrap = false) => {
            const params = new URLSearchParams({ limit: '200' });
            if (cursor) params.set('cursor', cursor);
            if (bootstrap) params.set('bootstrap', '1');

            const response = await fetch(`/chats/${this.config.chatId}/sync?${params.toString()}`, {
                headers: {
                    'X-CSRF-TOKEN': this.config.csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-DAODES-DEVICE-ID': deviceId,
                },
                credentials: 'same-origin',
            });
            if (!response.ok) throw new Error(`Sync journal request failed: HTTP ${response.status}`);
            return response.json();
        };

        if (!storedState.initialized) {
            const bootstrap = await fetchPage(null, true);
            if (bootstrap.status === 'resync_required') {
                sessionStorage.removeItem(storageKey);
                window.location.reload();
                return true;
            }
            // The Blade snapshot predates this client bootstrap. Reconcile tombstones
            // and refresh the currently rendered rows before acknowledging its watermark.
            const snapshotReconciled = await this.checkDeletedMessages();
            if (!snapshotReconciled) throw new Error('Initial message snapshot could not be reconciled; bootstrap cursor was not acknowledged.');
            this.allMessageIds.forEach(id => this.pendingChangedMessageIds.add(id));
            this.pendingSyncCursor = bootstrap.next_cursor ?? null;
            this.pendingSyncStorageKey = storageKey;
            this.pendingSyncCursorReady = true;
            return false;
        }

        const events = [];
        let requestCursor = storedState.cursor;
        let nextCursor = storedState.cursor;
        let completed = false;

        for (let pageNumber = 0; pageNumber < 50; pageNumber += 1) {
            const page = await fetchPage(requestCursor);
            if (page.status === 'resync_required') {
                sessionStorage.removeItem(storageKey);
                window.location.reload();
                return true;
            }
            events.push(...(Array.isArray(page.events) ? page.events : []));
            if (page.next_cursor) nextCursor = page.next_cursor;
            if (!page.has_more) {
                completed = true;
                break;
            }
            if (!page.next_cursor || page.next_cursor === requestCursor) {
                throw new Error('Sync journal returned a non-advancing cursor.');
            }
            requestCursor = page.next_cursor;
        }

        if (!completed) throw new Error('Sync journal page limit reached; cursor was not advanced.');

        const deletedIds = new Set(events
            .filter(event => event.event_type === 'message.deleted' && event.subject_id !== null)
            .map(event => Number(event.subject_id)));

        for (const messageId of deletedIds) {
            document.querySelector(`.message[data-id="${messageId}"]`)?.remove();
            this.allMessageIds.delete(messageId);
        }

        const changedMessageIds = events
            .filter(event =>
                (event.event_type === 'message.edited' || event.event_type === 'message.reaction_changed')
                && event.subject_id !== null,
            )
            .map(event => Number(event.subject_id))
            .filter(id => Number.isInteger(id) && id > 0 && this.allMessageIds.has(id));
        changedMessageIds.forEach(id => this.pendingChangedMessageIds.add(id));

        const requiresReload = events.some(event =>
            event.event_type === 'chat.key_epoch_changed'
            || event.event_type === 'chat.member_changed'
            || event.event_type === 'chat.topic_changed'
            || event.event_type === 'poll.changed'
            || event.event_type === 'message.pin_changed'
            || event.event_type === 'message.deleted',
        );
        if (requiresReload) {
            // The reload rebuilds the authoritative DOM snapshot, so this cursor
            // can be acknowledged after tombstones have been applied.
            sessionStorage.setItem(storageKey, JSON.stringify({
                initialized: true,
                cursor: nextCursor,
            }));
            this.pendingChangedMessageIds.clear();
            this.pendingSyncCursorReady = false;
            this.pendingSyncStorageKey = null;
            window.dispatchEvent(new CustomEvent('deschat:sync-state-changed', {
                detail: { chatId: this.config.chatId },
            }));
            return true;
        }

        // Defer cursor persistence until the fallback message delta (including
        // exact edited/reaction subjects) has been fetched and applied successfully.
        this.pendingSyncCursor = nextCursor;
        this.pendingSyncStorageKey = storageKey;
        this.pendingSyncCursorReady = true;
        return false;
    }

    async load() {
        if (this.isLoading) return;
        this.isLoading = true;
        const requestedTopicId = this.config.topicId || null;
        if (this.pendingReadTopicId !== requestedTopicId) {
            this.pendingReadThroughId = 0;
            this.pendingReadTopicId = requestedTopicId;
        }

        try {
            try {
                if (await this.syncJournal()) return;
            } catch (syncError) {
                // Journal failures must not stop the existing message delta fallback.
                console.warn('[Poller] Durable sync failed; retaining previous cursor:', syncError);
            }

            const lastId = this.initialLoadDone ? this.highestKnownMessageId : 0;
            const requestStartedAt = new Date().toISOString();
            const params = new URLSearchParams({
                last_id: String(lastId),
                activity_since: this.activitySince,
                edited_since: this.editedSince,
            });
            const requestedChangedMessageIds = [...this.pendingChangedMessageIds];
            requestedChangedMessageIds.forEach(id => params.append('changed_ids[]', String(id)));
            if (this.config.topicId) {
                params.set('topic_id', String(this.config.topicId));
            }
            const url = `/chats/${this.config.chatId}/messages?${params.toString()}`;

            const res = await fetch(url, {
                headers: {
                    'X-CSRF-TOKEN': this.config.csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });

            if (res.redirected || res.url.includes('/login')) {
                this.stopPolling();
                location.href = '/login';
                return;
            }

            if (!res.ok) {
                console.error('[Poller] HTTP', res.status);
                return;
            }

            const msgs = await res.json();
            if (requestedTopicId !== this.config.topicId) return;
            if (!Array.isArray(msgs)) return;
            this.editedSince = requestStartedAt;

            const wasAtBottom = this.isAtBottom();
            let hasIncoming = false;
            const incomingMessageIds = [];

            // Локальные строки для подстановки в HTML
            const downloadText = this.config.translations.download;
            const downloadIcon = '<i class="fa fa-spinner fa-spin" aria-hidden="true"></i>';

            msgs.forEach(msg => {
                const existing = document.querySelector(`.message[data-id="${msg.id}"]`);

                if (msg.activity_only) {
                    if (existing) {
                        this.renderReactionSummary(existing, msg.reactions || []);
                    }
                    this.detectMessageActivity(msg);
                    return;
                }

                const isOwn = Number(msg.sender.id) === Number(this.config.userId);
                const isEdited = msg.is_edited === true;

                if (existing) {
                    const cardText = existing.querySelector('.card-text');
                    if (cardText) {
                        cardText.setAttribute('data-encrypted', msg.message);
                        delete cardText.dataset.decrypted;
                    }
                    existing.setAttribute('data-is-edited', isEdited);
                    existing.dataset.messageType = msg.message_type || 'text';
                    existing.dataset.keyEpoch = String(msg.key_epoch || 1);
                    existing.dataset.viewOnce = msg.view_once ? '1' : '0';
                    existing.dataset.attachmentId = msg.attachments?.[0]?.id || '';

                    const cardTitle = existing.querySelector('.card-title');
                    if (cardTitle) {
                        const oldEdited = cardTitle.querySelector('.message-status.edited');
                        if (isEdited && !oldEdited) {
                            const span = document.createElement('small');
                            span.className = 'message-status edited';
                            span.textContent = '✏️';
                            cardTitle.appendChild(span);
                        } else if (!isEdited && oldEdited) {
                            oldEdited.remove();
                        }
                    }
                } else if (!this.allMessageIds.has(msg.id)) {
                    if (!isOwn && msg.id > this.highestKnownMessageId) {
                        hasIncoming = true;
                        incomingMessageIds.push(Number(msg.id));
                    }

                    const chatMessages = document.getElementById('chat-messages');

                    const replyPreview = msg.reply_to_message_id
                        ? `<div class="reply-preview" data-reply-id="${msg.reply_to_message_id}">
                               <div class="reply-indicator"><i class="fa fa-reply" aria-hidden="true"></i></div>
                               <div class="reply-content">${downloadText} ${downloadIcon}</div>
                           </div>`
                        : '';

                    const html = `
                        <div class="message ${isOwn ? 'sent' : 'received'}"
                             data-id="${msg.id}"
                             data-cid="${this.escapeAttr(msg.ipfs_cid)}"
                             data-message-type="${this.escapeAttr(msg.message_type || 'text')}"
                             data-key-epoch="${Number(msg.key_epoch || 1)}"
                             data-attachment-id="${msg.attachments?.[0]?.id || ''}"
                             data-view-once="${msg.view_once ? '1' : '0'}"
                             data-is-edited="${isEdited}">
                            ${replyPreview}
                            <div class="${isOwn ? 'my-card-body' : 'card-body'}">
                                <p class="card-title">
                                    ${this.escapeHtml(msg.sender.name)}
                                    <small>${new Date(msg.created_at).toLocaleTimeString()}</small>
                                </p>
                                <p class="card-text">${downloadText} ${downloadIcon}</p>
                                <div class="message-reactions" data-message-id="${msg.id}">
                                <button type="button" class="add-reaction" aria-label="Add reaction">＋</button>
                                <div class="reaction-picker" hidden>
                                    <button type="button" class="reaction-choice" data-reaction="👍">👍</button>
                                    <button type="button" class="reaction-choice" data-reaction="❤️">❤️</button>
                                    <button type="button" class="reaction-choice" data-reaction="😂">😂</button>
                                    <button type="button" class="reaction-choice" data-reaction="🔥">🔥</button>
                                    <button type="button" class="reaction-choice" data-reaction="👏">👏</button>
                                    <button type="button" class="reaction-choice" data-reaction="😮">😮</button>
                                    <button type="button" class="reaction-choice" data-reaction="😢">😢</button>
                                    <button type="button" class="reaction-choice" data-reaction="🎉">🎉</button>
                                </div>
                            </div>
                        </div>
                        </div>
                    `;
                    chatMessages.insertAdjacentHTML('beforeend', html);

                    const newMsg = chatMessages.lastElementChild;
                    const cardText = newMsg.querySelector('.card-text');
                    cardText.setAttribute('data-encrypted', msg.message);

                    this.allMessageIds.add(msg.id);
                    this.highestKnownMessageId = Math.max(this.highestKnownMessageId, msg.id);
                }
                const renderedMessage = document.querySelector(`.message[data-id="${msg.id}"]`);
                if (renderedMessage) {
                    this.renderReactionSummary(renderedMessage, msg.reactions || []);
                }
                this.detectMessageActivity(msg);
            });

            this.initialLoadDone = true;

            this.decryptAndAttach();
            if (wasAtBottom) this.scrollToBottom();

            if (msgs.length) {
                this.pendingReadThroughId = Math.max(
                    this.pendingReadThroughId,
                    ...msgs.map(message => Number(message.id) || 0)
                );
            }

            if (this.pendingReadThroughId > 0 && document.visibilityState === 'visible') {
                await this.markMessagesRead(this.pendingReadThroughId);
                this.pendingReadThroughId = 0;
            }
            await this.refreshReadReceipts();

            if (this.pendingSyncCursorReady && this.pendingSyncStorageKey) {
                sessionStorage.setItem(this.pendingSyncStorageKey, JSON.stringify({
                    initialized: true,
                    cursor: this.pendingSyncCursor,
                }));
                this.pendingSyncCursorReady = false;
                this.pendingSyncStorageKey = null;
            }
            requestedChangedMessageIds.forEach(id => this.pendingChangedMessageIds.delete(id));

            const muteIsActive = this.config.mutedUntil
                && new Date(this.config.mutedUntil).getTime() > Date.now();

            updateChatAudioDebug('poll-result', {
                chatId: this.config.chatId,
                hasIncoming,
                incomingMessageIds,
                mutedUntil: this.config.mutedUntil,
                muteIsActive: Boolean(muteIsActive),
                documentVisibility: document.visibilityState,
            });

            if (hasIncoming && !muteIsActive) {
                const sound = document.getElementById('notificationSound');
                if (!sound) {
                    updateChatAudioDebug('audio-element-missing', { audioElementFound: false });
                } else {
                    attachChatAudioDebug(sound);
                    updateChatAudioDebug('play-attempt', {
                        audioElementFound: true,
                        audioPausedBeforePlay: sound.paused,
                        audioMutedBeforePlay: sound.muted,
                        audioVolumeBeforePlay: sound.volume,
                        audioReadyStateBeforePlay: sound.readyState,
                        audioCurrentSrc: sound.currentSrc || sound.querySelector('source')?.src || '',
                    });
                    try { sound.currentTime = 0; } catch {}
                    sound.volume = 1;
                    sound.play().then(() => {
                        updateChatAudioDebug('play-promise-resolved', {
                            audioPausedAfterPlay: sound.paused,
                            audioMutedAfterPlay: sound.muted,
                            audioReadyStateAfterPlay: sound.readyState,
                        });
                    }).catch(error => {
                        updateChatAudioDebug('play-promise-rejected', {
                            playErrorName: error?.name || 'UnknownError',
                            playErrorMessage: error?.message || String(error),
                            audioPausedAfterError: sound.paused,
                            audioMutedAfterError: sound.muted,
                            audioReadyStateAfterError: sound.readyState,
                        });
                        console.warn('[Poller] Notification sound playback was blocked:', error?.name || error);
                    });
                }
            }
        } catch (err) {
            console.error('[Poller] Network error:', err);
        } finally {
            this.isLoading = false;
        }
    }

    async loadOlderMessages() {
        if (this.loadingOlder || !this.hasOlderMessages || !this.initialLoadDone) return;

        const container = document.getElementById('chat-messages');
        const firstMessage = container.querySelector('.message');
        const beforeId = Number(firstMessage?.dataset.id || 0);
        if (!beforeId) return;

        this.loadingOlder = true;
        const requestedTopicId = this.config.topicId;
        const previousHeight = container.scrollHeight;
        const previousTop = container.scrollTop;

        try {
            const params = new URLSearchParams({ before_id: String(beforeId) });
            if (this.config.topicId) params.set('topic_id', String(this.config.topicId));

            const response = await fetch(
                `/chats/${this.config.chatId}/messages?${params.toString()}`,
                {
                    headers: {
                        'X-CSRF-TOKEN': this.config.csrfToken,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                }
            );

            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const messages = await response.json();
            if (requestedTopicId !== this.config.topicId) return;

            if (!Array.isArray(messages) || messages.length === 0) {
                this.hasOlderMessages = false;
                return;
            }

            // API отдаёт сообщения по возрастанию ID; prepend выполняем в обратном порядке.
            [...messages].reverse().forEach(msg => {
                if (this.allMessageIds.has(msg.id)) return;

                const replyPreview = msg.reply_to_message_id
                    ? `<div class="reply-preview" data-reply-id="${msg.reply_to_message_id}">
                           <div class="reply-indicator"><i class="fa fa-reply" aria-hidden="true"></i></div>
                           <div class="reply-content">${this.config.translations.download}</div>
                       </div>`
                    : '';

                const html = `
                    <div class="message ${msg.sender.id === this.config.userId ? 'sent' : 'received'}"
                         data-id="${msg.id}"
                         data-cid="${this.escapeAttr(msg.ipfs_cid)}"
                         data-message-type="${this.escapeAttr(msg.message_type || 'text')}"
                         data-attachment-id="${msg.attachments?.[0]?.id || ''}"
                         data-view-once="${msg.view_once ? '1' : '0'}"
                         data-is-edited="${msg.is_edited === true}">
                        ${replyPreview}
                        <div class="${msg.sender.id === this.config.userId ? 'my-card-body' : 'card-body'}">
                            <p class="card-title">
                                ${this.escapeHtml(msg.sender.name)}
                                <small>${new Date(msg.created_at).toLocaleTimeString()}</small>
                            </p>
                            <p class="card-text">${this.config.translations.download}</p>
                            <div class="message-reactions" data-message-id="${msg.id}">
                            <button type="button" class="add-reaction" aria-label="Add reaction">＋</button>
                            <div class="reaction-picker" hidden>
                                <button type="button" class="reaction-choice" data-reaction="👍">👍</button>
                                <button type="button" class="reaction-choice" data-reaction="❤️">❤️</button>
                                <button type="button" class="reaction-choice" data-reaction="😂">😂</button>
                                <button type="button" class="reaction-choice" data-reaction="🔥">🔥</button>
                                <button type="button" class="reaction-choice" data-reaction="👏">👏</button>
                                <button type="button" class="reaction-choice" data-reaction="😮">😮</button>
                                <button type="button" class="reaction-choice" data-reaction="😢">😢</button>
                                <button type="button" class="reaction-choice" data-reaction="🎉">🎉</button>
                            </div>
                        </div>
                    </div>
                    </div>
                `;

                container.insertAdjacentHTML('afterbegin', html);
                const messageElement = container.firstElementChild;
                messageElement.querySelector('.card-text')
                    .setAttribute('data-encrypted', msg.message);

                this.allMessageIds.add(msg.id);
                this.renderReactionSummary(messageElement, msg.reactions || []);
            });

            this.decryptAndAttach();
            container.scrollTop = container.scrollHeight - previousHeight + previousTop;
        } catch (error) {
            console.error('[Poller] Failed to load older messages:', error);
        } finally {
            this.loadingOlder = false;
        }
    }

    async markMessagesRead(messageId) {
        try {
            const response = await fetch(`/chats/${this.config.chatId}/read`, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': this.config.csrfToken,
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    message_id: messageId,
                    topic_id: this.config.topicId || null,
                }),
            });

            if (!response.ok) {
                console.warn('[Poller] Failed to mark messages as read:', response.status);
            }
        } catch (error) {
            console.error('[Poller] Read receipt update failed:', error);
        }
    }

    async refreshReadReceipts() {
        // Read receipts are not realtime-critical. Avoid POSTing on every message
        // poll: the route is rate-limited per account across all open chat tabs.
        const now = Date.now();
        if (now - this.lastReadReceiptsRefreshAt < 30000) return;
        this.lastReadReceiptsRefreshAt = now;

        const messageIds = Array.from(document.querySelectorAll('.message.sent[data-id]'))
            .map(element => Number(element.dataset.id))
            .filter(id => Number.isInteger(id) && id > 0)
            .slice(-100);

        if (!messageIds.length) return;

        try {
            const response = await fetch(`/chats/${this.config.chatId}/read-receipts`, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': this.config.csrfToken,
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: JSON.stringify({ message_ids: messageIds }),
            });

            if (!response.ok) return;

            const receipts = await response.json();
            const byMessage = new Map(
                receipts.map(item => [Number(item.message_id), item.user_ids || []])
            );

            messageIds.forEach(id => {
                const message = document.querySelector(`.message.sent[data-id="${id}"]`);
                if (!message) return;

                const body = message.querySelector('.my-card-body') || message.querySelector('.card-body');
                if (!body) return;

                let status = body.querySelector('.message-read-status');
                if (!status) {
                    status = document.createElement('small');
                    status.className = 'message-read-status';
                    body.appendChild(status);
                }

                const readers = byMessage.get(id) || [];
                status.textContent = readers.length ? '✓✓' : '✓';
                status.title = readers.length
                    ? `Прочитано участниками: ${readers.length}`
                    : 'Отправлено';
                status.setAttribute('aria-label', status.title);
                status.dataset.readCount = String(readers.length);
            });
        } catch (error) {
            console.error('[Poller] Failed to refresh read receipts:', error);
        }
    }

    detectMessageActivity(message) {
        const userId = Number(this.config.userId);
        const senderId = Number(message.sender?.id);
        const messageTime = new Date(message.created_at || 0).getTime();

        if (
            senderId !== userId
            && messageTime >= new Date(this.activitySince).getTime()
            && Array.isArray(message.mentions)
            && message.mentions.some(id => Number(id) === userId)
        ) {
            this.setActivityNotification('mention', message.id, messageTime, `mention:${message.id}`);
        }

        if (senderId === userId && Array.isArray(message.reactions)) {
            message.reactions.forEach(reaction => {
                const reactionUserId = Number(reaction.user_id);
                const reactionTime = new Date(reaction.created_at || 0).getTime();

                if (
                    reactionUserId !== userId
                    && reactionTime >= new Date(this.activitySince).getTime()
                ) {
                    this.setActivityNotification(
                        'reaction',
                        message.id,
                        reactionTime,
                        `reaction:${message.id}:${reactionUserId}:${reaction.created_at}`
                    );
                }
            });
        }
    }

    setActivityNotification(type, messageId, timestamp, key) {
        if (!timestamp || this.seenActivityKeys.has(key) || timestamp <= this.latestActivityTimestamp) return;

        this.latestActivityTimestamp = timestamp;
        this.activityNotification = { type, messageId: Number(messageId), timestamp, key };

        const button = this.scrollButton;
        if (!button) return;

        const isMention = type === 'mention';
        button.hidden = false;
        button.dataset.notificationType = type;
        button.dataset.notificationMessageId = String(messageId);
        button.innerHTML = isMention
            ? '<i class="fa fa-at" aria-hidden="true"></i>'
            : '<i class="fa fa-heart" aria-hidden="true"></i>';
        button.title = isMention ? 'Вас упомянули' : 'Реакция на ваше сообщение';
        button.setAttribute('aria-label', button.title);
    }

    clearActivityNotification() {
        if (this.activityNotification?.key) {
            this.seenActivityKeys.add(this.activityNotification.key);
        }

        this.activityNotification = null;
        const button = this.scrollButton;
        if (!button) return;

        delete button.dataset.notificationType;
        delete button.dataset.notificationMessageId;
        button.innerHTML = '<i class="fa fa-arrow-down" aria-hidden="true"></i>';
        button.title = 'К последним сообщениям';
        button.setAttribute('aria-label', button.title);

        const container = document.getElementById('chat-messages');
        if (container) {
            button.hidden = container.scrollHeight - container.scrollTop <= container.clientHeight + 100;
        }
    }

    renderReactionSummary(messageEl, reactions = []) {
        const container = messageEl.querySelector('.message-reactions');
        if (!container) return;

        container.querySelectorAll('.reaction-pill').forEach(button => button.remove());

        const grouped = new Map();
        reactions.forEach(item => {
            const key = item.reaction;
            if (!key) return;

            if (!grouped.has(key)) {
                grouped.set(key, { count: 0, mine: false });
            }

            const group = grouped.get(key);
            group.count += Number(item.count ?? 1);
            if (Number(item.user_id) === this.config.userId || item.mine === true) group.mine = true;
        });

        const addButton = container.querySelector('.add-reaction');
        grouped.forEach((group, reaction) => {
            const pill = document.createElement('button');
            pill.type = 'button';
            pill.className = 'reaction-pill' + (group.mine ? ' active' : '');
            pill.dataset.reaction = reaction;
            pill.textContent = `${reaction} ${group.count}`;
            container.insertBefore(pill, addButton);
        });
    }

    async checkDeletedMessages() {
        try {
            const res = await fetch(`/chats/${this.config.chatId}/messages/ids`, {
                headers: {
                    'X-CSRF-TOKEN': this.config.csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            if (!res.ok) return false;

            const serverIds = new Set(await res.json());

            this.allMessageIds.forEach(id => {
                if (!serverIds.has(id)) {
                    const el = document.querySelector(`.message[data-id="${id}"]`);
                    if (el) {
                        el.remove();
                        this.allMessageIds.delete(id);
                    }
                }
            });
            return true;
        } catch (err) {
            console.error('Failed to check deleted:', err);
            return false;
        }
    }

    setPollingInterval(interval = 3000) {
        const normalizedInterval = Math.max(1000, Number(interval) || 3000);

        if (this.pollingInterval) {
            clearInterval(this.pollingInterval);
        }

        this.pollingInterval = setInterval(() => this.load(), normalizedInterval);
    }

    startPolling(interval = 3000) {
        if (this.pollingInterval) return;
        this.load();
        this.setPollingInterval(Math.max(10000, Number(interval) || 10000));
        this.checkDeletedMessages();
        this.deletedCheckInterval = setInterval(() => this.checkDeletedMessages(), 30000);
    }

    stopPolling() {
        if (this.pollingInterval) {
            clearInterval(this.pollingInterval);
            this.pollingInterval = null;
        }
        if (this.deletedCheckInterval) {
            clearInterval(this.deletedCheckInterval);
            this.deletedCheckInterval = null;
        }
    }

    escapeAttr(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
}