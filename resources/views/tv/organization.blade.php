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
            background:
                radial-gradient(circle at 15% 10%, rgba(0, 229, 212, .15), transparent 35%),
                radial-gradient(circle at 85% 85%, rgba(212, 175, 55, .13), transparent 35%),
                #07130f;
            background-image: @if($backgroundUrl) url('{{ $backgroundUrl }}'), @endif
                radial-gradient(circle at 15% 10%, rgba(0, 229, 212, .15), transparent 35%),
                radial-gradient(circle at 85% 85%, rgba(212, 175, 55, .13), transparent 35%),
                linear-gradient(135deg, #07130f, #101a18 55%, #07130f);
            background-size: @if($backgroundUrl) {{ $backgroundFit === 'stretch' ? '100% 100%' : $backgroundFit }}, @endif cover, cover, cover;
            background-position: center;
            background-attachment: fixed;
        }
        .tv-page { min-height: 100vh; padding: clamp(18px, 2.4vw, 46px); }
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
        .tv-section {
            min-width: 0; padding: 18px; border: 1px solid rgba(78,205,196,.48);
            border-radius: 16px; background: rgba(5,18,14,.86);
            box-shadow: 0 8px 28px rgba(0,0,0,.28);
        }
        /* TV4: WOK and pasta on the left; shawarma, then hot dogs below it on the right. */
        .tv-section--wok { grid-column: 1; grid-row: 1; }
        .tv-section--pasta { grid-column: 1; grid-row: 2; }
        .tv-section--shawarma { grid-column: 2; grid-row: 1; align-self: start; }
        .tv-section--hotdogs { grid-column: 2; grid-row: 2; align-self: start; }
        .tv-section-title {
            margin: 0 0 14px; padding: 0 0 12px;
            color: #f5d58a; border-bottom: 2px solid rgba(212,175,55,.55);
            font-size: clamp(22px, 2vw, 34px); line-height: 1.15;
            text-transform: uppercase; letter-spacing: .7px;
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
            color: #f5d58a;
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
            border: 1px solid rgba(218,183,111,.35);
            border-radius: 10px;
            background: rgba(13,34,26,.86);
        }
        .tv-shawarma-info { min-width: 0; }
        .tv-shawarma-name {
            color: #f5d58a;
            font-size: clamp(16px, 1.25vw, 22px);
            font-weight: 900;
            line-height: 1.1;
        }
        .tv-shawarma-description {
            margin-top: 4px;
            color: #e4e4dc;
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
        .tv-item-name { color: #f5d58a; font-size: clamp(17px, 1.35vw, 24px); font-weight: 800; line-height: 1.2; }
        .tv-item-description { margin-top: 5px; color: #e4e4dc; font-size: clamp(13px, 1vw, 17px); line-height: 1.25; }
        .tv-item-meta { display: flex; flex-direction: column; align-items: flex-end; gap: 4px; white-space: nowrap; }
        .tv-item-weight { color: #9caa9f; font-size: clamp(13px, 1vw, 17px); }
        .tv-item-price { color: #ffd700; font-size: clamp(20px, 1.65vw, 29px); font-weight: 900; }
        .tv-empty {
            grid-column: 1 / -1; padding: 40px 20px; text-align: center;
            color: #f5d58a; font-size: clamp(20px, 2vw, 30px);
            border: 1px dashed rgba(212,175,55,.5); border-radius: 16px;
            background: rgba(5,18,14,.75);
        }
        @media (max-width: 1100px) { .tv-sections { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 650px) {
            .tv-page { padding: 10px; }
            .tv-heading { margin-bottom: 12px; padding: 14px; border-radius: 12px; }
            .tv-brand { font-size: clamp(18px, 5vw, 27px); }
            .tv-number { padding: 9px 12px; font-size: 12px; letter-spacing: 1px; }
            .tv-sections { grid-template-columns: 1fr; gap: 12px; }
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
<body>
    <main class="tv-page">
        @if ($screen !== 4)
            <header class="tv-heading">
                <div class="tv-brand">{{ $organization->name }}</div>
                <div class="tv-number">МЕНЮ · {{ $screenName }}</div>
            </header>
        @endif

        <div class="tv-sections">
            @forelse ($sections as $section)
                <section class="tv-section {{ $screen === 4 && $section->name === 'Лапша WOK' ? 'tv-section--wok' : '' }} {{ $screen === 4 && $section->name === 'Паста' ? 'tv-section--pasta' : '' }} {{ $screen === 4 && str_contains(mb_strtolower($section->name), 'шаурма') ? 'tv-section--shawarma' : '' }} {{ $screen === 4 && str_contains(mb_strtolower($section->name), 'хот-дог') ? 'tv-section--hotdogs' : '' }}">
                    <h2 class="tv-section-title">{{ $section->name }}</h2>
                    <div class="tv-items">
                        @if ($screen === 4 && str_contains(mb_strtolower($section->name), 'шаурма'))
                            @php
                                // Группировка по той же схеме, что и на TV1:
                                // стандарт и «больше мяса» отображаются в одной строке.
                                $shawarmaRows = collect();

                                foreach ($section->items as $shawarmaItem) {
                                    $isMoreMeat = str_ends_with(
                                        mb_strtolower(trim($shawarmaItem->name)),
                                        '(больше мяса)'
                                    );

                                    $baseName = trim(preg_replace(
                                        '/\\s*\\(больше мяса\\)\\s*$/iu',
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

                            @if ($shawarmaRows->isNotEmpty())
                                <div class="tv-shawarma-head">
                                    <span></span>
                                    <span>СТАНДАРТ</span>
                                    <span>БОЛЬШЕ МЯСА</span>
                                </div>
                                @foreach ($shawarmaRows as $baseName => $shawarmaRow)
                                    @php
                                        $standardItem = $shawarmaRow['standard'];
                                        $moreMeatItem = $shawarmaRow['more'];
                                        $sourceItem = $standardItem ?? $moreMeatItem;
                                    @endphp
                                    <article class="tv-shawarma-row">
                                        <div class="tv-shawarma-info">
                                            <div class="tv-shawarma-name">{{ $baseName }}</div>
                                            @if ($sourceItem && $sourceItem->description)
                                                <div class="tv-shawarma-description">{{ $sourceItem->description }}</div>
                                            @endif
                                        </div>
                                        <div class="tv-shawarma-option">
                                            @if ($standardItem)
                                                <span class="tv-shawarma-weight">{{ $standardItem->weight !== null ? number_format((float) $standardItem->weight, 0, ',', ' ') : '' }} {{ $standardItem->unit }}</span>
                                                <span class="tv-shawarma-price">{{ number_format((float) $standardItem->price, 0, ',', ' ') }} ₽</span>
                                            @endif
                                        </div>
                                        <div class="tv-shawarma-option">
                                            @if ($moreMeatItem)
                                                <span class="tv-shawarma-weight">{{ $moreMeatItem->weight !== null ? number_format((float) $moreMeatItem->weight, 0, ',', ' ') : '' }} {{ $moreMeatItem->unit }}</span>
                                                <span class="tv-shawarma-price">{{ number_format((float) $moreMeatItem->price, 0, ',', ' ') }} ₽</span>
                                            @endif
                                        </div>
                                    </article>
                                @endforeach
                            @else
                                <div class="tv-item-description">Скоро в меню</div>
                            @endif
                        @else
                            @forelse ($section->items as $item)
                                <article class="tv-item">
                                    <div>
                                        <div class="tv-item-name">{{ $item->name }}</div>
                                        @if ($item->description)
                                            <div class="tv-item-description">{{ $item->description }}</div>
                                        @endif
                                    </div>
                                    <div class="tv-item-meta">
                                        @if ($item->weight !== null || $item->unit)
                                            <span class="tv-item-weight">{{ $item->weight !== null ? number_format((float) $item->weight, 0, ',', ' ') : '' }} {{ $item->unit }}</span>
                                        @endif
                                        <span class="tv-item-price">{{ number_format((float) $item->price, 0, ',', ' ') }} ₽</span>
                                    </div>
                                </article>
                            @empty
                                <div class="tv-item-description">Скоро в меню</div>
                            @endforelse
                        @endif
                    </div>
                </section>
            @empty
                <div class="tv-empty">Для этого экрана пока не назначены разделы меню.</div>
            @endforelse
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
