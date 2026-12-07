import { b64ToU8, u8ToB64 } from './utils.js';

const DEBOUNCE_MS = 300;

export class ChatDrafts {
    constructor({ userId, chatId, topicId = null, chatKey }) {
        if (!userId || !chatId || !chatKey || chatKey.length !== nacl.secretbox.keyLength) {
            throw new Error('Недостаточно данных для безопасного хранения черновика');
        }

        this.chatKey = chatKey;
        this.storageKey = [
            'daodes',
            'chat-draft',
            'v1',
            String(userId),
            String(chatId),
            topicId ? String(topicId) : 'main',
        ].join(':');
        this.pendingText = null;
        this.timer = null;
    }

    restore() {
        try {
            const stored = localStorage.getItem(this.storageKey);
            if (!stored) return '';

            const payload = JSON.parse(stored);
            if (payload.version !== 1 || typeof payload.nonce !== 'string' || typeof payload.ciphertext !== 'string') {
                return '';
            }

            const decrypted = nacl.secretbox.open(
                b64ToU8(payload.ciphertext),
                b64ToU8(payload.nonce),
                this.chatKey
            );

            return decrypted ? new TextDecoder().decode(decrypted) : '';
        } catch (error) {
            console.warn('Не удалось восстановить зашифрованный черновик:', error);
            return '';
        }
    }

    save(value) {
        const text = String(value ?? '');
        this.pendingText = text;

        if (!text) {
            this.flush();
            return;
        }

        if (this.timer !== null) window.clearTimeout(this.timer);
        this.timer = window.setTimeout(() => this.flush(), DEBOUNCE_MS);
    }

    flush() {
        if (this.timer !== null) {
            window.clearTimeout(this.timer);
            this.timer = null;
        }

        if (this.pendingText === null) return;

        const text = this.pendingText;
        this.pendingText = null;

        if (!text) {
            try {
                localStorage.removeItem(this.storageKey);
            } catch (error) {
                console.warn('Не удалось удалить черновик:', error);
            }
            return;
        }

        try {
            const nonce = nacl.randomBytes(nacl.secretbox.nonceLength);
            const encrypted = nacl.secretbox(
                new TextEncoder().encode(text),
                nonce,
                this.chatKey
            );

            localStorage.setItem(this.storageKey, JSON.stringify({
                version: 1,
                nonce: u8ToB64(nonce),
                ciphertext: u8ToB64(encrypted),
            }));
        } catch (error) {
            console.warn('Не удалось сохранить зашифрованный черновик:', error);
        }
    }
}
