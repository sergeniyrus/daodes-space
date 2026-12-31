@extends('layouts.app')

@section('title_page', 'DAODES · Рабочий стол')

@section('body_class', 'daodes-workspace-page')

@push('styles')
<style>
.daodes-workspace{max-width:1240px;margin:0 auto;padding:34px 22px 64px;color:#eef3ff}
.daodes-workspace *{box-sizing:border-box}
.workspace-welcome{display:flex;align-items:flex-end;justify-content:space-between;gap:20px;margin-bottom:26px}
.workspace-eyebrow{font-size:12px;letter-spacing:.24em;text-transform:uppercase;color:#7bdcff;font-weight:700}
.workspace-welcome h1{font-size:clamp(30px,5vw,48px);line-height:1.08;margin:8px 0;color:#fff;font-weight:800}
.workspace-welcome p{margin:0;color:#aab8d5;font-size:15px}
.workspace-hero{position:relative;display:grid;grid-template-columns:1.1fr .9fr;gap:24px;align-items:center;overflow:hidden;padding:clamp(24px,4vw,44px);margin-bottom:26px;border:1px solid rgba(218,184,102,.55);border-radius:28px;background:radial-gradient(circle at 78% 30%,rgba(119,49,255,.22),transparent 35%),radial-gradient(circle at 10% 100%,rgba(0,195,255,.13),transparent 42%),linear-gradient(125deg,#090d1c,#10152b 58%,#171326);box-shadow:0 20px 60px rgba(0,0,0,.24)}
.workspace-hero:after{content:"";position:absolute;inset:0;pointer-events:none;background:linear-gradient(110deg,transparent 35%,rgba(89,126,255,.08),transparent 75%)}
.workspace-hero-copy,.workspace-hero-art{position:relative;z-index:1}
.workspace-brand{font-size:clamp(27px,4vw,42px);font-weight:900;letter-spacing:.035em;color:#fff}
.workspace-brand span{color:#e4c66e}
.workspace-hero h2{font-size:clamp(24px,3vw,34px);margin:12px 0 8px;color:#fff}
.workspace-hero p{max-width:560px;color:#c0cbea;line-height:1.6;margin:0 0 22px}
.workspace-action{display:inline-flex;align-items:center;gap:12px;padding:12px 19px;border-radius:999px;color:#07152d!important;text-decoration:none!important;font-weight:800;background:linear-gradient(100deg,#e4c66e,#fff0b5);box-shadow:0 8px 24px rgba(218,184,102,.2);transition:transform .2s ease,filter .2s ease}
.workspace-action:hover{transform:translateY(-2px);filter:brightness(1.08)}
.workspace-orbit{width:min(100%,300px);aspect-ratio:1;border-radius:30%;margin:auto;display:grid;place-items:center;overflow:hidden;border:1px solid rgba(94,206,255,.65);box-shadow:0 0 55px rgba(42,123,255,.25),inset 0 0 35px rgba(85,93,255,.18);position:relative}.workspace-orbit img{width:100%;height:100%;object-fit:cover}

.workspace-section-title{display:flex;align-items:center;justify-content:space-between;gap:15px;margin:30px 0 14px}
.workspace-section-title h2{font-size:20px;color:#fff;margin:0}
.workspace-section-title a{font-size:13px;color:#83dfff;text-decoration:none}
.workspace-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}
.workspace-card{min-height:210px;position:relative;display:flex;flex-direction:column;justify-content:space-between;gap:18px;padding:22px;border-radius:22px;border:1px solid rgba(218,184,102,.22);background:linear-gradient(145deg,rgba(24,27,42,.97),rgba(10,13,25,.98));color:#eef3ff;text-decoration:none!important;overflow:hidden;transition:transform .2s ease,border-color .2s ease,box-shadow .2s ease}
.workspace-card:hover{transform:translateY(-4px);border-color:rgba(228,198,110,.7);box-shadow:0 14px 35px rgba(0,0,0,.28),0 0 22px rgba(218,184,102,.08)}
.workspace-card.primary{border-color:rgba(228,198,110,.48);background:radial-gradient(circle at 100% 0,rgba(38,113,255,.18),transparent 42%),linear-gradient(145deg,#172137,#101321)}
.workspace-card-top{display:flex;align-items:center;justify-content:space-between;gap:14px}
.workspace-card-icon{width:62px;height:62px;border-radius:18px;display:grid;place-items:center;font-size:32px;background:linear-gradient(145deg,rgba(218,184,102,.15),rgba(38,119,164,.16));border:1px solid rgba(218,184,102,.34)}
.workspace-card h3{font-size:19px;color:#fff;margin:0 0 7px}
.workspace-card p{font-size:13px;line-height:1.55;color:#aebcda;margin:0}
.workspace-card-arrow{font-size:22px;color:#e4c66e}
.workspace-card .workspace-status{font-size:10px;letter-spacing:.12em;text-transform:uppercase;color:#e4c66e;font-weight:800}
.workspace-card-icon img.workspace-product-image{display:block;width:100%;height:100%;object-fit:contain;border-radius:17px}
.workspace-grid.secondary{grid-template-columns:repeat(2,minmax(0,1fr))}
.workspace-card.secondary{min-height:176px}
.workspace-card.secondary .workspace-card-icon{width:52px;height:52px;font-size:26px}
.workspace-note{margin-top:24px;padding:15px 18px;border:1px solid rgba(117,149,206,.2);border-radius:16px;background:rgba(12,20,43,.7);color:#9eaccb;font-size:12px;line-height:1.6}
@media(max-width:850px){.workspace-hero{grid-template-columns:1fr}.workspace-hero-art{display:none}.workspace-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:560px){.daodes-workspace{padding:24px 14px 44px}.workspace-welcome{display:block}.workspace-grid,.workspace-grid.secondary{grid-template-columns:1fr}.workspace-card{min-height:170px}.workspace-hero{border-radius:22px}.workspace-section-title{margin-top:24px}}
</style>
@endpush

@section('content')
<div class="daodes-workspace">
    <header class="workspace-welcome">
        <div>
            <div class="workspace-eyebrow">DAODES · ВАШЕ ЦИФРОВОЕ ПРОСТРАНСТВО</div>
            <h1>Рабочий стол</h1>
            <p>Единая точка входа в приложения, сервисы и инструменты DAODES.</p>
        </div>
    </header>

    <section class="workspace-hero" aria-labelledby="workspace-ecosystem-title">
        <div class="workspace-hero-copy">
            <div class="workspace-brand">DAODES<span>.</span>SPACE</div>
            <h2 id="workspace-ecosystem-title">Вся экосистема</h2>
            <p>Общение, блокчейн, кошелёк, бизнес-инструменты и новые цифровые продукты — в одном пространстве.</p>
            <a class="workspace-action" href="{{ route('workspace.ecosystem') }}">
                Открыть экосистему <span aria-hidden="true">→</span>
            </a>
        </div>
        <div class="workspace-hero-art" aria-hidden="true">
            <div class="workspace-orbit"><img src="{{ asset("images/daodes-ecosystem-icon.svg") }}" alt="DAODES . SPACE — Вся экосистема"></div>
        </div>
    </section>

    <div class="workspace-section-title">
        <h2>Основные направления</h2>
    </div>
    <section class="workspace-grid" aria-label="Основные направления DAODES">
        <a class="workspace-card primary" href="{{ route('chats.index') }}">
            <div class="workspace-card-top">
                <div class="workspace-card-icon"><img class="workspace-product-image" src="{{ asset('img/home/3.webp') }}" alt="DESChat — децентрализованный мессенджер"></div>
                <span class="workspace-card-arrow" aria-hidden="true">↗</span>
            </div>
            <div>
                <span class="workspace-status">Первый пользовательский продукт</span>
                <h3>DESChat</h3>
                <p>Защищённое общение, звонки, сообщества, истории и обмен файлами.</p>
            </div>
        </a>

        <a class="workspace-card" href="{{ route('wallet.index') }}">
            <div class="workspace-card-top">
                <div class="workspace-card-icon"><img class="workspace-product-image" src="{{ asset('img/home/2.webp') }}" alt="DAODES Blockchain"></div>
                <span class="workspace-card-arrow" aria-hidden="true">↗</span>
            </div>
            <div>
                <span class="workspace-status">Blockchain · Wallet</span>
                <h3>DAODES Blockchain + Wallet</h3>
                <p>Кошелёк и доступные финансовые инструменты DAODES. Блокчейн развивается параллельно.</p>
            </div>
        </a>

        <a class="workspace-card" href="{{ route('workspace.ecosystem') }}">
            <div class="workspace-card-top">
                <div class="workspace-card-icon"><img src="{{ asset("images/daodes-ecosystem-icon.svg") }}" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:17px"></div>
                <span class="workspace-card-arrow" aria-hidden="true">↗</span>
            </div>
            <div>
                <span class="workspace-status">Единый каталог</span>
                <h3>DAODES . SPACE</h3>
                <p>Все продукты, направления и сервисы экосистемы в одном каталоге.</p>
            </div>
        </a>
    </section>

    <div class="workspace-section-title">
        <h2>Продукты и инструменты</h2>
        <a href="{{ route('workspace.ecosystem') }}">Все направления →</a>
    </div>
    <section class="workspace-grid secondary" aria-label="Продукты и инструменты">
        <a class="workspace-card secondary" href="{{ route('organizations.manage', ['organization' => 2]) }}">
            <div class="workspace-card-top">
                <div class="workspace-card-icon">
                    <img src="{{ asset('images/workspace/YI-logo.jpg') }}" alt="Ёлки Иголки" style="width:100%;height:100%;object-fit:contain;border-radius:14px">
                </div>
                <span class="workspace-card-arrow" aria-hidden="true">↗</span>
            </div>
            <div>
                <h3>Ёлки Иголки</h3>
                <p>Управление организацией, меню, заказами и экранами заведения.</p>
            </div>
        </a>

        <a class="workspace-card secondary" href="{{ str_contains(strtolower(request()->userAgent() ?? ''), 'android') ? 'intent://launch#Intent;action=android.intent.action.MAIN;category=android.intent.category.LAUNCHER;package=recipe.calculator;end' : route('workspace.ecosystem') }}">
            <div class="workspace-card-top">
                <div class="workspace-card-icon"><img class="workspace-product-image" src="{{ asset('images/workspace/calk-logog.png') }}" alt="Калькулятор рецептов"></div>
                <span class="workspace-card-arrow" aria-hidden="true">↗</span>
            </div>
            <div>
                <h3>Калькулятор рецептов</h3>
                <p>Android-приложение для технологических карт и пересчёта ингредиентов. Работает локально, в том числе без интернета.</p>
            </div>
        </a>
    </section>

    <div class="workspace-note">
        Рабочий стол объединяет доступные сервисы, но не смешивает их данные и права. Разделы организаций остаются защищены своими ролями; локальные данные калькулятора рецептов не отправляются на сервер без отдельного согласованного механизма синхронизации.
    </div>
</div>
@endsection
