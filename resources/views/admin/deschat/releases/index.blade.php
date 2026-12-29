@extends('layouts.app')

@section('content')
<div class="organization-container" style="max-width:980px;margin:32px auto;padding:24px">
    <h1 class="organization-title">Релизы DAODES DESChat</h1>
    <p style="color:#9aa8bb">Загрузка APK, проверка SHA-256 и публикация описания изменений в IPFS.</p>

    @if(session('success'))
        <div class="organization-alert success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="organization-alert error">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="organization-alert error">
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.deschat.releases.store') }}" enctype="multipart/form-data" style="display:grid;gap:14px;padding:22px;border:1px solid rgba(120,150,200,.25);border-radius:16px;margin:22px 0">
        @csrf
        <h2 style="margin:0">Опубликовать новую версию</h2>
        <label>Версия
            <input name="version" value="{{ old('version', '1.0.23') }}" placeholder="1.0.23" required pattern="\\d+\\.\\d+\\.\\d+([+-][A-Za-z0-9.-]+)?" style="display:block;width:100%;padding:12px;margin-top:6px" />
        </label>
        <label>Version code
            <input type="number" name="version_code" min="1" value="{{ old('version_code', 23) }}" required style="display:block;width:100%;padding:12px;margin-top:6px" />
        </label>
        <label>Название релиза
            <input name="title" value="{{ old('title', 'DAODES DESChat 1.0.23') }}" maxlength="255" required style="display:block;width:100%;padding:12px;margin-top:6px" />
        </label>
        <label>Описание изменений (каждое изменение с новой строки)
            <textarea name="description" rows="7" required maxlength="20000" style="display:block;width:100%;padding:12px;margin-top:6px">{{ old('description', "- Интегрирована продуктовая аналитика и диагностика ошибок без сбора содержимого переписки.\n- Добавлена публичная страница скачивания с QR-кодом и IPFS-манифестом релиза.\n- Улучшена потоковая загрузка APK с проверкой SHA-256 и размера.") }}</textarea>
        </label>
        <label>APK файл
            <input type="file" name="apk_file" accept=".apk,application/vnd.android.package-archive" required style="display:block;width:100%;padding:12px;margin-top:6px" />
            <small>Максимальный размер — 240 МБ. APK будет загружен в IPFS и проверен по SHA-256.</small>
        </label>
        <label><input type="checkbox" name="is_required" value="1" @checked(old('is_required'))> Обязательное обновление</label>
        <label>
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', true))> Сделать релиз активным для скачивания
        </label>
        <button type="submit" class="organization-button">Опубликовать релиз в IPFS</button>
    </form>

    <h2>История релизов</h2>
    @forelse($releases as $release)
        <article style="padding:16px;margin:12px 0;border:1px solid rgba(120,150,200,.2);border-radius:12px">
            <strong>{{ $release->version }} · {{ $release->title }}</strong>
            <div style="color:#9aa8bb;margin:6px 0">Build {{ $release->version_code }} · {{ $release->is_active ? 'Активен' : 'Неактивен' }} · {{ $release->released_at?->format('d.m.Y H:i') }}</div>
            <p style="white-space:pre-line">{{ $release->description }}</p>
            <small>APK CID: {{ $release->ipfs_cid }}</small><br>
            <small>Release notes CID: {{ $release->release_notes_cid }}</small><br>
            <small>SHA-256: {{ $release->apk_sha256 }}</small>
        </article>
    @empty
        <p>Релизы пока не опубликованы.</p>
    @endforelse
    {{ $releases->links() }}
</div>
@endsection
