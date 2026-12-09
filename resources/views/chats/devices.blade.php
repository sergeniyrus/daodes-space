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
