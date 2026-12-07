@extends('template')

@section('title_page', __('auth.setup_keys_title'))

@section('main')
<style>
.seed-setup-box {
    background: #0b0c18;
    border: 1px solid gold;
    border-radius: 15px;
    padding: 25px;
    max-width: 600px;
    margin: 30px auto;
    text-align: center;
    color: #fff;
}

.seed-setup-box h2 {
    color: gold;
    margin-bottom: 20px;
}

.seed-instruction {
    margin: 15px 0;
    line-height: 1.5;
    color: #a0ff08;
}

#seedPhraseInput {
    width: 100%;
    min-height: 120px;
    background: #1a1a1a;
    color: #fff;
    border: 1px solid gold;
    border-radius: 8px;
    padding: 12px;
    margin: 15px 0;
    font-size: 1.1rem;
    resize: vertical;
}

#seedPhraseInput:disabled {
    background: #333;
    color: #777;
}

.des-btn {
    display: inline-block;
    color: #ffffff;
    background: #0b0c18;
    padding: 10px 20px;
    font-size: 1.2rem;
    border: 1px solid gold;
    border-radius: 10px;
    text-decoration: none;
    margin: 10px;
    cursor: pointer;
}

.des-btn:hover:not(:disabled) {
    box-shadow: 0 0 20px goldenrod;
    transform: scale(1.05);
}

.des-btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}
</style>
@section('main')
<div id="setup-keys-page" style="display:none;"></div>


<div class="seed-setup-box">
    <h2>🔑 {{ __('auth.setup_keys_title') }}</h2>
    
    {{-- Сообщение о новом устройстве --}}
    @if(request('new_device'))
        <div style="background: #222; border: 1px solid gold; border-radius: 8px; padding: 12px; margin-bottom: 20px; color: #a0ff08;">
            🔑 Вы зашли с нового устройства. Подтвердите владение сид-фразой для этого аккаунта.
        </div>
    @endif

    {{-- Сообщения из сессии --}}
    @if(session('error'))
        <div style="color: #ff6666; background: #222; padding: 12px; border-radius: 8px; margin: 15px 0; border: 1px solid #ff4444;">
            {{ session('error') }}
        </div>
    @endif

    <p class="seed-instruction">
        {{ __('auth.seed_setup_intro') }}
    </p>
    <p style="color: #ff6666; font-weight: bold;">
        {{ __('auth.seed_setup_warning') }}
    </p>

    <textarea id="seedPhraseInput" placeholder="{{ __('auth.enter_24_words') }}"></textarea>

    <br>
    <button onclick="confirmWithSeed()" id="confirmBtn" class="des-btn">
        {{ __('auth.confirm_seed') }}
    </button>
</div> 


@vite('resources/js/chat/account-key-storage.js')

<script>
// === Утилиты ===
function b64ToU8(b64) {
    return Uint8Array.from(atob(b64), c => c.charCodeAt(0));
}
function u8ToB64(u8) {
    return btoa(String.fromCharCode(...u8));
}

function deriveBoxKeyPairFromSeedPhrase(phrase) {
    const encoder = new TextEncoder();
    const utf8 = encoder.encode(phrase);
    const hash = nacl.hash(utf8);
    const seed32 = hash.subarray(0, 32);

    const signKeyPair = nacl.sign.keyPair.fromSeed(seed32);
    const boxSecretKey = signKeyPair.secretKey.subarray(0, 32);
    const boxPublicKey = nacl.scalarMult.base(boxSecretKey);

    return {
        public_key: u8ToB64(boxPublicKey),
        secret_key: u8ToB64(boxSecretKey)
    };
}

const CURRENT_USER_ID = {{ auth()->id() }};

// Очистка чужих ключей ------------ ВАЖНО В продакшен раскомментировать!!!
// Object.keys(localStorage).forEach(key => {
//     if (key.startsWith('userPrivateKey_') && key !== `userPrivateKey_${CURRENT_USER_ID}`) {
//         localStorage.removeItem(key);
//     }
// });

// Удаляет старые ошибки
function clearErrors() {
    document.querySelectorAll('.seed-error').forEach(el => el.remove());
}

// Показывает ошибку под заголовком
function showError(message) {
    clearErrors();
    const errorDiv = document.createElement('div');
    errorDiv.className = 'seed-error';
    errorDiv.innerHTML = `<div style="color:#ff6666; background:#222; padding:12px; border-radius:8px; margin:15px 0; border:1px solid #ff4444;">${message}</div>`;
    document.querySelector('.seed-setup-box h2').after(errorDiv);
}

