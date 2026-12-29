@extends('template')

@section('title_page', 'DAODES DESChat — скачать приложение')
@section('body_class', 'deschat-release-body')

@push('styles')
<style>
    body.deschat-release-body {
        background: radial-gradient(circle at 50% 0, #1d3158 0, #0b1020 48%);
        color: #eef3ff;
    }
    .deschat-release-page {
        width: min(calc(100% - 32px), 900px);
        margin: 38px auto;
        border: 1px solid rgba(135,164,220,.22);
        border-radius: 26px;
        padding: clamp(22px, 5vw, 42px);
        background: rgba(15,23,42,.94);
        box-shadow: 0 24px 80px rgba(0,0,0,.35);
        color: #eef3ff;
    }
    .deschat-release-page .brand {
        display:flex; align-items:center; gap:14px; margin-bottom:30px;
    }
    .deschat-release-page .brand-mark {
        width:54px; height:54px; border-radius:16px; display:grid; place-items:center;
        background:#16264a; color:#8eb4ff; font-weight:800; font-size:22px;
    }
    .deschat-release-page h1 {
        margin:0; font-size:clamp(28px,5vw,42px); letter-spacing:-.04em; color:#eef3ff;
    }
    .deschat-release-page .muted { color:#aab8d2; line-height:1.6; }
    .deschat-release-page .content {
        display:grid; grid-template-columns:minmax(0,1.3fr) minmax(190px,.7fr);
        gap:28px; align-items:center;
    }
    .deschat-release-page .version {
        display:inline-flex; padding:7px 11px; border-radius:999px;
        background:rgba(91,140,255,.14); color:#a9c5ff; font-weight:700; margin:16px 0;
    }
    .deschat-release-page .download {
        display:inline-flex; justify-content:center; align-items:center; min-height:50px;
        padding:0 22px; border-radius:14px; background:#5b8cff; color:#071226;
        font-weight:800; text-decoration:none; margin-top:18px;
    }
    .deschat-release-page .download:hover { background:#7aa3ff; }
    .deschat-release-page .qr-panel {
        padding:18px; border-radius:20px; background:#fff; color:#111827; text-align:center;
    }
    .deschat-release-page #deschat-qr { display:flex; justify-content:center; min-height:190px; }
    .deschat-release-page #deschat-qr img,
    .deschat-release-page #deschat-qr canvas { max-width:100%; height:auto; }
    .deschat-release-page .qr-caption { margin:12px 0 0; color:#475569; font-size:13px; }
    .deschat-release-page .notes {
        margin-top:30px; padding-top:24px; border-top:1px solid rgba(135,164,220,.18);
        white-space:pre-line; line-height:1.7;
    }
    .deschat-release-page .meta { font-size:12px; color:#8191ad; overflow-wrap:anywhere; }
    .deschat-release-page .empty {
        margin-top:18px; padding:18px; border:1px dashed rgba(135,164,220,.35);
        border-radius:14px; color:#c2cce0;
    }
    .deschat-release-page a.meta { color:#a9c5ff; }
    @media (max-width:620px) {
        .deschat-release-page .content { grid-template-columns:1fr; }
        .deschat-release-page .qr-panel { max-width:260px; margin:0 auto; width:100%; }
        .deschat-release-page .download { width:100%; }
    }
</style>
@endpush

@section('main')
<main class="deschat-release-page">
    <div class="brand">
        <div class="brand-mark">D</div>
        <div>
            <div style="font-weight:800;letter-spacing:.08em">DAODES</div>
            <div class="muted" style="font-size:13px">Защищённый мессенджер</div>
        </div>
    </div>

    <h1>DAODES DESChat</h1>
    <p class="muted">Общайтесь, звоните и обменивайтесь файлами в защищённом пространстве DAODES.</p>

    @if($release)
        <div class="content">
            <section>
                <span class="version">Android · версия {{ $release->version }}</span>
                <h2 style="margin:0 0 8px;color:#eef3ff">{{ $release->title }}</h2>
                <p class="muted">Сборка {{ $release->version_code }} · {{ $release->released_at?->format('d.m.Y') ?? 'Дата не указана' }}</p>
                <a class="download" href="{{ route('deschat.release.download') }}">Скачать APK</a>
                <p class="meta">SHA-256: {{ $release->apk_sha256 }}</p>
                <p class="meta">Размер: {{ number_format($release->apk_size / 1024 / 1024, 2, ',', ' ') }} МБ</p>
                <p class="meta">Android package: space.daodes.chat</p>
            </section>
            <aside class="qr-panel">
                <div id="deschat-qr" aria-label="QR-код страницы загрузки"></div>
                <p class="qr-caption">Откройте камеру телефона и наведите на QR-код</p>
            </aside>
        </div>

        <section class="notes">
            <h2 style="margin:0 0 10px;color:#eef3ff">Изменения версии</h2>
            <p>{{ $release->description }}</p>
            <p class="meta">Описание и сведения о сборке сохранены в IPFS.</p>
            <a class="meta" href="{{ config('services.ipfs.gateway') }}/ipfs/{{ $release->release_notes_cid }}" target="_blank" rel="noopener">Открыть JSON-релиз в IPFS</a>
        </section>

        @if($releases->count() > 1)
            <section class="notes">
                <h2 style="margin:0 0 12px;color:#eef3ff">История версий</h2>
                @foreach($releases->skip(1) as $previousRelease)
                    <article style="padding:12px 0;border-bottom:1px solid rgba(135,164,220,.12)">
                        <strong>{{ $previousRelease->version }} · {{ $previousRelease->title }}</strong>
                        <div class="meta">Build {{ $previousRelease->version_code }} · {{ $previousRelease->released_at?->format('d.m.Y') ?? 'Дата не указана' }}</div>
                        <p class="muted" style="margin:8px 0">{{ $previousRelease->description }}</p>
                        <a class="meta" href="{{ config('services.ipfs.gateway') }}/ipfs/{{ $previousRelease->release_notes_cid }}" target="_blank" rel="noopener">Описание этой версии в IPFS</a>
                    </article>
                @endforeach
            </section>
        @endif
    @else
        <div class="empty">
            <strong>Публичная сборка пока не опубликована.</strong>
            <p class="muted">Когда релиз будет загружен в IPFS через панель управления, здесь появятся версия, описание изменений и QR-код для скачивания.</p>
        </div>
    @endif
</main>
@endsection

@push('scripts')
@if($release)
    <script src="{{ asset('js/vendor/qrcode.min.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const target = document.getElementById('deschat-qr');
            if (target && typeof QRCode !== 'undefined') {
                new QRCode(target, {
                    text: @json(route('deschat.release.short')),
                    width: 190,
                    height: 190,
                    colorDark: '#0b1020',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.M
                });
            }

            const downloadButton = document.querySelector('.deschat-release-page .download');
            if (downloadButton) {
                downloadButton.addEventListener('click', function () {
                    const hasConsent = document.cookie.split(';')
                        .some(cookie => cookie.trim() === 'cookie_consent=accepted');

                    if (hasConsent && window.posthog && typeof window.posthog.capture === 'function') {
                        window.posthog.capture('deschat_apk_download_started', {
                            version: @json($release->version),
                            version_code: @json($release->version_code)
                        });
                    }
                });
            }
        });
    </script>
@endif
@endpush
