@extends('template')
@section('title_page') Рабочий кабинет — вход сотрудника @endsection

@section('main')
<style>
.employee-auth-page{max-width:460px;margin:40px auto 55px;padding:26px;background:radial-gradient(circle at top right,rgba(255,215,0,.07),transparent 38%),radial-gradient(circle at bottom left,rgba(0,229,255,.05),transparent 38%),linear-gradient(145deg,#0b0c18 0%,#111323 50%,#0b0c18 100%);border:1px solid rgba(255,215,0,.65);border-radius:22px;color:#fff;box-shadow:0 14px 45px rgba(0,0,0,.5)}
.employee-auth-title{margin:0 0 8px;color:gold;font-size:1.55rem;text-align:center;text-shadow:0 0 10px rgba(255,215,0,.2)}
.employee-auth-subtitle{margin:0 0 24px;color:#aaa;text-align:center;font-size:.9rem}
.employee-auth-label{display:block;margin:15px 0 7px;color:#ddd}
.employee-auth-input{display:block;box-sizing:border-box;width:100%;min-height:46px;padding:10px 13px;background:#080a12;color:#fff;border:1px solid rgba(0,229,255,.55);border-radius:10px;outline:none}
.employee-auth-input:focus{border-color:gold;box-shadow:0 0 9px rgba(255,215,0,.2)}
.employee-auth-error{margin-top:7px;color:#ff7777;font-size:.85rem}
.employee-auth-status{margin-bottom:15px;color:#00e5a8;text-align:center}
.employee-auth-button{display:block;width:100%;min-height:46px;margin-top:24px;background:#0b0c18;color:gold;border:1px solid gold;border-radius:23px;font-weight:700;cursor:pointer;transition:.2s}
.employee-auth-button:hover{background:gold;color:#0b0c18;box-shadow:0 0 14px rgba(255,215,0,.3)}
.employee-auth-note{margin-top:18px;color:#888;font-size:.8rem;line-height:1.5;text-align:center}
.employee-auth-note a{color:#00e5d4}.employee-auth-note a:hover{color:gold}
.employee-qr-entry{margin:20px auto;text-align:center}.employee-qr-start,.employee-qr-retry{padding:11px 20px;color:gold;background:rgba(255,215,0,.06);border:1px solid rgba(255,215,0,.65);border-radius:10px;cursor:pointer;font-weight:700}.employee-qr-panel{max-width:330px;margin:14px auto 0;padding:16px;background:#101321;border:1px solid rgba(255,215,0,.4);border-radius:12px}.employee-qr-panel[hidden],.employee-qr-retry[hidden]{display:none}.employee-qr-code{display:flex;justify-content:center;align-items:center;width:256px;min-height:256px;max-width:100%;margin:12px auto;padding:8px;box-sizing:border-box;background:#fff;border-radius:8px}.employee-qr-message{min-height:24px;color:#ccc;font-size:.88rem}
@media(max-width:520px){.employee-auth-page{margin:20px 10px 35px;padding:19px;border-radius:17px}.employee-auth-title{font-size:1.3rem}}
</style>
<div class="employee-auth-page">
    <h1 class="employee-auth-title">Рабочий кабинет</h1>
    <p class="employee-auth-subtitle">Вход для сотрудников организаций DAODES</p>
    <div class="employee-qr-entry">
        <button type="button" id="employee-qr-start" class="employee-qr-start">▦ Войти по QR-коду</button>
        <div id="employee-qr-panel" class="employee-qr-panel" hidden>
            <p class="employee-auth-note">Отсканируйте код в приложении DAODES Employee и подтвердите вход.</p>
            <div id="employee-qr-code" class="employee-qr-code" aria-label="QR-код для входа"></div>
            <p id="employee-qr-message" class="employee-qr-message" role="status" aria-live="polite"></p>
            <button type="button" id="employee-qr-retry" class="employee-qr-retry" hidden>Создать новый QR-код</button>
        </div>
    </div>
    @if (session('status')) <div class="employee-auth-status">{{ session('status') }}</div> @endif
    <form method="POST" action="{{ route('employee.login.store') }}">
        @csrf
        <label for="employee-phone" class="employee-auth-label">Номер телефона</label>
        <input id="employee-phone" class="employee-auth-input" type="tel" name="phone" value="{{ old('phone') }}" placeholder="+79991234567" autocomplete="username" inputmode="tel" required autofocus>
        @error('phone') <div class="employee-auth-error">{{ $message }}</div> @enderror
        <label for="employee-password" class="employee-auth-label">Пароль</label>
        <input id="employee-password" class="employee-auth-input" type="password" name="password" autocomplete="current-password" required>
        @error('password') <div class="employee-auth-error">{{ $message }}</div> @enderror
        <label style="display:flex;align-items:center;gap:9px;margin-top:16px;color:#ddd;font-size:.9rem;">
            <input id="employee-remember" type="checkbox" name="remember" value="1" checked style="width:17px;height:17px;accent-color:gold;">
            Запомнить меня на этом устройстве (30 дней)
        </label>
        <button type="submit" class="employee-auth-button">Войти</button>
    </form>
    <div class="employee-auth-note">Для входа необходим подтверждённый номер телефона и активное членство хотя бы в одной организации.</div>
    <div class="employee-auth-note"><a href="{{ route('employee.password.request') }}">Забыли пароль?</a></div>
    <div class="employee-auth-note">Получили приглашение? <a href="{{ route('employee.activate') }}">Подтвердите телефон и установите пароль</a>.</div>
</div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" referrerpolicy="no-referrer"></script>
<script>
(() => {
    const start = document.getElementById('employee-qr-start');
    const panel = document.getElementById('employee-qr-panel');
    const code = document.getElementById('employee-qr-code');
    const message = document.getElementById('employee-qr-message');
    const retry = document.getElementById('employee-qr-retry');
    const rememberCheckbox = document.getElementById('employee-remember');
    if (!start || !panel) return;

    const csrf = @json(csrf_token());
    const createUrl = @json(route('employee.login.qr.create'));
    const statusTemplate = @json(route('employee.login.qr.status', ['challenge' => '__CHALLENGE__']));
    const completeTemplate = @json(route('employee.login.qr.complete', ['challenge' => '__CHALLENGE__']));
    let challenge = null;
    let browserKey = null;
    let timer = null;

    function stop() {
        if (timer) window.clearTimeout(timer);
        timer = null;
    }

    function fail(text) {
        stop();
        message.textContent = text;
        retry.hidden = false;
    }

    async function poll() {
        if (!challenge) return;
        try {
            const url = statusTemplate.replace('__CHALLENGE__', encodeURIComponent(challenge));
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'X-QR-Browser-Key': browserKey}
            });
            if (!response.ok) throw new Error('Не удалось проверить запрос.');
            const data = await response.json();

            if (data.status === 'approved') {
                message.textContent = 'Подтверждено. Выполняем вход…';
                const completeUrl = completeTemplate.replace('__CHALLENGE__', encodeURIComponent(challenge));
                const completed = await fetch(completeUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-QR-Browser-Key': browserKey}
                });
                const result = await completed.json();
                if (!completed.ok || !result.redirect) throw new Error(result.message || 'Не удалось завершить вход.');
                stop();
                window.location.assign(result.redirect);
                return;
            }

            if (data.status === 'expired' || data.status === 'consumed') {
                fail('Срок действия QR-кода истёк. Создайте новый.');
                return;
            }

            timer = window.setTimeout(poll, 1800);
        } catch (error) {
            fail(error.message || 'Ошибка соединения. Создайте новый QR-код.');
        }
    }

    async function create() {
        stop();
        challenge = null;
        browserKey = null;
        code.innerHTML = '';
        retry.hidden = true;
        message.textContent = 'Создаём защищённый запрос…';
        panel.hidden = false;

        try {
            const response = await fetch(createUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf},
                body: JSON.stringify({ remember: !!rememberCheckbox?.checked })
            });
            const data = await response.json();
            if (!response.ok || !data.challenge_id || !data.confirm_url || !data.browser_key) {
                throw new Error(data.message || 'Не удалось создать QR-код.');
            }
            if (typeof QRCode === 'undefined') throw new Error('Не загрузился генератор QR-кода.');

            challenge = data.challenge_id;
            browserKey = data.browser_key;
            new QRCode(code, {text: data.confirm_url, width: 240, height: 240, correctLevel: QRCode.CorrectLevel.M});
            message.textContent = 'Ожидаем подтверждение с телефона. Код действует 2 минуты.';
            poll();
        } catch (error) {
            fail(error.message || 'Не удалось создать QR-код.');
        }
    }

    start.addEventListener('click', create);
    retry.addEventListener('click', create);
    window.addEventListener('pagehide', stop);
})();
</script>
@endpush
