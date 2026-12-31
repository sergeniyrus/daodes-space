@extends('template')

@section('title_page', 'Устройства Messenger')

@section('main')
<div class="container" style="max-width: 900px; margin: 32px auto; padding: 0 16px;">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:20px;">
        <div>
            <h1 style="font-size:26px;font-weight:700;margin:0 0 6px;">Устройства Messenger</h1>
            <p style="margin:0;color:#6b7280;">Управление браузерами и устройствами, зарегистрированными в аккаунте</p>
        </div>
        <a href="{{ route('chats.index') }}" style="text-decoration:none;">← Вернуться к чатам</a>
    </div>




    <div style="padding:14px 16px;border:1px solid #d97706;border-radius:10px;background:rgba(217,119,6,.08);margin-bottom:20px;">
        <strong>Важно о безопасности</strong>
        <p style="margin:6px 0 0;">
            Отзыв запрещает этому устройству получать сохранённые на сервере конверты ключей и удаляет их.
            Но если устройство уже получило ключ существующего чата, оно может сохранить его и продолжить читать
            историю и новые сообщения этого чата. Для полного отзыва доступа потребуется ротация ключей чатов —
            это отдельный следующий этап. Отзыв не удаляет историю чатов.
        </p>
    </div>

    <div data-messenger-devices data-user-id="{{ auth()->id() }}" data-csrf="{{ csrf_token() }}">
    <section style="padding:20px;border:1px solid #0d9488;border-radius:14px;margin:0 0 20px;background:rgba(13,148,136,.05);" data-qr-device-login>
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
            <div>
                <h2 style="font-size:19px;font-weight:700;margin:0 0 6px;">Подключить браузер по QR</h2>
                <p style="margin:0;color:#6b7280;">Откройте DESChat на телефоне, выберите QR и подтвердите вход. Текущая сессия телефона не завершится.</p>
            </div>
            <button type="button" data-qr-create style="border:0;color:#fff;background:#0d9488;border-radius:9px;padding:11px 16px;cursor:pointer;">Показать QR-код</button>
        </div>
        <div data-qr-panel hidden style="display:none;align-items:center;gap:20px;flex-wrap:wrap;margin-top:18px;">
            <canvas data-qr-canvas width="240" height="240" style="background:#fff;border-radius:10px;padding:8px;max-width:100%;"></canvas>
            <div style="flex:1;min-width:220px;">
                <p data-qr-status role="status" aria-live="polite" style="color:#6b7280;">Подготовка запроса…</p>
                <button type="button" data-qr-refresh style="border:1px solid #0d9488;color:#0d9488;background:transparent;border-radius:8px;padding:9px 13px;cursor:pointer;">Обновить QR</button>
            </div>
        </div>
    </section>
    <section data-device-pairing style="padding:20px;border:1px solid #2563eb;border-radius:14px;margin:0 0 20px;background:rgba(37,99,235,.05);">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
            <div>
                <h2 style="font-size:19px;font-weight:700;margin:0 0 6px;">Добавить новое устройство по QR</h2>
                <p style="margin:0;color:#6b7280;">Покажите QR на этом авторизованном устройстве. Новый DESChat отсканирует его, а вы сравните код безопасности и подтвердите подключение.</p>
            </div>
            <button type="button" data-pairing-create style="border:0;color:#fff;background:#2563eb;border-radius:9px;padding:11px 16px;cursor:pointer;">Добавить устройство</button>
        </div>
        <div data-pairing-panel hidden style="display:none;align-items:center;gap:20px;flex-wrap:wrap;margin-top:18px;">
            <canvas data-pairing-canvas width="240" height="240" style="background:#fff;border-radius:10px;padding:8px;max-width:100%;"></canvas>
            <div style="flex:1;min-width:240px;">
                <p data-pairing-status role="status" aria-live="polite" style="color:#6b7280;">Ожидаем сканирования новым устройством…</p>
                <p data-pairing-device style="font-weight:700;"></p>
                <p data-pairing-code style="font-size:20px;font-weight:800;letter-spacing:.5px;line-height:1.6;"></p>
                <p style="font-size:12px;color:#6b7280;">Сверьте все шесть слов с экраном нового телефона. Подтверждайте только если слова и имя устройства совпадают.</p>
                <button type="button" data-pairing-approve disabled style="border:0;color:#fff;background:#0d9488;border-radius:8px;padding:10px 14px;cursor:pointer;">Коды совпадают — подтвердить</button>
            </div>
        </div>
    </section>
        <p data-device-status role="status" aria-live="polite" style="min-height:24px;color:#6b7280;"></p>
        <button type="button" data-rotate-pending hidden style="margin:0 0 16px;border:1px solid #0d9488;color:#0d9488;background:transparent;border-radius:8px;padding:10px 14px;cursor:pointer;">Завершить ротацию ключей чатов</button>

        @forelse ($devices as $device)
            <article style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:16px;border:1px solid #d1d5db;border-radius:12px;margin-bottom:12px;">
                <div style="min-width:0;flex:1;">
                    <div style="font-weight:650;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                        <span>{{ $device->device_name ?: 'DAODES Web' }}</span>
                        @if ($device->revoked_at)
                            <span style="font-size:12px;color:#b91c1c;">Отозвано</span>
                        @endif
                    </div>
                    <div style="font-size:13px;color:#6b7280;margin-top:5px;">
                        Последняя активность:
                        {{ $device->last_seen_at ? \Illuminate\Support\Carbon::parse($device->last_seen_at)->format('d.m.Y H:i') : 'неизвестно' }}
                    </div>
                    <div style="font-size:11px;color:#9ca3af;margin-top:4px;overflow-wrap:anywhere;">{{ $device->device_uuid }}</div>
                </div>

                @if (!$device->revoked_at)
                    <button
                        type="button"
                        data-share-device="{{ $device->id }}"
                        data-device-uuid="{{ $device->device_uuid }}"
                        data-device-name="{{ $device->device_name ?: 'DAODES Web' }}"
                        data-device-public-key="{{ $device->public_key }}"
                        style="border:1px solid #0d9488;color:#0d9488;background:transparent;border-radius:8px;padding:9px 13px;cursor:pointer;"
                    >Передать ключи чатов</button>
                    <button
                        type="button"
                        data-revoke-device="{{ $device->id }}"
                        data-device-uuid="{{ $device->device_uuid }}"
                        data-device-name="{{ $device->device_name ?: 'DAODES Web' }}"
                        style="border:1px solid #dc2626;color:#dc2626;background:transparent;border-radius:8px;padding:9px 13px;cursor:pointer;"
                    >Отозвать устройство</button>
                @endif
            </article>
        @empty
            <p>Пока нет зарегистрированных устройств Messenger.</p>
        @endforelse
    </div>
</div>

@vite('resources/js/chat/device-management.js')
@endsection
