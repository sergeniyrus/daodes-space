@extends('template')
@section('title_page') Вход клиента Ёлки Иголки! @endsection
@section('main')
<style>
.customer-auth-page{width:min(460px,calc(100% - 24px));margin:38px auto 55px;padding:26px;box-sizing:border-box;color:#fff;background:radial-gradient(circle at top right,rgba(255,215,0,.07),transparent 38%),radial-gradient(circle at bottom left,rgba(0,229,255,.05),transparent 38%),linear-gradient(145deg,#0b0c18 0%,#111323 50%,#0b0c18 100%);border:1px solid rgba(255,215,0,.65);border-radius:22px;box-shadow:0 14px 45px rgba(0,0,0,.5)}
.customer-auth-title{margin:0 0 8px;color:gold;font-size:1.5rem;text-align:center}
.customer-auth-note{margin:0 0 22px;color:#aaa;font-size:.9rem;line-height:1.5;text-align:center}
.customer-auth-label{display:block;margin:15px 0 7px;color:#ddd}
.customer-auth-input{display:block;box-sizing:border-box;width:100%;min-height:46px;padding:10px 13px;color:#fff;background:#080a12;border:1px solid rgba(0,229,255,.55);border-radius:10px;outline:none}
.customer-auth-input:focus{border-color:gold;box-shadow:0 0 9px rgba(255,215,0,.2)}
.customer-auth-button{display:block;width:100%;min-height:46px;margin-top:18px;color:gold;background:#0b0c18;border:1px solid gold;border-radius:23px;font-weight:700;cursor:pointer;transition:.2s}
.customer-auth-button:hover{color:#0b0c18;background:gold;box-shadow:0 0 14px rgba(255,215,0,.3)}
.customer-auth-status{margin-bottom:16px;color:#00e5a8;text-align:center}
.customer-auth-error{margin-top:7px;color:#ff7777;font-size:.85rem}
.customer-auth-link{display:block;margin-top:19px;color:#00e5d4;text-align:center;text-decoration:none}
.customer-auth-link:hover{color:gold}
.customer-remember{display:flex;align-items:flex-start;gap:9px;margin-top:16px;color:#ddd;font-size:.9rem;line-height:1.4}
.customer-remember input{width:18px;height:18px;margin:1px 0 0;accent-color:gold}
.customer-remember small{display:block;margin-top:3px;color:#999}
.customer-qr-entry{margin:22px auto 4px;text-align:center}
.customer-qr-start,.customer-qr-retry{padding:11px 20px;color:gold;background:rgba(255,215,0,.06);border:1px solid rgba(255,215,0,.65);border-radius:10px;cursor:pointer;font-weight:700}
.customer-qr-start:hover,.customer-qr-retry:hover{background:rgba(255,215,0,.14)}
.customer-qr-panel{max-width:340px;margin:16px auto 0;padding:18px;color:#fff;background:#111323;border:1px solid rgba(255,215,0,.4);border-radius:14px}
.customer-qr-panel[hidden],.customer-qr-retry[hidden]{display:none}
.customer-qr-instruction,.customer-qr-message{color:#ccc;line-height:1.5}
.customer-qr-code{display:flex;justify-content:center;align-items:center;width:256px;min-height:256px;max-width:100%;margin:14px auto;padding:8px;box-sizing:border-box;background:#fff;border-radius:8px}
.customer-qr-code img,.customer-qr-code canvas{max-width:100%;height:auto}
.customer-qr-message{min-height:24px;font-size:.9rem}
@media(max-width:520px){.customer-auth-page{margin:20px auto 35px;padding:19px;border-radius:17px}}
</style>
<div class="customer-auth-page">
    <h1 class="customer-auth-title">Вход клиента Ёлки Иголки!</h1>
    <p class="customer-auth-note">Введите номер телефона и пароль. SMS понадобится только при первой регистрации или восстановлении доступа.</p>
    @if (session('status')) <div class="customer-auth-status">{{ session('status') }}</div> @endif
    @error('qr') <div class="customer-auth-error">{{ $message }}</div> @enderror

    <form method="POST" action="{{ route('customer.login.store') }}" id="customer-login-form">
        @csrf
        <label for="customer-phone" class="customer-auth-label">Номер телефона</label>
        <input id="customer-phone" class="customer-auth-input" type="tel" name="phone" value="{{ old('phone') }}" maxlength="32" autocomplete="username" inputmode="tel" placeholder="+79991234567" required autofocus>
        @error('phone') <div class="customer-auth-error">{{ $message }}</div> @enderror

        <label for="customer-password" class="customer-auth-label">Пароль</label>
        <input id="customer-password" class="customer-auth-input" type="password" name="password" autocomplete="current-password" required>
        @error('password') <div class="customer-auth-error">{{ $message }}</div> @enderror

        <label class="customer-remember">
            <input type="checkbox" name="remember" value="1" {{ old('remember', true) ? 'checked' : '' }}>
            <span>Запомнить меня на этом устройстве
                <small>Не придётся вводить телефон и пароль при следующих посещениях. Не включайте на чужом устройстве.</small>
            </span>
        </label>

        <button type="submit" class="customer-auth-button">Войти</button>
    </form>

    <div class="customer-qr-entry">
        <button type="button" id="customer-qr-login-start" class="customer-qr-start">▦ Войти по QR-коду</button>
        <div id="customer-qr-login-panel" class="customer-qr-panel" hidden>
            <p class="customer-qr-instruction">Отсканируйте код телефоном, на котором уже открыт ваш клиентский кабинет, и подтвердите вход.</p>
            <div id="customer-qr-login-code" class="customer-qr-code" aria-label="QR-код для входа"></div>
            <p id="customer-qr-login-message" class="customer-qr-message" role="status" aria-live="polite"></p>
            <button type="button" id="customer-qr-login-retry" class="customer-qr-retry" hidden>Создать новый QR-код</button>
        </div>
    </div>

    <a href="{{ route('customer.password.request') }}" class="customer-auth-link">Первый вход? Регистрация по SMS / Забыли пароль?</a>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" referrerpolicy="no-referrer"></script>
<script>
(() => {
    const startButton = document.getElementById('customer-qr-login-start');
    const panel = document.getElementById('customer-qr-login-panel');
    const codeBox = document.getElementById('customer-qr-login-code');
    const message = document.getElementById('customer-qr-login-message');
    const retryButton = document.getElementById('customer-qr-login-retry');
    const rememberCheckbox = document.querySelector('#customer-login-form input[name="remember"]');
    if (!startButton || !panel) return;

    const csrfToken = @json(csrf_token());
    const createUrl = @json(route('customer.login.qr.create'));
    const statusUrlTemplate = @json(route('customer.login.qr.status', ['challenge' => '__CHALLENGE__']));
    const completeUrlTemplate = @json(route('customer.login.qr.complete', ['challenge' => '__CHALLENGE__']));
    let pollTimer = null;
    let activeChallenge = null;
    let activeBrowserKey = null;

    function stopPolling() {
        if (pollTimer) window.clearTimeout(pollTimer);
        pollTimer = null;
    }

    function showExpired(text) {
        stopPolling();
        message.textContent = text;
        retryButton.hidden = false;
    }

    async function pollStatus() {
        if (!activeChallenge) return;
        try {
            const url = statusUrlTemplate.replace('__CHALLENGE__', encodeURIComponent(activeChallenge));
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-QR-Browser-Key': activeBrowserKey }
            });
            if (!response.ok) throw new Error('Не удалось проверить статус запроса.');
            const data = await response.json();

            if (data.status === 'approved') {
                message.textContent = 'Вход подтверждён. Выполняем авторизацию…';
                const completeUrl = completeUrlTemplate.replace('__CHALLENGE__', encodeURIComponent(activeChallenge));
                const completeResponse = await fetch(completeUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-QR-Browser-Key': activeBrowserKey }
                });
                const completed = await completeResponse.json();
                if (!completeResponse.ok || !completed.redirect) {
                    throw new Error(completed.message || 'Не удалось завершить вход.');
                }
                stopPolling();
                window.location.assign(completed.redirect);
                return;
            }

            if (data.status === 'expired' || data.status === 'consumed') {
                showExpired('Срок действия QR-кода истёк. Создайте новый код.');
                return;
            }

            pollTimer = window.setTimeout(pollStatus, 1800);
        } catch (error) {
            showExpired(error.message || 'Ошибка соединения. Создайте новый QR-код.');
        }
    }

    async function createChallenge() {
        stopPolling();
        activeChallenge = null;
        activeBrowserKey = null;
        codeBox.innerHTML = '';
        retryButton.hidden = true;
        message.textContent = 'Создаём защищённый запрос…';
        panel.hidden = false;

        try {
            const response = await fetch(createUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ remember: !!rememberCheckbox?.checked })
            });
            const data = await response.json();
            if (!response.ok || !data.challenge_id || !data.confirm_url || !data.browser_key) {
                throw new Error(data.message || 'Не удалось создать QR-код.');
            }
            if (typeof QRCode === 'undefined') {
                throw new Error('Не загрузился генератор QR-кода. Обновите страницу.');
            }

            activeChallenge = data.challenge_id;
            activeBrowserKey = data.browser_key;
            new QRCode(codeBox, {
                text: data.confirm_url,
                width: 240,
                height: 240,
                colorDark: '#000000',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
            message.textContent = 'Ожидаем подтверждение с телефона… Код действует 2 минуты.';
            pollStatus();
        } catch (error) {
            showExpired(error.message || 'Не удалось создать QR-код.');
        }
    }

    startButton.addEventListener('click', createChallenge);
    retryButton.addEventListener('click', createChallenge);
    window.addEventListener('pagehide', stopPolling);
})();
</script>
@endsection
