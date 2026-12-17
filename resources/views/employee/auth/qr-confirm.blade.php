@extends('template')

@section('title_page')
    Подтверждение входа сотрудника
@endsection

@section('main')
<style>
.employee-qr-confirm{width:min(520px,calc(100% - 28px));margin:38px auto;padding:28px;box-sizing:border-box;color:#fff;text-align:center;background:linear-gradient(145deg,#0b0c18,#171a2b);border:1px solid rgba(255,215,0,.7);border-radius:20px;box-shadow:0 14px 45px rgba(0,0,0,.4)}
.employee-qr-confirm h1{color:gold;font-size:1.5rem;margin:0 0 14px}
.employee-qr-confirm p{color:#c6c6c6;line-height:1.55}
.employee-qr-device{margin:20px 0;padding:16px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.12);border-radius:12px;overflow-wrap:anywhere}
.employee-qr-actions{display:flex;flex-wrap:wrap;justify-content:center;gap:12px;margin-top:24px}
.employee-qr-actions button,.employee-qr-actions a{min-height:44px;padding:11px 20px;border-radius:10px;font-weight:700;text-decoration:none;cursor:pointer}
.employee-qr-yes{color:#111;background:gold;border:1px solid gold}
.employee-qr-no{color:#ddd;background:transparent;border:1px solid #666}
</style>

<div class="employee-qr-confirm">
    <h1>Подтвердить вход в DAODES для сотрудника?</h1>
    <p>Запрос создан в другом браузере. Если вы не узнаёте устройство, не подтверждайте вход.</p>

    <div class="employee-qr-device">
        <strong>Устройство:</strong><br>
        {{ $browserName }}
    </div>

    <div class="employee-qr-device">
        <strong>Вы подтверждаете вход как:</strong><br>
        {{ $employeeName }}
    </div>

    <p>После подтверждения рабочий кабинет откроется на компьютере. Пароль и токен приложения не передаются.</p>

    <form method="POST" action="{{ route('employee.login.qr.approve', ['challenge' => $challenge]) }}">
        @csrf
        <div class="employee-qr-actions">
            <button type="submit" class="employee-qr-yes">Подтвердить вход</button>
            <a href="{{ route('employee.dashboard') }}" class="employee-qr-no">Отмена</a>
        </div>
    </form>
</div>
@endsection
