import { b64ToU8 } from './utils.js';

export class ChatCrypto {
    constructor(chatKey) {
        this.chatKey = chatKey;
        this.chatKeys = new Map();
        this.currentEpoch = 1;
    }

    setKey(epoch, key) {
        const normalizedEpoch = Math.max(1, Number(epoch) || 1);
        if (!(key instanceof Uint8Array) || key.length !== nacl.secretbox.keyLength) return false;

        this.chatKeys.set(normalizedEpoch, key);
        if (!this.chatKey || normalizedEpoch >= this.currentEpoch) {
            this.chatKey = key;
            this.currentEpoch = normalizedEpoch;
        }
        return true;
    }

    getKey(epoch = this.currentEpoch) {
        return this.chatKeys.get(Math.max(1, Number(epoch) || 1)) || null;
    }

    decrypt(encryptedPayload, epoch = this.currentEpoch) {
        const key = this.getKey(epoch);
        if (!key) return '[Ключ этой версии истории недоступен]';

        try {
            const [nonceB64, cipherB64] = encryptedPayload.split('|');
            const decrypted = nacl.secretbox.open(
                b64ToU8(cipherB64),
                b64ToU8(nonceB64),
                key
            );
            return decrypted
                ? new TextDecoder().decode(decrypted)
                : '[Ошибка расшифровки]';
        } catch {
            return '[Ошибка расшифровки]';
        }
    }
}
