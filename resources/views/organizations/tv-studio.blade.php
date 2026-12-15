@extends('organizations.layouts.management')

@section('title_page')
    Выбор TV-экрана — {{ $organization->name }}
@endsection

@section('management-content')
<style>
.tv-picker-page{max-width:1700px;margin:20px auto;padding:20px;color:#eaf0f6}
.tv-picker-head{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:20px}
.tv-picker-head h1{margin:0;color:#f0d58b;font-size:clamp(22px,2vw,32px)}
.tv-picker-head p{margin:6px 0 0;color:#aab8c7}
.tv-picker-actions{display:flex;gap:9px;flex-wrap:wrap}
.tv-picker-link{display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:9px 14px;border:1px solid #536a7b;border-radius:9px;background:#172534;color:#edf4fb;text-decoration:none;font-weight:700}
.tv-picker-link.primary{background:#d7b76b;color:#17202a;border-color:#d7b76b}
.tv-picker-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,390px),1fr));gap:18px}
.tv-picker-card{overflow:hidden;border:1px solid #35495b;border-radius:15px;background:#111e2a;box-shadow:0 12px 30px #0003}
.tv-picker-preview{position:relative;aspect-ratio:16/9;background:#080d16}
.tv-picker-preview iframe{display:block;width:100%;height:100%;border:0;pointer-events:none;background:#fff}
.tv-picker-meta{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px 15px}
.tv-picker-meta h2{margin:0;color:#f3d17b;font-size:18px}
.tv-picker-meta p{margin:5px 0 0;color:#9eacb8;font-size:12px}
.tv-picker-status{display:inline-flex;padding:4px 8px;border-radius:20px;background:#1d3b34;color:#91e0bd;font-size:11px;white-space:nowrap}
.tv-picker-status.empty{background:#293442;color:#b9c5d0}
@media(max-width:600px){.tv-picker-page{padding:10px}.tv-picker-meta{align-items:flex-start;flex-direction:column}.tv-picker-meta .tv-picker-link{width:100%}}
</style>

<div class="tv-picker-page">
    <header class="tv-picker-head">
        <div>
            <h1>🎛 Студия TV-экранов</h1>
            <p>{{ $organization->name }} · сначала выберите экран, затем откройте его отдельный редактор.</p>
        </div>
        <div class="tv-picker-actions">
            <a class="tv-picker-link" href="{{ route('organizations.manage', $organization) }}#tv">← Управление организацией</a>
        </div>
    </header>

    <div class="tv-picker-grid">
        @foreach($screens as $screen)
            <article class="tv-picker-card">
                <div class="tv-picker-preview">
                    <iframe
                        src="{{ route('organization.tv', $organization) }}?screen={{ $screen['number'] }}"
                        title="Предпросмотр {{ $screen['name'] }}"
                        loading="{{ $loop->first ? 'eager' : 'lazy' }}"
                    ></iframe>
                </div>
                <div class="tv-picker-meta">
                    <div>
                        <h2>TV{{ $screen['number'] }} · {{ $screen['name'] }}</h2>
                        <p>
                            @if($screen['sections_count'] > 0)
                                Выбрано разделов: {{ $screen['sections_count'] }}
                            @else
                                Состав разделов по текущим настройкам меню
                            @endif
                        </p>
                    </div>
                    <div style="display:flex;align-items:center;gap:9px;flex-wrap:wrap">
                        <span class="tv-picker-status {{ $screen['has_design'] ? '' : 'empty' }}">
                            {{ $screen['has_design'] ? 'Есть оформление' : 'Стандартное оформление' }}
                        </span>
                        <a class="tv-picker-link primary" href="{{ route('organizations.tv.constructor', [$organization, $screen['number']]) }}">
                            Настроить экран →
                        </a>
                    </div>
                </div>
            </article>
        @endforeach
    </div>
</div>
@endsection
