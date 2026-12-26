@php
    $deschatNavigation = [
        ['label' => 'Чаты', 'route' => 'chats.index', 'icon' => '◫'],
        ['label' => 'Звонки', 'route' => 'calls.index', 'icon' => '☎'],
        ['label' => 'Контакты', 'route' => 'contacts.index', 'icon' => '♙'],
        ['label' => 'Истории', 'route' => 'stories.index', 'icon' => '◉'],
        ['label' => 'Уведомления', 'route' => 'chats.notifications', 'icon' => '♢'],
        ['label' => 'Устройства', 'route' => 'messenger.devices.manage', 'icon' => '▣'],
    ];
@endphp
<header class="deschat-appbar" role="banner">
    <a class="deschat-appbrand" href="{{ route('chats.index') }}" aria-label="DESChat — к списку чатов">
        <span class="deschat-appbrand-mark" aria-hidden="true">D</span>
        <span class="deschat-appbrand-name">DESChat</span>
    </a>
    <nav class="deschat-appnav" aria-label="Навигация Messenger">
        @foreach ($deschatNavigation as $item)
            <a href="{{ route($item['route']) }}"
               class="{{ request()->routeIs($item['route']) ? 'is-active' : '' }}"
               @if (request()->routeIs($item['route'])) aria-current="page" @endif>
                <span class="deschat-appnav-icon" aria-hidden="true">{{ $item['icon'] }}</span>
                <span>{{ $item['label'] }}</span>
            </a>
        @endforeach
    </nav>
    <button class="deschat-appbar-command" type="button" data-deschat-command-open aria-label="Быстрая навигация (Ctrl+K)" title="Быстрая навигация · Ctrl+K">⌕</button>
    <button class="deschat-appbar-settings" type="button" data-deschat-open-settings aria-label="Настройки DESChat">⚙</button>
    <a class="deschat-appbar-new" href="{{ route('chats.create') }}" aria-label="Создать чат">
        <span aria-hidden="true">＋</span><span class="deschat-appbar-new-label">Новый чат</span>
    </a>
</header>
