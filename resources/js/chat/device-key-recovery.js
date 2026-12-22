import nacl from 'tweetnacl';
import { b64ToU8, u8ToB64 } from './utils.js';

/**
 * Decrypt the server-held device backup only in the browser, then verify that
 * it restores the exact public identity already bound to historical chat keys.
 */
export function decryptDevicePrivateKeyBackup(backup, expectedDevice, accountPrivateKey, naclInstance = nacl) {
    if (!(accountPrivateKey instanceof Uint8Array) || accountPrivateKey.length !== naclInstance.secretbox.keyLength) {
        throw new Error('Ключ восстановления аккаунта имеет неверный формат.');
    }
    if (
        !backup
        || !expectedDevice
        || backup.device_uuid !== expectedDevice.device_uuid
        || backup.public_key !== expectedDevice.public_key
    ) {
        throw new Error('Резервная копия не соответствует зарегистрированному устройству.');
    }

    const privateKey = naclInstance.secretbox.open(
        b64ToU8(backup.encrypted_private_key || ''),
        b64ToU8(backup.nonce || ''),
        accountPrivateKey
    );

    if (
        !privateKey
        || privateKey.length !== naclInstance.box.secretKeyLength
        || u8ToB64(naclInstance.scalarMult.base(privateKey)) !== expectedDevice.public_key
    ) {
        privateKey?.fill(0);
        throw new Error('Не удалось восстановить прежний ключ устройства. Проверьте Seed v2 и passphrase.');
    }

    return privateKey;
}
