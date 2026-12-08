<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#07130f">
    <title>{{ $screen === 4 ? $screenName : $organization->name . ' — ' . $screenName }}</title>
    <style>
        * { box-sizing: border-box; }
        html, body { width: 100%; min-height: 100%; margin: 0; }
        body {
            min-height: 100vh;
            color: #fff;
            font-family: Arial, Helvetica, sans-serif;
            background-color: {{ $screen === 4 ? '#f5f7f2' : '#0a1a1a' }};
            background-image: @if($screen !== 4 && $backgroundUrl) url('{{ $backgroundUrl }}'), @endif
                linear-gradient(135deg, {{ $screen === 4 ? '#fbfcf8, #edf3ee 55%, #f8f4eb' : '#0a1a1a, #101a18 55%, #0a1a1a' }});
            background-size: @if($screen !== 4 && $backgroundUrl) {{ $backgroundFit === 'stretch' ? '100% 100%' : $backgroundFit }}, @endif cover;
            background-position: center;
            background-attachment: fixed;
        }
        .tv-page { min-height: 100vh; padding: clamp(7px, 1vw, 18px); }
        .tv-heading {
            display: flex; align-items: center; justify-content: space-between;
            gap: 20px; margin: 0 auto 28px; max-width: 1900px;
            padding: 18px 26px; border: 1px solid rgba(212,175,55,.65);
            border-radius: 18px; background: rgba(4,15,12,.82);
            box-shadow: 0 12px 35px rgba(0,0,0,.35);
        }
        .tv-brand { color: #f5d58a; font-size: clamp(24px, 3vw, 48px); font-weight: 900; letter-spacing: 1px; }
        .tv-heading--screen-only { justify-content: center; }
        .tv-number {
            flex: 0 0 auto; padding: 12px 22px; border: 1px solid #4ecdc4;
            border-radius: 30px; color: #4ecdc4; font-weight: 900;
            font-size: clamp(15px, 1.5vw, 25px); letter-spacing: 2px;
            background: rgba(10,55,50,.75);
        }
        .tv-sections {
            max-width: 1900px; margin: 0 auto;
            display: grid; grid-template-columns: repeat(2, minmax(0, 1fr));
            align-items: start; gap: 20px;
        }
        .tv-column {
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .tv-section {
            min-width: 0; padding: 14px;
            border: 1px solid rgba(218,183,111,.55);
            border-radius: 12px; background: rgba(8,22,17,.72);
            box-shadow: 0 8px 28px rgba(0,0,0,.28);
        }
        .tv-section-title {
            margin: 0 0 10px; padding: 0;
            color: gold; border: 0;
            font-size: clamp(22px, 2vw, 34px); line-height: 1.15;
            text-transform: uppercase; letter-spacing: .7px;
            text-shadow: 0 2px 3px rgba(0,0,0,.9), 0 0 10px rgba(212,175,55,.25);
        }
        .tv-items { display: grid; gap: 10px; }
        .tv-section--shawarma .tv-items { display: grid; grid-template-columns: 1fr; gap: 7px; }
        .tv-shawarma-head,
        .tv-shawarma-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(145px, .42fr) minmax(145px, .42fr);
            align-items: center;
            column-gap: 12px;
        }
        .tv-shawarma-head {
            padding: 0 14px 5px;
            color: gold;
            font-size: clamp(11px, .8vw, 15px);
            font-weight: 900;
            letter-spacing: 1px;
            text-align: center;
        }
        .tv-shawarma-head span:first-child { text-align: left; }
        .tv-shawarma-head span:nth-child(2) { grid-column: 2; }
        .tv-shawarma-head span:nth-child(3) { grid-column: 3; }
        .tv-shawarma-row {
            min-width: 0;
            min-height: 66px;
            padding: 8px 14px;
            border: 1px solid rgba(218,183,111,.55);
            border-radius: 12px;
            background: rgba(8,22,17,.72);
        }
        .tv-shawarma-info { min-width: 0; }
        .tv-shawarma-name {
            color: gold;
            font-size: clamp(16px, 1.25vw, 22px);
            font-weight: 900;
            line-height: 1.1;
        }
        .tv-shawarma-description {
            margin-top: 4px;
            color: #fff;
            font-size: clamp(11px, .82vw, 15px);
            line-height: 1.15;
        }
        .tv-shawarma-option {
            display: flex;
            align-items: baseline;
            justify-content: center;
            gap: 8px;
            min-width: 0;
            white-space: nowrap;
        }
        .tv-shawarma-weight {
            color: #9caa9f;
            font-size: clamp(12px, .9vw, 16px);
        }
        .tv-shawarma-price {
            color: #ffd700;
            font-size: clamp(17px, 1.45vw, 25px);
            font-weight: 900;
        }
        .tv-item {
            display: grid; grid-template-columns: minmax(0, 1fr) auto;
            align-items: center; gap: 10px; padding: 12px 14px;
            border: 1px solid rgba(218,183,111,.35); border-radius: 11px;
            background: rgba(13,34,26,.86);
        }
        .tv-item-name { color: gold; font-size: clamp(17px, 1.35vw, 24px); font-weight: 800; line-height: 1.2; }
        .tv-item-description { margin-top: 5px; color: #e4e4dc; font-size: clamp(13px, 1vw, 17px); line-height: 1.25; }
        .tv-item-meta { display: flex; flex-direction: column; align-items: flex-end; gap: 4px; white-space: nowrap; }
        .tv-item-weight { color: #928e86; font-size: clamp(13px, 1vw, 17px); }
        .tv-item-price { color: #ffd700; font-size: clamp(20px, 1.65vw, 29px); font-weight: 900; }
        .tv-empty {
            grid-column: 1 / -1; padding: 40px 20px; text-align: center;
            color: #f5d58a; font-size: clamp(20px, 2vw, 30px);
            border: 1px dashed rgba(212,175,55,.5); border-radius: 16px;
            background: rgba(5,18,14,.75);
        }
        /* TV4 — СВЕТЛОЕ, ВОЗДУШНОЕ ОФОРМЛЕНИЕ БЕЗ ФОТОФОНА */
        body.tv-screen--4 {
            color: #304137;
            background-color: #f5f7f2;
            background-image: linear-gradient(135deg, #fbfcf8, #edf3ee 55%, #f8f4eb);
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
        }
        .tv-screen--4 .tv-page {
            padding: clamp(16px, 2vw, 32px);
        }
        .tv-screen--4 .tv-sections {
            gap: clamp(14px, 1.5vw, 24px);
        }
        .tv-screen--4 .tv-column {
            gap: clamp(12px, 1.1vw, 18px);
        }
        .tv-screen--4 .tv-section {
            padding: clamp(12px, 1.15vw, 18px);
            border: 1px solid #e0e9df;
            border-radius: 18px;
            background: rgba(255, 255, 255, .86);
            box-shadow: 0 7px 24px rgba(49, 77, 57, .075);
            backdrop-filter: blur(5px);
        }
        .tv-screen--4 .tv-section-title {
            margin: 0 0 10px;
            padding: 2px 5px 7px;
            color: #42634d;
            font-size: clamp(21px, 1.65vw, 31px);
            letter-spacing: .35px;
            text-shadow: none;
        }
        .tv-screen--4 .tv-items {
            gap: 9px;
        }
        .tv-screen--4 .tv-item {
            padding: 9px 13px;
            border: 1px solid #e8eee6;
            border-radius: 13px;
            background: rgba(255, 255, 255, .96);
            box-shadow: 0 3px 11px rgba(52, 76, 57, .055);
        }
        .tv-screen--4 .tv-item-name,
        .tv-screen--4 .tv-shawarma-name {
            color: #344f3c;
            font-size: clamp(17px, 1.22vw, 25px);
            line-height: 1.22;
        }
        .tv-screen--4 .tv-item-description,
        .tv-screen--4 .tv-shawarma-description {
            color: #68766c;
            font-size: clamp(14px, .98vw, 18px);
            line-height: 1.38;
        }
        .tv-screen--4 .tv-item-weight,
        .tv-screen--4 .tv-shawarma-weight {
            color: #748579;
            font-size: clamp(14px, .95vw, 18px);
            font-weight: 700;
        }
        .tv-screen--4 .tv-item-price,
        .tv-screen--4 .tv-shawarma-price {
            color: #b87936;
            font-size: clamp(19px, 1.35vw, 27px);
            font-weight: 900;
        }
        .tv-screen--4 .tv-shawarma-head {
            color: #718777;
        }
        .tv-screen--4 .tv-shawarma-row {
            min-height: 0;
            padding: 8px 13px;
            border: 1px solid #e8eee6;
            border-radius: 13px;
            background: rgba(255, 255, 255, .96);
            box-shadow: 0 3px 11px rgba(52, 76, 57, .055);
        }
        .tv-screen--4 .tv-empty {
            color: #54705a;
            border-color: #dce8dc;
            background: rgba(255, 255, 255, .85);
        }
        /* TV4: визуальная система TV2 без фирменного логотипа */
        .tv-screen--4 .tv-page {
            padding: 30px;
        }
        .tv-screen--4 .tv-sections {
            gap: 18px;
        }
        .tv-screen--4 .tv-column {
            gap: 10px;
        }
        .tv-screen--4 .tv-section {
            padding: 10px;
            border: 1px solid rgba(218, 183, 111, .35);
            border-radius: 15px;
            background: rgba(35, 47, 40, .52);
            box-shadow: 0 4px 18px rgba(0, 0, 0, .3);
        }
        .tv-screen--4 .tv-section-title {
            margin: 0 0 5px;
            padding: 3px 5px 5px;
            color: #ffaa00;
            font-size: clamp(20px, 1.55vw, 30px);
            line-height: 1.2;
            text-shadow: none;
        }
        .tv-screen--4 .tv-items {
            gap: 8px;
        }
        .tv-screen--4 .tv-item {
            padding: 5px 12px;
            border: 1px solid rgba(218, 183, 111, .22);
            border-radius: 10px;
            background: rgba(42, 55, 48, .62);
            box-shadow: 0 3px 10px rgba(0, 0, 0, .22);
        }
        .tv-screen--4 .tv-item-name,
        .tv-screen--4 .tv-shawarma-name {
            color: #76d8fb;
            font-size: clamp(17px, 1.2vw, 26px);
            line-height: 1.2;
        }
        .tv-screen--4 .tv-item-description,
        .tv-screen--4 .tv-shawarma-description {
            color: #f1ead8;
            font-size: clamp(15px, 1.05vw, 20px);
            line-height: 1.4;
        }
        .tv-screen--4 .tv-item-weight,
        .tv-screen--4 .tv-shawarma-weight {
            color: #00ff15;
            font-size: clamp(15px, 1vw, 19px);
            font-weight: 700;
        }
        .tv-screen--4 .tv-item-price,
        .tv-screen--4 .tv-shawarma-price {
            color: #ffaa00;
            font-size: clamp(19px, 1.35vw, 28px);
        }
        .tv-screen--4 .tv-shawarma-head {
            color: #ffaa00;
        }
        .tv-screen--4 .tv-shawarma-row {
            min-height: 0;
            padding: 5px 12px;
            border: 1px solid rgba(218, 183, 111, .22);
            border-radius: 10px;
            background: rgba(42, 55, 48, .62);
            box-shadow: 0 3px 10px rgba(0, 0, 0, .22);
        }
        @media (max-width: 800px) {
            .tv-screen--4 .tv-page {
                padding: 15px;
            }
            .tv-screen--4 .tv-sections {
                grid-template-columns: 1fr;
                gap: 10px;
            }
            .tv-screen--4 .tv-column {
                gap: 10px;
            }
        }
        @media (max-width: 1100px) { .tv-sections { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 650px) {
            .tv-page { padding: 10px; }
            .tv-heading { margin-bottom: 12px; padding: 14px; border-radius: 12px; }
            .tv-brand { font-size: clamp(18px, 5vw, 27px); }
            .tv-number { padding: 9px 12px; font-size: 12px; letter-spacing: 1px; }
            .tv-sections { grid-template-columns: 1fr; gap: 12px; }
            .tv-column { gap: 12px; }
            .tv-section--wok, .tv-section--pasta, .tv-section--shawarma, .tv-section--hotdogs {
                grid-column: 1;
                grid-row: auto;
            }
            .tv-section { padding: 13px; }
            .tv-section-title { font-size: 21px; }
            .tv-item { padding: 10px; }
            .tv-item-name { font-size: 17px; }
            .tv-item-description { font-size: 13px; }
            .tv-item-price { font-size: 21px; }
        }
    </style>
</head>
<body class="{{ $screen === 4 ? 'tv-screen--4' : '' }}">
    <main class="tv-page">
        @if ($screen !== 4)
            <header class="tv-heading">
                <div class="tv-brand">{{ $organization->name }}</div>
                <div class="tv-number">МЕНЮ · {{ $screenName }}</div>
            </header>
        @endif

        <div class="tv-sections">
            @php
                $isLeftSection = fn ($section) => $screen === 4 && (
                    str_contains(mb_strtolower($section->name), 'шаурма')
                    || $section->name === 'Паста'
                );

                $isRightSection = fn ($section) => $screen === 4 && (
                    str_contains(mb_strtolower($section->name), 'хот-дог')
                    || $section->name === 'Лапша WOK'
                );

                $leftSections = $sections->filter($isLeftSection)->sortBy(
                    fn ($section) => str_contains(mb_strtolower($section->name), 'шаурма') ? 0 : 1
                );
                $rightSections = $sections->filter($isRightSection);
                $otherSections = $sections->reject(fn ($section) => $isLeftSection($section) || $isRightSection($section));
            @endphp

            <div class="tv-column">
                @forelse ($leftSections as $section)
                    @include('tv.partials.organization-section')
                @empty
                    @if ($rightSections->isEmpty() && $otherSections->isEmpty())
                        <div class="tv-empty">Для этого экрана пока не назначены разделы меню.</div>
                    @endif
                @endforelse
            </div>

            <div class="tv-column">
                @foreach ($rightSections as $section)
                    @include('tv.partials.organization-section')
                @endforeach
            </div>

            @foreach ($otherSections as $section)
                @include('tv.partials.organization-section')
            @endforeach
        </div>
    </main>
    @if($rotationSeconds > 0 && $screenCount > 1)
        <script>
            (() => {
                const nextScreen = {{ $screen >= $screenCount ? 1 : $screen + 1 }};
                window.setTimeout(() => {
                    const nextUrl = new URL(window.location.href);
                    nextUrl.searchParams.set('screen', String(nextScreen));
                    window.location.replace(nextUrl.toString());
                }, {{ $rotationSeconds * 1000 }});
            })();
        </script>
    @endif
</body>
</html>