async function confirmWithSeed() {
    clearErrors();
    const phrase = document.getElementById('seedPhraseInput').value.trim();
    if (!phrase) {
        showError('{{ __("auth.seed_required") }}');
        return;
    }

    try {
        const keys = deriveBoxKeyPairFromSeedPhrase(phrase);

        const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
        const challengeResponse = await fetch('/setup-keys/challenge', {
            method: 'POST',
            credentials: 'include',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({ public_key: keys.public_key })
        });
        const challengeData = await challengeResponse.json();
        if (!challengeResponse.ok) {
            throw new Error(challengeData.message || 'Не удалось проверить владение ключом');
        }

        const challenge = nacl.box.open(
            b64ToU8(challengeData.encrypted_challenge),
            b64ToU8(challengeData.nonce),
            b64ToU8(challengeData.server_public_key),
            b64ToU8(keys.secret_key)
        );
        if (!challenge) {
            throw new Error('{{ __("auth.invalid_seed_phrase") }}');
        }

        const res = await fetch('/setup-keys/verify', {
            method: 'POST',
            credentials: 'include',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                public_key: keys.public_key,
                challenge_response: u8ToB64(challenge)
            })
        });

        const data = await res.json();

        if (res.ok && data.status === 'success') {
            const deviceIdKey = `messengerDeviceId_${CURRENT_USER_ID}`;
            const devicesResponse = await fetch('/messenger/devices', {
                credentials: 'include',
                headers: { 'Accept': 'application/json' }
            });
            const devicesData = await devicesResponse.json();
            if (!devicesResponse.ok) {
                throw new Error(devicesData.message || 'Не удалось проверить зарегистрированные устройства');
            }

            const previousDeviceId = localStorage.getItem(deviceIdKey);
            const previousDevice = (devicesData.devices || []).find(device =>
                device.device_uuid === previousDeviceId && !device.revoked_at
            );
            const previousEncrypted = previousDeviceId
                ? localStorage.getItem(`devicePrivateKeyEncrypted_${CURRENT_USER_ID}_${previousDeviceId}`)
                : null;
            const previousNonce = previousDeviceId
                ? localStorage.getItem(`devicePrivateKeyNonce_${CURRENT_USER_ID}_${previousDeviceId}`)
                : null;
            const previousPublic = previousDeviceId
                ? localStorage.getItem(`devicePublicKey_${CURRENT_USER_ID}_${previousDeviceId}`)
                : null;

            // Повторное подтверждение seed на уже зарегистрированном браузере
            // не должно менять его ключевую пару: старые конверты чатов привязаны к ней.
            let previousDeviceKeyIsValid = false;
            if (previousDevice && previousEncrypted && previousNonce && previousPublic) {
                try {
                    const recoveredDevicePrivateKey = nacl.secretbox.open(
                        b64ToU8(previousEncrypted),
                        b64ToU8(previousNonce),
                        b64ToU8(keys.secret_key)
                    );
                    previousDeviceKeyIsValid = Boolean(
                        recoveredDevicePrivateKey
                        && recoveredDevicePrivateKey.length === nacl.box.secretKeyLength
                        && u8ToB64(nacl.scalarMult.base(recoveredDevicePrivateKey)) === previousPublic
                    );
                } catch (error) {
                    previousDeviceKeyIsValid = false;
                }
            }

            if (previousDeviceKeyIsValid) {
                await window.DAODESAccountKeyStorage.store(CURRENT_USER_ID, b64ToU8(keys.secret_key));
                const intended = '{{ session()->get("url.intended", "/chats") }}';
                window.location.href = intended;
                return;
            }

            // Новый UUID обязателен, если прежнее устройство отозвано или локальная
            // копия его приватного ключа потеряна. Повторно использовать UUID нельзя.
            const uuidBytes = nacl.randomBytes(16);
            uuidBytes[6] = (uuidBytes[6] & 0x0f) | 0x40;
            uuidBytes[8] = (uuidBytes[8] & 0x3f) | 0x80;
            const hex = Array.from(uuidBytes, byte => byte.toString(16).padStart(2, '0')).join('');
            const deviceId = `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;

            const deviceKeyPair = nacl.box.keyPair();
            const deviceNonce = nacl.randomBytes(nacl.secretbox.nonceLength);
            const encryptedDevicePrivateKey = nacl.secretbox(
                deviceKeyPair.secretKey,
                deviceNonce,
                b64ToU8(keys.secret_key)
            );
            if (!encryptedDevicePrivateKey) {
                throw new Error('Не удалось зашифровать приватный ключ устройства');
            }

            const deviceName = `DAODES Web · ${navigator.platform || 'Device'}`.slice(0, 120);
            const deviceResponse = await fetch('/messenger/devices', {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({
                    device_id: deviceId,
                    device_name: deviceName,
                    public_key: u8ToB64(deviceKeyPair.publicKey),
                    encrypted_private_key: u8ToB64(encryptedDevicePrivateKey),
                    nonce: u8ToB64(deviceNonce)
                })
            });
            const deviceResult = await deviceResponse.json();
            if (!deviceResponse.ok || deviceResult.status !== 'success') {
                throw new Error(deviceResult.message || 'Не удалось зарегистрировать это устройство');
            }

            localStorage.setItem(deviceIdKey, deviceId);

            // Секретный ключ устройства хранится локально только в зашифрованном виде.
            localStorage.setItem(`devicePrivateKeyEncrypted_${CURRENT_USER_ID}_${deviceId}`, u8ToB64(encryptedDevicePrivateKey));
            localStorage.setItem(`devicePrivateKeyNonce_${CURRENT_USER_ID}_${deviceId}`, u8ToB64(deviceNonce));
            localStorage.setItem(`devicePublicKey_${CURRENT_USER_ID}_${deviceId}`, u8ToB64(deviceKeyPair.publicKey));
            await window.DAODESAccountKeyStorage.store(CURRENT_USER_ID, b64ToU8(keys.secret_key));

            const intended = '{{ session()->get("url.intended", "/chats") }}';
            window.location.href = intended;
        } else {
            // Показываем ошибку без перезагрузки
            showError(data.message || '{{ __("auth.invalid_seed_phrase") }}');
        }
    } catch (e) {
        console.error('Ошибка сети:', e);
        showError('{{ __("auth.network_error") }}');
    }
}
</script>
@endsection