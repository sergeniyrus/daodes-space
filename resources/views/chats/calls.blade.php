@extends('template')

@section('title_page', 'Звонки')
@section('body_class', 'deschat-calls-page')
@section('hide_footer', true)

@section('main')
<main class="deschat-calls-shell" style="width:min(100% - 28px, 920px);margin:28px auto;padding:24px;border:1px solid rgba(0,229,255,.25);border-radius:20px;background:#101626;color:#e8eef8;">
    <header style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:20px;">
        <div>
            <p style="margin:0 0 6px;color:#00d9ee;font-size:.75rem;letter-spacing:.12em;">DESCHAT</p>
            <h1 style="margin:0;font-size:1.6rem;">Звонки</h1>
            <p style="margin:7px 0 0;color:#9eacc2;">Входящие, исходящие и пропущенные вызовы</p>
        </div>
        <a href="{{ route('chats.index') }}" style="color:#00d9ee;text-decoration:none;">‹ К чатам</a>
    </header>
    <div id="callHistoryStatus" role="status" aria-live="polite" style="color:#9eacc2;margin-bottom:12px;">Загружаем историю…</div>
    <section id="callHistoryList" aria-label="История звонков" style="display:grid;gap:10px;"></section>
</main>
@endsection
