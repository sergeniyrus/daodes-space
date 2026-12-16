@extends('template')

@section('title_page')
    Подтверждение входа сотрудника
@endsection

@section('main')
<div style="width:min(520px,calc(100% - 28px));margin:38px auto;padding:26px;box-sizing:border-box;color:#fff;text-align:center;background:#171a2b;border:1px solid gold;border-radius:18px">
    <h1 style="color:gold">Вход сотрудника DAODES</h1>
    <p>Этот QR-код предназначен для приложения сотрудника. Откройте приложение DAODES Employee и отсканируйте код повторно, чтобы подтвердить вход.</p>
    <p><strong>Браузер:</strong> {{ $browserName }}</p>
    <p>Не подтверждайте вход, если вы не узнаёте устройство.</p>
</div>
@endsection
