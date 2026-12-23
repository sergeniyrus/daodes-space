@extends('template')

@section('title_page')
    {{ __('login.title_page') }}
@endsection

@section('main')
<style>
.input_row{background:#000;color:#fff;border:1px solid #a0ff08;border-radius:5px;width:100%;padding:10px;margin:10px 0;box-sizing:border-box}
.input_row::placeholder{color:#ccc}
.button-container{display:flex;justify-content:center;align-items:center;margin:20px 0}
.link-buttons{display:flex;justify-content:center;gap:20px;margin-top:20px}
.link-buttons a,.link-buttons a img{height:100%}
.error-message{color:red;margin-top:5px;text-align:center}
label{display:block;margin:10px 0 5px;color:#fff}
.submit-button{background:none;border:0;cursor:pointer;padding:0}
.password-container{position:relative;width:100%}
.toggle-password{position:absolute;right:10px;top:50%;transform:translateY(-50%);cursor:pointer;color:#a0ff08;z-index:2;background:none;border:0;padding:0;font-size:16px}
.toggle-password:focus{outline:none}
.auth-session-status{margin-bottom:20px;color:#a0ff08;text-align:center}
.regwin{background:#0b0c18;border:1px solid gold;border-radius:20px;padding:20px;max-width:90%;min-width:280px;margin:20px auto;text-align:center}
.des-btn{display:inline-block;color:#000;font-size:xx-large;background:none;border:1px solid gold;border-radius:10px;box-shadow:none;transition:transform .3s ease}
.des-btn:hover{transform:scale(1.05);box-shadow:0 0 20px #d7fc09,0 0 40px #d7fc09,0 0 60px #d7fc09}
.likebtn{background:none}
</style>
<div class="header">
    <img src="/img/main/img_avatar.jpg" alt="Avatar" class="avatar">
    <div class="regwin">
        <div class="form-container">
            @if (session('status'))
                <div class="auth-session-status">{{ session('status') }}</div>
            @endif
            <form method="POST" action="{{ route('login') }}">
                @csrf
                <div>
                    <label for="name">{{ __('login.username') }}</label>
                    <input id="name" class="input_row" type="text" name="name" value="{{ old('name') }}" required autofocus autocomplete="username" placeholder="{{ __('login.username_placeholder') }}" />
                    @if ($errors->has('name')) <div class="error-message">{{ $errors->first('name') }}</div> @endif
                </div>
                <div class="mt-4">
                    <label for="password">{{ __('login.password') }}</label>
                    <div class="password-container">
                        <input id="password" class="input_row" type="password" name="password" required autocomplete="current-password" placeholder="{{ __('login.password_placeholder') }}" />
                        <button type="button" class="toggle-password" onclick="togglePasswordVisibility()" aria-label="Показать или скрыть пароль">👁️</button>
                    </div>
                    @if ($errors->has('password')) <div class="error-message">{{ $errors->first('password') }}</div> @endif
                </div>
                <div class="remember-me" style="text-align:left;margin:12px 0;color:#fff">
                    <label for="remember" style="display:inline-flex;align-items:center;gap:8px;cursor:pointer">
                        <input id="remember" type="checkbox" name="remember" value="1" checked>
                        {{ __('login.remember_me') }}
                    </label>
                </div>
                <br>
                <div class="button-container">
                    <button type="submit" class="submit-button" title="{{ __('login.login_button') }}">
                        <img src="/img/bottom/login.png" alt="{{ __('login.login_button') }}" class="des-btn">
                    </button>
                </div>
                <br>
                <div class="link-buttons">
                    <a href="{{ route('password.request') }}" title="{{ __('login.forgot_password') }}" class="likebtn">
                        <img src="/img/bottom/forgot2.png" alt="{{ __('login.forgot_password') }}" class="des-btn">
                    </a>
                    <a href="{{ route('register') }}" title="{{ __('login.register') }}" class="likebtn">
                        <img src="/img/bottom/registrat.png" alt="{{ __('login.register') }}" class="des-btn">
                    </a>
                </div>
            </form>

            <div class="qr-login-entry">
                <button type="button" id="qr-login-start" class="qr-login-start">
                    <span aria-hidden="true">▦</span> Войти по QR-коду
                </button>
                <div id="qr-login-panel" class="qr-login-panel" hidden>
                    <p class="qr-login-instruction">Откройте камеру телефона и отсканируйте код. Затем подтвердите вход на телефоне.</p>
                    <div id="qr-login-code" class="qr-login-code" aria-label="QR-код для входа"></div>
                    <p id="qr-login-message" class="qr-login-message" role="status" aria-live="polite"></p>
                    <button type="button" id="qr-login-retry" class="qr-login-retry" hidden>Создать новый QR-код</button>
                </div>
            </div>
        </div>
    </div>
</div>
<style>
.qr-login-entry { margin: 22px auto 4px; text-align: center; }
.qr-login-start, .qr-login-retry {
    padding: 11px 20px; color: gold; background: rgba(255,215,0,.06);
    border: 1px solid rgba(255,215,0,.65); border-radius: 10px;
    cursor: pointer; font-weight: 700;
}
.qr-login-start:hover, .qr-login-retry:hover { background: rgba(255,215,0,.14); }
.qr-login-panel {
    max-width: 340px; margin: 16px auto 0; padding: 18px;
    color: #fff; background: #111323; border: 1px solid rgba(255,215,0,.4);
    border-radius: 14px;
}
.qr-login-panel[hidden], .qr-login-retry[hidden] { display: none; }
.qr-login-instruction, .qr-login-message { color: #ccc; line-height: 1.5; }
.qr-login-code {
    display: flex; justify-content: center; align-items: center;
    width: 256px; min-height: 256px; max-width: 100%; margin: 14px auto;
    padding: 8px; box-sizing: border-box; background: #fff; border-radius: 8px;
}
.qr-login-code img, .qr-login-code canvas { max-width: 100%; height: auto; }
.qr-login-message { min-height: 24px; font-size: .9rem; }
</style>
<script src="{{ asset('js/vendor/qrcode.min.js') }}"></script>
<script>
function togglePasswordVisibility() {
    const passwordInput = document.getElementById('password');
    passwordInput.type = passwordInput.type === 'password' ? 'text' : 'password';
}
</script>

<script>
(() => {
    const startButton = document.getElementById('qr-login-start');
    const panel = document.getElementById('qr-login-panel');
    const codeBox = document.getElementById('qr-login-code');
    const message = document.getElementById('qr-login-message');
    const retryButton = document.getElementById('qr-login-retry');
    const rememberCheckbox = document.querySelector('input[name="remember"]');
    if (!startButton || !panel) return;

    const csrfToken = @json(csrf_token());
    const createUrl = @json(route('login.qr.create'));
    const statusUrlTemplate = @json(route('login.qr.status', ['challenge' => '__CHALLENGE__']));
    const completeUrlTemplate = @json(route('login.qr.complete', ['challenge' => '__CHALLENGE__']));
    let pollTimer = null;
    let activeChallenge = null;
    let activeBrowserKey = null;
    let completeRetryAt = 0;

    function stopPolling() {
        if (pollTimer) window.clearTimeout(pollTimer);
        pollTimer = null;
    }

    function showExpired(text) {
        stopPolling();
        message.textContent = text;
        retryButton.hidden = false;
    }

    async function completeLogin() {
        const completeUrl = completeUrlTemplate.replace('__CHALLENGE__', encodeURIComponent(activeChallenge));
        const completeResponse = await fetch(completeUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-QR-Browser-Key': activeBrowserKey }
        });
        const completed = await completeResponse.json().catch(() => ({}));

        if (completeResponse.ok && completed.redirect) {
            stopPolling();
            message.textContent = 'Вход выполнен. Перенаправляем…';
            window.location.assign(completed.redirect);
            return true;
        }

        if (completeResponse.status === 410) {
            showExpired(completed.message || 'Срок действия QR-кода истёк. Создайте новый код.');
            return true;
        }

        if (completeResponse.status === 429) {
            const retryAfter = Number(completeResponse.headers.get('Retry-After'));
            const retryAfterMs = Number.isFinite(retryAfter) && retryAfter > 0
                ? retryAfter * 1000
                : 60000;
            completeRetryAt = Date.now() + Math.min(Math.max(retryAfterMs, 5000), 120000);
            const retrySeconds = Math.ceil((completeRetryAt - Date.now()) / 1000);
            message.textContent = 'Сервер временно ограничил частоту запросов. Повторим завершение входа через ' + retrySeconds + ' сек.';
            return false;
        }

        if (completeResponse.status === 419 || completeResponse.status === 401 || completeResponse.status === 403) {
            showExpired((completed.message || 'Сервер отклонил завершение входа.') + ' Код ошибки: HTTP ' + completeResponse.status + '. Обновите страницу и создайте новый QR-код.');
            return true;
        }

        throw new Error('Завершение входа временно недоступно (HTTP ' + completeResponse.status + '). Повторяем…');
    }

    async function pollStatus() {
        if (!activeChallenge) return;
        try {
            const url = statusUrlTemplate.replace('__CHALLENGE__', encodeURIComponent(activeChallenge));
            const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json', 'X-QR-Browser-Key': activeBrowserKey } });
            if (!response.ok) throw new Error('Проверка статуса временно недоступна (HTTP ' + response.status + '). Повторяем…');
            const data = await response.json();

            if (data.status === 'approved' || data.status === 'consumed') {
                if (Date.now() >= completeRetryAt) {
                    message.textContent = data.status === 'approved'
                        ? 'Вход подтверждён. Выполняем авторизацию…'
                        : 'Завершаем подтверждённый вход…';
                    if (await completeLogin()) return;
                } else {
                    const retrySeconds = Math.ceil((completeRetryAt - Date.now()) / 1000);
                    message.textContent = 'Вход подтверждён. Ожидаем разрешения сервера на повторный запрос (' + retrySeconds + ' сек.)…';
                }
            } else if (data.status === 'expired') {
                showExpired('Срок действия QR-кода истёк. Создайте новый код.');
                return;
            } else if (data.status !== 'pending') {
                showExpired('Неизвестный статус QR-запроса. Создайте новый код.');
                return;
            }
        } catch (error) {
            message.textContent = (error.message || 'Временная ошибка соединения.') + ' Не закрывайте страницу, повторяем проверку…';
        }

        pollTimer = window.setTimeout(pollStatus, 1800);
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
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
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
