<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#172b27">
    <title>{{ $organization->name }} — TV1</title>
    <style>
        * { box-sizing: border-box; }

        html, body {
            width: 100%;
            height: 100%;
            margin: 0;
        }

        body {
            min-height: 100vh;
            overflow: hidden;
            color: #f4fff9;
            font-family: Inter, Arial, Helvetica, sans-serif;
            background-color: #42635a;
            background-image:
                @if($backgroundUrl) url('{{ $backgroundUrl }}'), @endif
                radial-gradient(ellipse at 12% 0%, #5aab98 0%, transparent 46%),
                linear-gradient(135deg, #355e53 0%, #47756b 52%, #51476f 100%);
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
                radial-gradient(ellipse at 88% 12%, rgba(87, 116, 255, .16), transparent 38%),
                linear-gradient(120deg, rgba(17, 37, 32, .4), rgba(18, 42, 39, .32) 55%, rgba(31, 25, 49, .4));
            backdrop-filter: saturate(.9);
        }

        .tv1-page {
            position: relative;
            z-index: 1;
            display: flex;
            flex-direction: column;
            width: min(100%, 2400px);
            height: 100vh;
            min-height: 600px;
            margin: 0 auto;
            padding: clamp(12px, 1.35vw, 26px);
        }

        /* В шапке только логотип — без текстового заголовка. */
        .tv1-header {
            display: flex;
            flex: 0 0 auto;
            align-items: center;
            justify-content: flex-start;
            min-height: clamp(66px, 8vh, 104px);
            margin-bottom: clamp(12px, 1.2vw, 20px);
            padding: 0 4px 10px;
        }

        .tv1-logo {
            display: block;
            width: clamp(145px, 17vw, 260px);
            max-height: clamp(62px, 8vh, 100px);
            height: auto;
            object-fit: contain;
            object-position: left center;
            opacity: .98;
            filter: drop-shadow(0 3px 9px rgba(0, 0, 0, .42));
        }

        .tv1-columns {
            display: grid;
            flex: 1 1 auto;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1fr);
            gap: clamp(10px, 1.1vw, 20px);
            min-height: 0;
        }

        .tv1-column {
            display: flex;
            flex-direction: column;
            gap: clamp(10px, 1vh, 16px);
            min-width: 0;
            min-height: 0;
        }

        .tv1-panel {
            display: flex;
            flex: 1 1 0;
            flex-direction: column;
            min-width: 0;
            min-height: 0;
            padding: clamp(9px, .85vw, 16px);
            overflow: hidden;
            border: 1px solid rgba(126, 225, 203, .25);
            border-radius: 20px;
            background: linear-gradient(145deg, rgba(25, 57, 49, .68), rgba(27, 40, 43, .72));
            box-shadow: 0 14px 34px rgba(0,0,0,.22), inset 0 1px 0 rgba(255,255,255,.07);
            backdrop-filter: blur(7px);
        }

        .tv1-middle .tv1-panel {
            flex: var(--section-weight, 1) 1 0;
        }

        .tv1-panel--pasta {
            border-color: rgba(192, 166, 255, .3);
            background: linear-gradient(145deg, rgba(73, 48, 112, .68), rgba(35, 34, 57, .76));
        }

        .tv1-panel--grill {
            border-color: rgba(192, 166, 255, .3);
            background: linear-gradient(145deg, rgba(73, 48, 112, .68), rgba(35, 34, 57, .76));
        }

        .tv1-panel--hotdogs {
            border-color: rgba(255, 166, 100, .28);
            background: linear-gradient(145deg, rgba(105, 61, 39, .72), rgba(57, 47, 42, .78));
        }

        .tv1-section-title {
            display: flex;
            flex: 0 0 auto;
            align-items: center;
            gap: 10px;
            margin: 0 0 clamp(8px, .8vw, 14px);
            color: #caffee;
            font-size: clamp(17px, 1.45vw, 27px);
            font-weight: 950;
            line-height: 1.1;
            letter-spacing: .035em;
            text-transform: uppercase;
            text-shadow: 0 3px 15px rgba(0,0,0,.38);
        }

        .tv1-section-title::after {
            content: "";
            flex: 1;
            height: 2px;
            min-width: 10px;
            border-radius: 2px;
            background: linear-gradient(90deg, rgba(111, 230, 199, .62), transparent);
        }

        .tv1-panel--pasta .tv1-section-title,
        .tv1-panel--grill .tv1-section-title { color: #e2d5ff; }

        .tv1-panel--pasta .tv1-section-title::after,
        .tv1-panel--grill .tv1-section-title::after {
            background: linear-gradient(90deg, rgba(184, 145, 255, .7), transparent);
        }

        .tv1-panel--hotdogs .tv1-section-title { color: #ffe0bd; }
        .tv1-panel--hotdogs .tv1-section-title::after {
            background: linear-gradient(90deg, rgba(255, 177, 110, .7), transparent);
        }

        .tv1-grid {
            display: grid;
            flex: 1 1 auto;
            grid-template-columns: minmax(0, 1fr);
            grid-template-rows: repeat(var(--item-count, 1), minmax(0, 1fr));
            gap: clamp(7px, .65vw, 12px);
            min-height: 0;
        }

        .tv1-card {
            position: relative;
            display: grid;
            grid-template-columns: minmax(82px, 31%) minmax(0, 1fr);
            min-width: 0;
            min-height: 0;
            overflow: hidden;
            border: 1px solid rgba(111, 225, 199, .25);
            border-radius: 16px;
            background: linear-gradient(125deg, rgba(73, 139, 119, .94), rgba(65, 111, 102, .95) 58%, rgba(92, 82, 130, .95));
            box-shadow: 0 9px 22px rgba(0,0,0,.22), inset 0 1px 0 rgba(255,255,255,.07);
        }

        .tv1-card::before {
            content: "";
            position: absolute;
            z-index: 3;
            top: 0;
            left: 14px;
            right: 14px;
            height: 2px;
            pointer-events: none;
            background: linear-gradient(90deg, transparent, #8ff5d8, #35cdbb, #b8fff0, transparent);
            opacity: .95;
        }

        .tv1-panel--pasta .tv1-card,
        .tv1-panel--grill .tv1-card {
            border-color: rgba(192, 166, 255, .3);
            background: linear-gradient(125deg, rgba(73, 48, 112, .96), rgba(43, 37, 72, .96) 58%, rgba(28, 31, 48, .97));
        }

        .tv1-panel--pasta .tv1-card::before,
        .tv1-panel--grill .tv1-card::before {
            background: linear-gradient(90deg, transparent, #e0c2ff, #a58aff, #f1d7ff, transparent);
        }

        .tv1-panel--hotdogs .tv1-card {
            border-color: rgba(255, 166, 100, .28);
            background: linear-gradient(125deg, rgba(153, 89, 54, .94), rgba(105, 70, 52, .95) 58%, rgba(73, 62, 55, .95));
        }

        .tv1-panel--hotdogs .tv1-card::before {
            background: linear-gradient(90deg, transparent, #ffd09a, #f17b43, #ffe5bd, transparent);
        }

        .tv1-photo {
            position: relative;
            align-self: stretch;
            min-width: 0;
            min-height: 0;
            margin: 6px;
            overflow: hidden;
            border-radius: 12px;
            background: linear-gradient(145deg, #237d70, #244c4b 55%, #252b48);
        }

        .tv1-panel--pasta .tv1-photo,
        .tv1-panel--grill .tv1-photo {
            background: linear-gradient(145deg, #8761b5, #493d70 55%, #282b48);
        }

        .tv1-panel--hotdogs .tv1-photo {
            background: linear-gradient(145deg, #b96836, #633e2e 55%, #3d2c25);
        }

        .tv1-photo::after {
            content: "";
            position: absolute;
            inset: 0;
            pointer-events: none;
            background: linear-gradient(90deg, transparent 60%, rgba(13, 24, 23, .28));
        }

        .tv1-photo img {
            display: block;
            width: 100%;
            height: 100%;
            min-height: 0;
            border-radius: inherit;
            object-fit: cover;
        }

        .tv1-photo-placeholder {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 100%;
            min-height: 0;
            padding: 8px;
            color: rgba(238, 255, 249, .78);
            font-size: clamp(9px, .65vw, 12px);
            font-weight: 900;
            letter-spacing: .12em;
            text-align: center;
            text-transform: uppercase;
            background: radial-gradient(circle at 50% 35%, rgba(142, 255, 222, .2), transparent 38%), linear-gradient(145deg, #286e64, #253d40 60%, #292d49);
        }

        .tv1-panel--pasta .tv1-photo-placeholder,
        .tv1-panel--grill .tv1-photo-placeholder {
            background: radial-gradient(circle at 50% 35%, rgba(222, 194, 255, .22), transparent 38%), linear-gradient(145deg, #7656a2, #393451 60%, #292d49);
        }

        .tv1-panel--hotdogs .tv1-photo-placeholder {
            background: radial-gradient(circle at 50% 35%, rgba(255, 197, 138, .22), transparent 38%), linear-gradient(145deg, #8b4e2e, #44302a 60%, #392c28);
        }

        .tv1-content {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-width: 0;
            min-height: 0;
            padding: clamp(7px, .7vw, 13px);
        }

        .tv1-name {
            margin: 0;
            color: #edfff9;
            font-size: clamp(14px, 1.15vw, 22px);
            font-weight: 950;
            line-height: 1.08;
            letter-spacing: -.02em;
            overflow-wrap: anywhere;
        }

        .tv1-panel--pasta .tv1-name,
        .tv1-panel--grill .tv1-name { color: #f3edff; }

        .tv1-panel--hotdogs .tv1-name { color: #fff1e5; }

        .tv1-description {
            margin-top: 5px;
            color: #c8e5dc;
            font-size: clamp(10px, .72vw, 14px);
            line-height: 1.22;
            overflow: hidden;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
        }

        .tv1-panel--pasta .tv1-description,
        .tv1-panel--grill .tv1-description { color: #ddd1f2; }

        .tv1-panel--hotdogs .tv1-description { color: #f3d9c5; }

        .tv1-meta {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            margin-top: 5px;
            padding: 5px 7px;
            border: 1px solid rgba(126, 235, 207, .25);
            border-radius: 11px;
            background: linear-gradient(145deg, rgba(18, 113, 96, .42), rgba(22, 65, 60, .58));
        }

        .tv1-panel--pasta .tv1-meta,
        .tv1-panel--grill .tv1-meta {
            border-color: rgba(203, 178, 255, .28);
            background: linear-gradient(145deg, rgba(112, 78, 166, .4), rgba(57, 48, 91, .62));
        }

        .tv1-panel--hotdogs .tv1-meta {
            border-color: rgba(255, 190, 143, .25);
            background: linear-gradient(145deg, rgba(122, 67, 39, .48), rgba(75, 49, 39, .62));
        }

        .tv1-weight {
            min-width: 0;
            color: #d7f6eb;
            font-size: clamp(10px, .75vw, 14px);
            font-weight: 750;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .tv1-panel--pasta .tv1-weight,
        .tv1-panel--grill .tv1-weight { color: #ded0f7; }

        .tv1-panel--hotdogs .tv1-weight { color: #ffe0bd; }

        .tv1-price {
            flex: 0 0 auto;
            color: #b8fff0;
            font-size: clamp(16px, 1.2vw, 24px);
            font-weight: 950;
            line-height: 1;
            white-space: nowrap;
            text-shadow: 0 2px 12px rgba(255, 173, 92, .16);
        }

        .tv1-panel--pasta .tv1-price,
        .tv1-panel--grill .tv1-price { color: #e2d5ff; }

        .tv1-panel--hotdogs .tv1-price { color: #ffd39a; }

        .tv1-empty {
            display: flex;
            flex: 1 1 auto;
            align-items: center;
            justify-content: center;
            min-height: 0;
            padding: 12px;
            color: rgba(238, 255, 249, .8);
            font-size: clamp(13px, 1vw, 18px);
            font-weight: 800;
            text-align: center;
        }

        @media (max-width: 1100px) {
            .tv1-page { padding: 10px; }
            .tv1-columns { gap: 8px; }
            .tv1-card { grid-template-columns: minmax(68px, 28%) minmax(0, 1fr); }
            .tv1-panel { padding: 7px; }
            .tv1-content { padding: 6px; }
            .tv1-name { font-size: clamp(12px, 1.25vw, 17px); }
            .tv1-description { font-size: 10px; }
            .tv1-price { font-size: clamp(14px, 1.3vw, 19px); }
        }

        @media (max-width: 760px) {
            html, body { height: auto; overflow: auto; }
            .tv1-page { height: auto; min-height: 100vh; }
            .tv1-columns { grid-template-columns: 1fr; }
            .tv1-column { min-height: 65vh; }
            .tv1-middle { min-height: 100vh; }
            .tv1-panel { min-height: 280px; }
            .tv1-grid { grid-template-rows: none; grid-auto-rows: minmax(180px, auto); }
            .tv1-middle .tv1-panel { flex: 1 1 auto; }
            .tv1-card { grid-template-columns: minmax(110px, 32%) minmax(0, 1fr); }
            .tv1-name { font-size: clamp(17px, 4vw, 24px); }
            .tv1-description { font-size: clamp(12px, 2.8vw, 16px); }
            .tv1-weight { font-size: 13px; }
            .tv1-price { font-size: 21px; }
        }
    </style>
</head>
<body>
    @php
        $wokSection = $sections->firstWhere('id', 18);
        $pastaSection = $sections->firstWhere('id', 19);
        $grillSection = $sections->firstWhere('id', 35);
        $hotdogsSection = $sections->firstWhere('id', 34);
    @endphp

    <main class="tv1-page">
        <header class="tv1-header">
            <img
                class="tv1-logo"
                src="{{ asset('images/org/2/elk-i-igolki-logo.png') }}"
                alt="{{ $organization->name }}"
            >
        </header>

        <div class="tv1-columns">
            <div class="tv1-column">
                @if ($wokSection)
                    <section class="tv1-panel tv1-panel--wok">
                        <h2 class="tv1-section-title">Лапша WOK</h2>
                        <div class="tv1-grid" style="--item-count: {{ max(1, $wokSection->items->count()) }}">
                            @forelse ($wokSection->items as $item)
                                <article class="tv1-card">
                                    <div class="tv1-photo">
                                        @if ($item->image_url)
                                            <img src="{{ $item->image_url }}" alt="{{ $item->name }}" loading="lazy">
                                        @else
                                            <div class="tv1-photo-placeholder">Фото блюда</div>
                                        @endif
                                    </div>
                                    <div class="tv1-content">
                                        <div>
                                            <h3 class="tv1-name">{{ $item->name }}</h3>
                                            @if ($item->description)
                                                <div class="tv1-description">{{ $item->description }}</div>
                                            @endif
                                        </div>
                                        <div class="tv1-meta">
                                            <span class="tv1-weight">
                                                @if ($item->weight !== null)
                                                    {{ number_format((float) $item->weight, 0, ',', ' ') }}
                                                @endif
                                                {{ $item->unit }}
                                            </span>
                                            <span class="tv1-price">{{ number_format((float) $item->price, 0, ',', ' ') }} ₽</span>
                                        </div>
                                    </div>
                                </article>
                            @empty
                                <div class="tv1-empty">В этом разделе пока нет доступных блюд</div>
                            @endforelse
                        </div>
                    </section>
                @else
                    <div class="tv1-panel"><div class="tv1-empty">Раздел «Лапша WOK» не найден</div></div>
                @endif
            </div>

            <div class="tv1-column tv1-middle">
                @if ($pastaSection)
                    <section class="tv1-panel tv1-panel--pasta" style="--section-weight: {{ max(1, $pastaSection->items->count()) }}">
                        <h2 class="tv1-section-title">Паста</h2>
                        <div class="tv1-grid" style="--item-count: {{ max(1, $pastaSection->items->count()) }}">
                            @forelse ($pastaSection->items as $item)
                                <article class="tv1-card">
                                    <div class="tv1-photo">
                                        @if ($item->image_url)
                                            <img src="{{ $item->image_url }}" alt="{{ $item->name }}" loading="lazy">
                                        @else
                                            <div class="tv1-photo-placeholder">Фото блюда</div>
                                        @endif
                                    </div>
                                    <div class="tv1-content">
                                        <div>
                                            <h3 class="tv1-name">{{ $item->name }}</h3>
                                            @if ($item->description)
                                                <div class="tv1-description">{{ $item->description }}</div>
                                            @endif
                                        </div>
                                        <div class="tv1-meta">
                                            <span class="tv1-weight">
                                                @if ($item->weight !== null)
                                                    {{ number_format((float) $item->weight, 0, ',', ' ') }}
                                                @endif
                                                {{ $item->unit }}
                                            </span>
                                            <span class="tv1-price">{{ number_format((float) $item->price, 0, ',', ' ') }} ₽</span>
                                        </div>
                                    </div>
                                </article>
                            @empty
                                <div class="tv1-empty">В этом разделе пока нет доступных блюд</div>
                            @endforelse
                        </div>
                    </section>
                @else
                    <div class="tv1-panel tv1-panel--pasta"><div class="tv1-empty">Раздел «Паста» не найден</div></div>
                @endif

                @if ($grillSection)
                    <section class="tv1-panel tv1-panel--grill" style="--section-weight: {{ max(1, $grillSection->items->count()) }}">
                        <h2 class="tv1-section-title">Курица на гриле</h2>
                        <div class="tv1-grid" style="--item-count: {{ max(1, $grillSection->items->count()) }}">
                            @forelse ($grillSection->items as $item)
                                <article class="tv1-card">
                                    <div class="tv1-photo">
                                        @if ($item->image_url)
                                            <img src="{{ $item->image_url }}" alt="{{ $item->name }}" loading="lazy">
                                        @else
                                            <div class="tv1-photo-placeholder">Фото блюда</div>
                                        @endif
                                    </div>
                                    <div class="tv1-content">
                                        <div>
                                            <h3 class="tv1-name">{{ $item->name }}</h3>
                                            @if ($item->description)
                                                <div class="tv1-description">{{ $item->description }}</div>
                                            @endif
                                        </div>
                                        <div class="tv1-meta">
                                            <span class="tv1-weight">
                                                @if ($item->weight !== null)
                                                    {{ number_format((float) $item->weight, 0, ',', ' ') }}
                                                @endif
                                                {{ $item->unit }}
                                            </span>
                                            <span class="tv1-price">{{ number_format((float) $item->price, 0, ',', ' ') }} ₽</span>
                                        </div>
                                    </div>
                                </article>
                            @empty
                                <div class="tv1-empty">В этом разделе пока нет доступных блюд</div>
                            @endforelse
                        </div>
                    </section>
                @else
                    <div class="tv1-panel tv1-panel--grill"><div class="tv1-empty">Раздел «Курица на гриле» не найден</div></div>
                @endif
            </div>

            <div class="tv1-column">
                @if ($hotdogsSection)
                    <section class="tv1-panel tv1-panel--hotdogs">
                        <h2 class="tv1-section-title">Хот-доги</h2>
                        <div class="tv1-grid" style="--item-count: {{ max(1, $hotdogsSection->items->count()) }}">
                            @forelse ($hotdogsSection->items as $item)
                                <article class="tv1-card">
                                    <div class="tv1-photo">
                                        @if ($item->image_url)
                                            <img src="{{ $item->image_url }}" alt="{{ $item->name }}" loading="lazy">
                                        @else
                                            <div class="tv1-photo-placeholder">Фото блюда</div>
                                        @endif
                                    </div>
                                    <div class="tv1-content">
                                        <div>
                                            <h3 class="tv1-name">{{ $item->name }}</h3>
                                            @if ($item->description)
                                                <div class="tv1-description">{{ $item->description }}</div>
                                            @endif
                                        </div>
                                        <div class="tv1-meta">
                                            <span class="tv1-weight">
                                                @if ($item->weight !== null)
                                                    {{ number_format((float) $item->weight, 0, ',', ' ') }}
                                                @endif
                                                {{ $item->unit }}
                                            </span>
                                            <span class="tv1-price">{{ number_format((float) $item->price, 0, ',', ' ') }} ₽</span>
                                        </div>
                                    </div>
                                </article>
                            @empty
                                <div class="tv1-empty">В этом разделе пока нет доступных блюд</div>
                            @endforelse
                        </div>
                    </section>
                @else
                    <div class="tv1-panel tv1-panel--hotdogs"><div class="tv1-empty">Раздел «Хот-доги» не найден</div></div>
                @endif
            </div>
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
