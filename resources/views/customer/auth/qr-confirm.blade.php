@extends('template')

@section('title_page')
    Подтверждение входа клиента
@endsection

@section('main')
<style>
.customer-qr-confirm{width:min(520px,calc(100% - 28px));margin:38px auto;padding:28px;box-sizing:border-box;color:#fff;text-align:center;background:linear-gradient(145deg,#0b0c18,#171a2b);border:1px solid rgba(255,215,0,.7);border-radius:20px;box-shadow:0 14px 45px rgba(0,0,0,.4)}
.customer-qr-confirm h1{color:gold;font-size:1.5rem;margin:0 0 14px}
.customer-qr-confirm p{color:#c6c6c6;line-height:1.55}
.customer-qr-device{margin:20px 0;padding:16px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.12);border-radius:12px;overflow-wrap:anywhere}
.customer-qr-actions{display:flex;flex-wrap:wrap;justify-content:center;gap:12px;margin-top:24px}
.customer-qr-actions button,.customer-qr-actions a{min-height:44px;padding:11px 20px;border-radius:10px;font-weight:700;text-decoration:none;cursor:pointer}
.customer-qr-yes{color:#111;background:gold;border:1px solid gold}
.customer-qr-no{color:#ddd;background:transparent;border:1px solid #666}
</style>

<div class="customer-qr-confirm">
    <h1>Подтвердить вход в клиентский кабинет?</h1>
    <p>Запрос создан в другом браузере. Если вы не узнаёте устройство, не подтверждайте вход.</p>

    <div class="customer-qr-device">
        <strong>Устройство:</strong><br>
        {{ $browserName }}
    </div>

    <div class="customer-qr-device">
        <strong>Вход будет выполнен в аккаунт:</strong><br>
        {{ $customerName }}
    </div>

    <p>Подтверждение разрешит вход в клиентский кабинет на компьютере. Пароль и SMS-код не передаются.</p>

    <form method="POST" action="{{ route('customer.login.qr.approve', ['challenge' => $challenge]) }}">
        @csrf
        <div class="customer-qr-actions">
            <button type="submit" class="customer-qr-yes">Подтвердить вход</button>
            <a href="{{ route('customer.organizations.index') }}" class="customer-qr-no">Отмена</a>
        </div>
    </form>
</div>
@endsection
