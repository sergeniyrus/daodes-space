@extends('layouts.app')

@section('title_page', 'DAODES . SPACE · Вся экосистема')

@section('body_class', 'daodes-workspace-page')

@push('styles')
<style>
.ecosystem-page{max-width:1120px;margin:0 auto;padding:34px 22px 60px;color:#eef3ff}
.ecosystem-page h1{font-size:clamp(30px,5vw,46px);margin:8px 0 12px;color:#fff}
.ecosystem-page .eyebrow{font-size:12px;letter-spacing:.22em;text-transform:uppercase;color:#76dfff;font-weight:800}
.ecosystem-intro{max-width:760px;color:#aebbd8;line-height:1.7;margin-bottom:28px}
.ecosystem-back{display:inline-flex;margin-bottom:22px;color:#7bdfff;text-decoration:none}
.ecosystem-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.ecosystem-item{padding:22px;border-radius:20px;border:1px solid rgba(132,156,210,.22);background:linear-gradient(145deg,#172442,#0d142b)}
.ecosystem-item h2{margin:0 0 8px;font-size:20px;color:#fff}
.ecosystem-item p{margin:0;color:#afbdd9;line-height:1.6;font-size:14px}
.ecosystem-item a,.ecosystem-platform-note{display:inline-flex;margin-top:16px;color:#7bdfff;text-decoration:none;font-weight:700}
.ecosystem-state{display:inline-block;margin-bottom:12px;padding:5px 9px;border-radius:99px;background:rgba(73,179,255,.12);color:#8cddff;font-size:10px;font-weight:800;letter-spacing:.1em;text-transform:uppercase}
@media(max-width:650px){.ecosystem-page{padding:24px 14px 44px}.ecosystem-list{grid-template-columns:1fr}}
</style>
@endpush

@section('content')
<div class="ecosystem-page">
    <a class="ecosystem-back" href="{{ route('workspace.index') }}">← Рабочий стол</a>
    <div class="eyebrow">DAODES . SPACE</div>
    <h1>Вся экосистема</h1>
    <p class="ecosystem-intro">Единое пространство продуктов DAODES. Направления развиваются параллельно и постепенно объединяются общими механизмами авторизации, профиля и интеграции — без зависимости DESChat от доступности блокчейна.</p>

    <div class="ecosystem-list">
        <article class="ecosystem-item">
            <span class="ecosystem-state">Первый пользовательский продукт</span>
            <h2>DESChat</h2>
            <p>Мессенджер, звонки, сообщества, истории, обмен файлами и защищённая коммуникация.</p>
            <a href="{{ route('chats.index') }}">Открыть DESChat →</a>
        </article>
        <article class="ecosystem-item">
            <span class="ecosystem-state">Развитие платформы</span>
            <h2>DAODES Blockchain + Wallet</h2>
            <p>Кошелёк и доступные в текущем аккаунте инструменты; блокчейн-инфраструктура развивается отдельным контуром.</p>
            <a href="{{ route('wallet.index') }}">Открыть кошелёк →</a>
        </article>
        <article class="ecosystem-item">
            <span class="ecosystem-state">Бизнес-продукт</span>
            <h2>Ёлки Иголки</h2>
            <p>Инструменты организации: меню, заказы, персонал, обратная связь и цифровые TV-экраны.</p>
            <a href="{{ route('organizations.manage', ['organization' => 2]) }}">Открыть управление организацией →</a>
        </article>
        <article class="ecosystem-item">
            <span class="ecosystem-state">Android · MVP · офлайн</span>
            <h2>Калькулятор рецептов</h2>
            <p>Технологические рецепты, категории, ингредиенты и автоматический пересчёт под требуемый вес блюда. Данные хранятся локально на устройстве. Единая серверная авторизация и синхронизация пока не заявляются.</p>
            @if (str_contains(strtolower(request()->userAgent() ?? ''), 'android'))
                <a href="intent://launch#Intent;action=android.intent.action.MAIN;category=android.intent.category.LAUNCHER;package=recipe.calculator;end">Запустить на Android →</a>
            @else
                <span class="ecosystem-platform-note">Доступно в Android-приложении</span>
            @endif
        </article>
        <article class="ecosystem-item">
            <span class="ecosystem-state">В разработке</span>
            <h2>DES AI Engine</h2>
            <p>Общий интеллектуальный слой и локальные/защищённые AI-инструменты для продуктов экосистемы.</p>
        </article>
        <article class="ecosystem-item">
            <span class="ecosystem-state">В разработке</span>
            <h2>DES Independence</h2>
            <p>Независимые и устойчивые способы взаимодействия, маршрутизации и обмена данными.</p>
        </article>
        <article class="ecosystem-item">
            <span class="ecosystem-state">Лабораторный контур</span>
            <h2>DES Connect</h2>
            <p>Интеграционные адаптеры и проверка совместимости сервисов DAODES.</p>
        </article>
        <article class="ecosystem-item">
            <span class="ecosystem-state">План развития</span>
            <h2>DES Finance · DES Media · DES Market</h2>
            <p>Финансовые, медийные и торговые направления. Публичный доступ включается только после отдельной проверки готовности каждого продукта.</p>
        </article>
    </div>
</div>
@endsection
