<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#17100d">
    <title>Шаурма и дёнер</title>
    <style>
        * { box-sizing: border-box; }
        html, body { width: 100%; min-height: 100%; margin: 0; }
        body {
            min-height: 100vh;
            color: #fff8ed;
            font-family: Inter, Arial, Helvetica, sans-serif;
            background-color: #17100d;
            background-image:
                @if($backgroundUrl) url('{{ $backgroundUrl }}'), @endif
                radial-gradient(ellipse at 12% 0%, #63351f 0%, transparent 42%),
                linear-gradient(135deg, #1a100d 0%, #251711 52%, #101715 100%);
            background-size:
                @if($backgroundUrl) {{ $backgroundFit === 'stretch' ? '100% 100%' : $backgroundFit }}, @endif
                cover, cover;
            background-position: center;
            background-attachment: fixed;
        }
        body::before {
            content: "";
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            background:
                radial-gradient(ellipse at 88% 12%, rgba(35, 155, 125, .17), transparent 38%),
                linear-gradient(120deg, rgba(14, 9, 7, .82), rgba(17, 12, 10, .72) 55%, rgba(8, 18, 16, .82));
            backdrop-filter: saturate(.88);
        }
        .tv5-page {
            position: relative;
            z-index: 1;
            width: min(100%, 2200px);
            min-height: 100vh;
            margin: 0 auto;
            padding: clamp(18px, 2.2vw, 42px);
        }
        .tv5-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: clamp(18px, 3vw, 54px);
            margin-bottom: clamp(20px, 2vw, 36px);
            padding: 0 4px 20px;
            border-bottom: 1px solid rgba(255, 202, 132, .24);
        }
        .tv5-logo {
            display: block;
            flex: 0 1 auto;
            width: clamp(170px, 20vw, 310px);
            max-height: 118px;
            height: auto;
            object-fit: contain;
            object-position: left center;
            opacity: .97;
            filter: drop-shadow(0 3px 9px rgba(0, 0, 0, .48));
        }
        .tv5-heading {
            flex: 0 1 auto;
            margin-left: auto;
            text-align: right;
        }
        .tv5-title {
            margin: 0;
            color: #fff0d9;
            font-size: clamp(34px, 4vw, 70px);
            font-weight: 950;
            line-height: .98;
            letter-spacing: -.045em;
            text-shadow: 0 5px 24px rgba(0,0,0,.4);
        }
        .tv5-title span { color: #ffb36e; }
        .tv5-section { margin: 0 0 22px; }
        .tv5-section-title {
            display: flex;
            align-items: center;
            gap: 14px;
            margin: 0 0 16px;
            color: #ffe2bd;
            font-size: clamp(20px, 1.65vw, 30px);
            font-weight: 900;
            letter-spacing: .045em;
            text-transform: uppercase;
        }
        .tv5-section-title::after {
            content: "";
            height: 1px;
            flex: 1;
            background: linear-gradient(90deg, rgba(255, 178, 111, .55), transparent);
        }
        .tv5-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: clamp(12px, 1.15vw, 22px);
        }
        .tv5-card {
            position: relative;
            display: grid;
            grid-template-columns: minmax(150px, 34%) minmax(0, 1fr);
            min-width: 0;
            overflow: hidden;
            border: 1px solid rgba(255, 196, 137, .22);
            border-radius: 20px;
            background: linear-gradient(125deg, rgba(83, 47, 31, .94), rgba(42, 31, 26, .96) 58%, rgba(24, 35, 30, .96));
            box-shadow: 0 14px 34px rgba(0,0,0,.28), inset 0 1px 0 rgba(255,255,255,.07);
        }
        .tv5-card::before {
            content: "";
            position: absolute;
            z-index: 3;
            top: 0;
            left: 18px;
            right: 18px;
            height: 2px;
            pointer-events: none;
            background: linear-gradient(90deg, transparent, #ffbd7d, #e97849, #70d6b3, transparent);
            opacity: .9;
        }
        .tv5-photo {
            position: relative;
            z-index: 1;
            align-self: stretch;
            min-height: 210px;
            margin: 8px;
            overflow: hidden;
            border-radius: 14px;
            background: linear-gradient(145deg, #9c5730, #3c2a22 55%, #1b3d34);
        }
        .tv5-photo::after {
            content: "";
            position: absolute;
            inset: 0;
            pointer-events: none;
            background: linear-gradient(90deg, transparent 60%, rgba(38, 27, 21, .3));
        }
        .tv5-photo img {
            display: block;
            width: 100%;
            height: 100%;
            min-height: 210px;
            border-radius: inherit;
            object-fit: cover;
        }
        .tv5-photo-placeholder {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            min-height: 210px;
            padding: 16px;
            color: rgba(255, 238, 216, .76);
            font-size: 13px;
            font-weight: 900;
            letter-spacing: .16em;
            text-align: center;
            text-transform: uppercase;
            background:
                radial-gradient(circle at 50% 35%, rgba(255, 193, 128, .22), transparent 38%),
                linear-gradient(145deg, #71442d, #2b2922 60%, #1b4037);
        }
        .tv5-content {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-width: 0;
            padding: clamp(14px, 1.25vw, 24px);
        }
        .tv5-name {
            margin: 0;
            color: #fff2df;
            font-size: clamp(20px, 1.75vw, 32px);
            font-weight: 950;
            line-height: 1.08;
            letter-spacing: -.02em;
        }
        .tv5-description {
            margin-top: 8px;
            color: #d7c7b6;
            font-size: clamp(12px, .95vw, 17px);
            line-height: 1.35;
        }
        .tv5-options {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 9px;
            margin-top: 16px;
        }
        .tv5-option {
            min-width: 0;
            padding: 11px 12px;
            border: 1px solid rgba(255, 203, 148, .2);
            border-radius: 13px;
            background: linear-gradient(145deg, rgba(117, 69, 43, .48), rgba(65, 46, 35, .58));
        }
        .tv5-option--more {
            border-color: rgba(112, 220, 184, .28);
            background: linear-gradient(145deg, rgba(24, 105, 83, .4), rgba(27, 59, 49, .62));
        }
        .tv5-option-label {
            display: block;
            margin-bottom: 6px;
            color: #f5c18d;
            font-size: clamp(10px, .72vw, 13px);
            font-weight: 950;
            letter-spacing: .1em;
            line-height: 1.15;
        }
        .tv5-option--more .tv5-option-label { color: #9ce8ca; }
        .tv5-option-weight {
            display: block;
            margin-bottom: 5px;
            color: #d8d0c4;
            font-size: clamp(11px, .82vw, 15px);
            font-weight: 700;
        }
        .tv5-option-price {
            display: block;
            color: #ffd18e;
            font-size: clamp(20px, 1.7vw, 31px);
            font-weight: 950;
            line-height: 1;
            white-space: nowrap;
        }
        .tv5-option--more .tv5-option-price { color: #a9f0d2; }
        .tv5-empty {
            grid-column: 1 / -1;
            padding: 44px 24px;
            border: 1px dashed rgba(255, 195, 135, .32);
            border-radius: 18px;
            color: #f5d6b5;
            background: rgba(31, 24, 20, .76);
            font-size: clamp(18px, 1.5vw, 27px);
            text-align: center;
        }
        @media (max-width: 1050px) {
            .tv5-grid { grid-template-columns: 1fr; }
            .tv5-card { grid-template-columns: minmax(160px, 30%) minmax(0, 1fr); }
        }
        @media (max-width: 620px) {
            .tv5-page { padding: 14px; }
            .tv5-header { align-items: center; flex-direction: row; gap: 12px; padding-bottom: 14px; }
            .tv5-logo { width: clamp(105px, 31vw, 170px); max-height: 76px; }
            .tv5-title { font-size: clamp(24px, 7vw, 38px); }
            .tv5-card { grid-template-columns: 1fr; }
            .tv5-photo, .tv5-photo img, .tv5-photo-placeholder { min-height: 190px; max-height: 230px; }
            .tv5-content { padding: 15px; }
            .tv5-name { font-size: 23px; }
            .tv5-options { gap: 7px; }
            .tv5-option { padding: 10px; }
        }
    </style>
</head>
<body>
    <main class="tv5-page">
        <header class="tv5-header">
            <img
                class="tv5-logo"
                src="{{ asset('images/org/2/elk-i-igolki-logo.png') }}"
                alt="{{ $organization->name }}"
            >
            <div class="tv5-heading">
                <h1 class="tv5-title">ШАУРМА <span>&</span> ДЁНЕР</h1>
            </div>
        </header>

        @forelse ($sections as $section)
            @php
                $shawarmaRows = collect();

                foreach ($section->items as $shawarmaItem) {
                    $isMoreMeat = str_ends_with(
                        mb_strtolower(trim($shawarmaItem->name)),
                        '(больше мяса)'
                    );

                    $baseName = trim(preg_replace(
                        '/\s*\(больше мяса\)\s*$/iu',
                        '',
                        $shawarmaItem->name
                    ));

                    if (!$shawarmaRows->has($baseName)) {
                        $shawarmaRows->put($baseName, [
                            'standard' => null,
                            'more' => null,
                        ]);
                    }

                    $row = $shawarmaRows->get($baseName);
                    $row[$isMoreMeat ? 'more' : 'standard'] = $shawarmaItem;
                    $shawarmaRows->put($baseName, $row);
                }
            @endphp

            <section class="tv5-section">
                @if ($sections->count() > 1)
                    <h2 class="tv5-section-title">{{ $section->name }}</h2>
                @endif

                <div class="tv5-grid">
                    @forelse ($shawarmaRows as $baseName => $shawarmaRow)
                        @php
                            $standardItem = $shawarmaRow['standard'];
                            $moreMeatItem = $shawarmaRow['more'];
                            $sourceItem = $standardItem ?? $moreMeatItem;
                        @endphp

                        <article class="tv5-card">
                            <div class="tv5-photo">
                                @if ($sourceItem && $sourceItem->image_url)
                                    <img
                                        src="{{ $sourceItem->image_url }}"
                                        alt="{{ $baseName }}"
                                        loading="lazy"
                                    >
                                @else
                                    <div class="tv5-photo-placeholder">Фото блюда</div>
                                @endif
                            </div>

                            <div class="tv5-content">
                                <div>
                                    <h2 class="tv5-name">{{ $baseName }}</h2>
                                    @if ($sourceItem && $sourceItem->description)
                                        <div class="tv5-description">{{ $sourceItem->description }}</div>
                                    @endif
                                </div>

                                <div class="tv5-options">
                                    @if ($standardItem)
                                        <div class="tv5-option">
                                            <span class="tv5-option-label">СТАНДАРТ</span>
                                            <span class="tv5-option-weight">
                                                {{ $standardItem->weight !== null ? number_format((float) $standardItem->weight, 0, ',', ' ') : '—' }} {{ $standardItem->unit }}
                                            </span>
                                            <span class="tv5-option-price">{{ number_format((float) $standardItem->price, 0, ',', ' ') }} ₽</span>
                                        </div>
                                    @endif

                                    @if ($moreMeatItem)
                                        <div class="tv5-option tv5-option--more">
                                            <span class="tv5-option-label">БОЛЬШЕ МЯСА</span>
                                            <span class="tv5-option-weight">
                                                {{ $moreMeatItem->weight !== null ? number_format((float) $moreMeatItem->weight, 0, ',', ' ') : '—' }} {{ $moreMeatItem->unit }}
                                            </span>
                                            <span class="tv5-option-price">{{ number_format((float) $moreMeatItem->price, 0, ',', ' ') }} ₽</span>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @empty
                        <div class="tv5-empty">Сейчас нет доступных блюд в этом разделе</div>
                    @endforelse
                </div>
            </section>
        @empty
            <div class="tv5-empty">Раздел «Шаурма и дёнер» пока не найден или временно недоступен.</div>
        @endforelse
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
