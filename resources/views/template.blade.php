@php
    $isDeschatStandalone = request()->routeIs(
        'chats.*',
        'contacts.*',
        'stories.*',
        'calls.*',
        'messenger.devices.*'
    ) || request()->is('chats*', 'contacts*', 'stories*', 'calls*', 'messenger/devices*');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b0c18">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">

    <title>@if ($isDeschatStandalone) DESChat · @endif @yield('title_page')</title>

<script>
    // Скрываем страницу до применения стилей
    document.documentElement.classList.add('no-js');
    document.documentElement.style.visibility = 'hidden';
    
    document.addEventListener('DOMContentLoaded', function() {
        document.documentElement.style.visibility = 'visible';
    });
    
    // Страховка: если что-то пошло не так, показываем через 3 секунды
    setTimeout(function() {
        document.documentElement.style.visibility = 'visible';
    }, 3000);
</script>


    {{-- Favicon --}}
    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">

    {{-- Шрифты --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Crimson+Text:wght@400;600&family=Montserrat:ital,wght@0,400;0,700;1,600&family=Noto+Serif:wght@400;700&display=swap" rel="stylesheet">

    {{-- Font Awesome --}}
    <link rel="stylesheet" href="{{ asset("vendor/fontawesome/css/all.min.css") }}">

    {{-- Cropper.js --}}
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/cropperjs@1.5.12/dist/cropper.min.css">

    {{-- Slick Carousel --}}
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/slick-carousel@1.8.1/slick/slick.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/slick-carousel@1.8.1/slick/slick-theme.css">

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    {{-- CDN-скрипты с defer, чтобы не блокировать рендеринг --}}
    <script defer src="https://cdn.jsdelivr.net/npm/tweetnacl/nacl.min.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/tweetnacl-util/nacl-util.min.js"></script>
    
    <script defer src="https://cdn.jsdelivr.net/npm/cropperjs@1.5.12/dist/cropper.min.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/ipfs-http-client/dist/index.min.js"></script>

    {{-- Vite: все ресурсы одним вызовом --}}
    @vite([
        'resources/css/main.css',
        'resources/css/ckeditor.css',
        'resources/css/organizations.css',
        'resources/js/bt_top.js',
    ])

    {{-- Стили из дочерних шаблонов --}}
    @stack('styles')
    @if ($isDeschatStandalone)
        @vite('resources/css/messenger-design-system.css')
        @vite('resources/css/deschat-standalone.css')
        @vite('resources/js/messenger-theme.js')
        @vite('resources/js/deschat-command-palette.js')
    @endif

</head>

<body class="@yield('body_class') {{ $isDeschatStandalone ? 'deschat-standalone' : '' }}">
    @unless (request()->routeIs('customer.*') || $isDeschatStandalone)
        @include('menu')
    @endunless
    @if ($isDeschatStandalone)
        @include('chats.partials.standalone-nav')
    @endif
    @yield('main')
    @unless (request()->routeIs('customer.*') || $__env->hasSection('hide_footer') || $isDeschatStandalone)
        @include('footer')
    @endunless
    @unless ($isDeschatStandalone)
        @include('components.cookie-consent')
    @endunless

    {{-- Скрипты из дочерних шаблонов (в конце body — правильно!) --}}
    @stack('scripts')

    @if (config('services.posthog.project_token') && config('services.posthog.host'))
        <script>
            !function(t,e){var o,n,p,r;e.__SV||(window.posthog=e,e._i=[],e.init=function(t,s,a){function g(t,e){var o=e.split(".");2==o.length&&(t=t[o[0]],e=o[1]),t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}}(p=t.createElement("script")).type="text/javascript",p.crossOrigin="anonymous",p.async=!0,p.src=s.api_host.replace(".i.posthog.com","-assets.i.posthog.com")+"/static/array.js",(r=t.getElementsByTagName("script")[0]).parentNode.insertBefore(p,r);var u=e;for(void 0!==a?u=e[a]=[]:a="posthog",u.people=u.people||[],u.toString=function(t){var e="posthog";return"posthog"!==a&&(e+="."+a),t||(e+=" (stub)"),e},u.people.toString=function(){return u.toString(1)+".people (stub)"},o="capture identify reset opt_out_capturing opt_in_capturing".split(" "),n=0;n<o.length;n++)g(u,o[n]);e._i.push([t,s,a])},e.__SV=1)}(document,window.posthog||[]);

            (function () {
                const projectToken = @json(config('services.posthog.project_token'));
                const apiHost = @json(config('services.posthog.host'));
                const currentUserId = @json(auth()->check() ? (string) auth()->id() : null);
                const currentRouteName = @json(request()->route()?->getName() ?? 'unknown');
                const safePagePath = '/' + currentRouteName.replace(/[^a-zA-Z0-9._-]/g, '').replace(/\./g, '/');

                const hasAnalyticsConsent = () => document.cookie
                    .split(';')
                    .some(cookie => cookie.trim() === 'cookie_consent=accepted');

                const initializePostHog = () => {
                    if (!hasAnalyticsConsent() || window.__daodesPostHogInitialized) {
                        return;
                    }

                    window.__daodesPostHogInitialized = true;
                    window.posthog.init(projectToken, {
                        api_host: apiHost,
                        autocapture: false,
                        capture_pageview: false,
                        capture_pageleave: false,
                        disable_session_recording: true,
                        disable_geoip: true,
                        person_profiles: 'identified_only',
                        persistence: 'localStorage',
                        respect_dnt: true
                    });

                    if (currentUserId) {
                        window.posthog.identify(currentUserId);
                    }

                    window.posthog.capture('$pageview', {
                        '$current_url': window.location.origin + safePagePath,
                        '$pathname': safePagePath,
                        '$title': document.title
                    });
                };

                window.addEventListener('daodes-cookie-consent-changed', function (event) {
                    if (event.detail?.choice === 'accepted') {
                        if (window.__daodesPostHogInitialized) {
                            window.posthog.opt_in_capturing();
                            if (currentUserId) {
                                window.posthog.identify(currentUserId);
                            }
                        } else {
                            initializePostHog();
                        }
                    } else if (event.detail?.choice === 'rejected') {
                        if (window.__daodesPostHogInitialized) {
                            window.posthog.opt_out_capturing();
                            window.posthog.reset();
                        }
                    }
                });

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', initializePostHog);
                } else {
                    initializePostHog();
                }

                document.addEventListener('submit', function (event) {
                    const form = event.target;
                    if (form instanceof HTMLFormElement && /\/logout(?:\?|$)/.test(form.action)) {
                        window.posthog?.reset?.();
                    }
                }, true);
            })();
        </script>
    @endif

    {{-- Онлайн-статус --}}
    @if (Auth::check())
        <script>
            (function() {
                'use strict';
                const ONLINE_ENDPOINT = "{{ route('user.online') }}";
                let heartbeatInterval = null;

                function sendOnline() {
                    fetch(ONLINE_ENDPOINT, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                        }
                    }).catch(() => {});
                }

                function startHeartbeat() {
                    sendOnline();
                    heartbeatInterval = setInterval(sendOnline, 25_000);
                }

                function stopHeartbeat() {
                    if (heartbeatInterval) {
                        clearInterval(heartbeatInterval);
                        heartbeatInterval = null;
                    }
                }

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', startHeartbeat);
                } else {
                    startHeartbeat();
                }

                document.addEventListener('visibilitychange', () => {
                    document.hidden ? stopHeartbeat() : startHeartbeat();
                });
            })();
        </script>
    @endif

    {{-- Проверка ключей только для основного аккаунта DAODES.
         Клиентский кабинет и портал сотрудников используют отдельные guards
         и не должны требовать локальный ключ чата DAODES. --}}
    @if (auth()->check() && !request()->routeIs('customer.*', 'employee.*'))
        <script>
            if (document.getElementById('setup-keys-page')) {
                console.log("[KEYCHECK] На странице setup-keys — пропуск.");
            } else {
                document.addEventListener("DOMContentLoaded", () => {
                    const CURRENT_USER_ID = {{ auth()->id() }};
                    const deviceId = localStorage.getItem(`messengerDeviceId_${CURRENT_USER_ID}`);

                    if (!deviceId) {
                        sessionStorage.setItem("url.intended", location.href);
                        window.location.href = "/setup-keys?new_device=1";
                        return;
                    }

                    fetch("/messenger/devices", {
                            credentials: "include",
                            headers: { "Accept": "application/json" }
                        })
                        .then(r => {
                            if (!r.ok) throw new Error("Не удалось проверить устройство");
                            return r.json();
                        })
                        .then(deviceData => {
                            const activeDevice = (deviceData.devices || []).find(device =>
                                device.device_uuid === deviceId && !device.revoked_at
                            );

                            if (!activeDevice) {
                                sessionStorage.setItem("url.intended", location.href);
                                window.location.href = "/setup-keys?new_device=1";
                                return null;
                            }

                            return fetch("{{ route('profile.has-public-key') }}", {
                                credentials: "include",
                                headers: { "Accept": "application/json" }
                            }).then(r => {
                                if (!r.ok) throw new Error("Не удалось проверить публичный ключ аккаунта");
                                return r.json();
                            });
                        })
                        .then(data => {
                            if (data && !data.has_public_key) {
                                sessionStorage.setItem("url.intended", location.href);
                                window.location.href = "/setup-keys";
                            }
                        })
                        .catch(err => {
                            // A temporary network/server error is not proof that the
                            // browser identity is missing. Never send the user into
                            // Seed recovery unless the successful checks above confirm
                            // that the local device UUID is absent or no longer active.
                            console.error("[KEYCHECK ERROR]", err);
                        });
                });
            }
        </script>
    @endif
</body>
</html>