@extends('template')

@section('title_page')
    Подтверждение входа DAODES
@endsection

@section('main')
<style>
.qr-confirm {
    width: min(520px, calc(100% - 28px));
    margin: 38px auto;
    padding: 28px;
    box-sizing: border-box;
    color: #fff;
    text-align: center;
    background: linear-gradient(145deg, #0b0c18, #171a2b);
    border: 1px solid rgba(255, 215, 0, .7);
    border-radius: 20px;
    box-shadow: 0 14px 45px rgba(0,0,0,.4);
}
.qr-confirm h1 { color: gold; font-size: 1.55rem; margin: 0 0 14px; }
.qr-confirm p { color: #c6c6c6; line-height: 1.55; }
.qr-confirm-device {
    margin: 22px 0;
    padding: 16px;
    color: #fff;
    background: rgba(255,255,255,.05);
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 12px;
    overflow-wrap: anywhere;
}
.qr-confirm-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; margin-top: 24px; }
.qr-confirm-actions button, .qr-confirm-actions a {
    min-height: 44px;
    padding: 11px 20px;
    border-radius: 10px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
}
.qr-confirm-yes { color: #111; background: gold; border: 1px solid gold; }
.qr-confirm-no { color: #ddd; background: transparent; border: 1px solid #666; }
</style>

<div class="qr-confirm">
    <h1>Подтвердить вход в DAODES?</h1>
    <p>Запрос создан на другом устройстве. Если вы его не узнаёте, не подтверждайте вход.</p>

    <div class="qr-confirm-device">
        <strong>Устройство:</strong><br>
        {{ $browserName }}
    </div>

    <div class="qr-confirm-device">
        <strong>Вы подтверждаете вход как:</strong><br>
        {{ $userName }}
    </div>

    @if (str_contains($browserName, 'мобильный вход'))
        <p>Подтверждая запрос, вы разрешаете вход в приложение DAODES DESChat на другом устройстве.</p>
    @else
        <p>Подтверждая запрос, вы войдёте в этот аккаунт DAODES в браузере на компьютере.</p>
    @endif

    <form method="POST" action="{{ route('login.qr.approve', ['challenge' => $challenge]) }}">
        @csrf
        <div class="qr-confirm-actions">
            <button type="submit" class="qr-confirm-yes">Подтвердить вход</button>
            <a href="{{ route('home') }}" class="qr-confirm-no">Отмена</a>
        </div>
    </form>
</div>
@endsection
