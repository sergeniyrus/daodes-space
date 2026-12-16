
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>{{ $organization->name }} — TV3</title>

    <style>
        /* =========================================================
           ЕДИНАЯ СИСТЕМА СТИЛЕЙ И РАЗМЕРОВ
        ========================================================= */

        :root {
            --font-category: clamp(20px, 1.45vw, 28px);
            --font-name: clamp(18px, 1.2vw, 24px);
            --font-description: clamp(15px, 0.95vw, 19px);
            --font-meta: clamp(15px, 0.9vw, 18px);
            --font-price: clamp(18px, 1.15vw, 23px);

            --color-gold: #ffd27a;
            --color-turquoise: #76d8fb;
            --color-text: #b8c9c0;
            --color-muted: #a8cfc2;

            --section-background: rgba(8, 22, 17, 0.72);
            --card-background: rgba(15, 28, 23, 0.92);

            --section-padding: 14px;
            --card-padding: 7px 10px;
            --item-gap: 6px;
            --photo-size: clamp(58px, 5.2vw, 92px);
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            width: 100%;
            height: 100%;
            font-family: Arial, Helvetica, sans-serif;
            color: #fff;
            overflow: hidden;
        }

        body {
            min-height: 100vh;
        }

        /* =========================================================
           SCREEN
        ========================================================= */

        .tv-screen {
            position: relative;
            width: 100%;
            height: 100vh;
            min-height: 600px;
            overflow: hidden;

            background-image: @if($backgroundUrl) url('{{ $backgroundUrl }}') @else url('/images/org/2/tv-backgrounds/2_1.jpeg?v=1') @endif;
            background-size: {{ $backgroundUrl ? ($backgroundFit === 'stretch' ? '100% 100%' : $backgroundFit) : 'cover' }};
            background-position: center;
            background-repeat: no-repeat;
        }

        .tv-content {
            width: 100%;
            height: 100%;
            padding: 35px 50px;

            display: flex;
            flex-direction: column;
        }

        /* =========================================================
           MAIN COLUMNS
        ========================================================= */

        .menu-columns {
            flex: 1;
            min-height: 0;

            display: grid;

            grid-template-columns:
                minmax(0, 1fr)
                minmax(0, 1fr)
                minmax(0, 1fr)
                minmax(0, 1fr);

            gap: 18px;
        }

        /* =========================================================
           COLUMN LAYOUT
        ========================================================= */

        .menu-column {
            min-width: 0;
            min-height: 0;
        }

        /* FIRST COLUMN — ВАРИМ САМИ + БЕЗАЛКОГОЛЬНЫЕ */

        .left-column {
            display: flex;
            flex-direction: column;

            gap: 18px;
            overflow: hidden;
        }

        /* SECOND COLUMN — COCKTAILS */

        .middle-column {
            display: flex;
            flex-direction: column;

            gap: 18px;
            overflow: hidden;
        }

        /* THIRD COLUMN — COFFEE + DESSERTS */

        .coffee-column {
            display: flex;
            flex-direction: column;

            gap: 18px;
            overflow: hidden;
        }

        /* FOURTH COLUMN — BEER */

        .beer-column {
            display: flex;
            flex-direction: column;

            gap: 18px;
            overflow: hidden;
        }

        /* =========================================================
           CATEGORY
        ========================================================= */

        .menu-section {
            min-width: 0;
            min-height: 0;

            display: flex;
            flex-direction: column;

            padding: var(--section-padding);

            border: 1px solid rgba(218, 183, 111, 0.35);
            border-radius: 15px;

            background: var(--section-background);

            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.3);

            overflow: hidden;
        }

        /* CATEGORY HEADER */

        .section-header {
            flex-shrink: 0;

            margin-bottom: 12px;
            padding: 5px 5px 10px;

            border-bottom: 1px solid rgba(218, 183, 111, 0.4);
        }

        .section-title {
            margin: 0;

            font-size: var(--font-category);
            line-height: 1.2;
            font-weight: 900;

            color: var(--color-gold);
            text-transform: uppercase;
        }

        /* =========================================================
           CATEGORY ITEMS
        ========================================================= */

        .section-items {
            flex: 1;
            min-height: 0;

            display: flex;
            flex-direction: column;
            align-items: stretch;

            gap: var(--item-gap);

            overflow: hidden;
        }

        /* =========================================================
           MENU CARD
        ========================================================= */

        .menu-card {
            flex: 0 0 auto;

            min-width: 0;
            min-height: 0;

            display: flex;
            align-items: stretch;

            padding: var(--card-padding);

            border: 1px solid rgba(218, 183, 111, 0.22);
            border-radius: 10px;

            background: var(--card-background);

            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.22);

            overflow: hidden;
        }

        .tv3-item-photo {
            flex: 0 0 var(--photo-size);
            width: var(--photo-size);
            aspect-ratio: 1 / 1;
            align-self: center;
            overflow: hidden;
            border-radius: 8px;
            background: rgba(133,99,63,.12);
        }

        .tv3-item-photo img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .item-info {
            flex: 1 1 auto;
            width: auto;
            min-width: 0;

            display: flex;
            flex-direction: column;
        }

        /* =========================================================
           ЕДИНОЕ НАЗВАНИЕ БЛЮДА
        ========================================================= */

        .item-heading {
            flex-shrink: 0;

            display: flex;
            align-items: center;

            gap: 8px;
            min-width: 0;

            margin-bottom: 5px;
        }

        .item-name {
            min-width: 0;

            font-size: var(--font-name);
            line-height: 1.2;
            font-weight: 900;

            color: var(--color-turquoise);
        }

        .item-heading .item-name {
            flex: 1 1 auto;

            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        /* =========================================================
           VARIANTS
        ========================================================= */

        .item-variants {
            display: flex;
            flex-direction: column;

            gap: 3px;
        }

        .variant-row {
            display: flex;
            align-items: center;
            justify-content: flex-end;

            gap: 8px;
            min-width: 0;
        }

        .variant-row .item-weight {
            margin-left: auto;
        }

        .item-weight {
            min-width: 0;

            font-size: var(--font-meta);
            line-height: 1.2;
            font-weight: 700;

            color: var(--color-muted);

            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .item-price {
            flex-shrink: 0;

            font-size: var(--font-price);
            line-height: 1.2;
            font-weight: 900;

            color: var(--color-gold);

            white-space: nowrap;
        }

        .currency {
            font-size: 0.75em;
        }

        /* =========================================================
           DESCRIPTION
        ========================================================= */

        .item-description {
            margin-bottom: 5px;

            font-size: var(--font-description);
            line-height: 1.35;

            color: var(--color-text);

            overflow: hidden;

            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
        }

        /* =========================================================
           SINGLE PRODUCT WITHOUT DESCRIPTION
        ========================================================= */

        .menu-card.compact-card {
            padding: 7px 12px;
        }

        .compact-card .item-info {
            justify-content: center;
        }

        .compact-row {
            display: flex;
            align-items: center;

            gap: 8px;
            min-width: 0;
            width: 100%;
        }

        .compact-row .item-name {
            flex: 1 1 auto;
            min-width: 0;

            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .compact-row .item-weight {
            flex-shrink: 0;
        }

        .compact-row .item-price {
            flex-shrink: 0;
        }

        /* =========================================================
           BEER
        ========================================================= */

        .beer-card .item-heading {
            margin-bottom: 5px;
        }

        .beer-percent {
            flex-shrink: 0;

            font-size: var(--font-meta);
            line-height: 1.2;
            font-weight: 900;

            color: var(--color-gold);

            white-space: nowrap;
        }

        /* =========================================================
           MILKSHAKE
        ========================================================= */

        .milkshake-card .item-heading {
            margin-bottom: 7px;
        }

        .milkshake-card .item-variants {
            gap: 4px;
        }

        .milkshake-flavors {
            display: flex;
            flex-direction: column;

            gap: 4px;

            margin-top: 10px;
            padding-top: 8px;

            border-top: 1px solid rgba(218, 183, 111, 0.25);
        }

        .milkshake-label {
            margin-bottom: 5px;
            font-size: clamp(19px, 1.05vw, 23px);
            font-weight: 900;
            color: var(--color-gold);
            text-transform: uppercase;
        }

        .milkshake-flavor {
            font-size: clamp(20px, 1.2vw, 26px);
            line-height: 1.35;
            font-weight: 600;
            color: var(--color-text);
        }

        /* =========================================================
           COCKTAILS
        ========================================================= */

        .cocktails-section .section-header {
            margin-bottom: 10px;
            padding-bottom: 9px;
        }

        .cocktails-section .section-items {
            display: grid;

            grid-template-columns: repeat(2, minmax(0, 1fr));

            grid-auto-rows: min-content;
            align-content: start;

            gap: 6px;
        }

        .cocktails-section .menu-card {
            padding: 6px 9px;
        }

        .cocktails-section .milkshake-card {
            grid-column: 1 / -1;
        }

        /* =========================================================
           EMPTY MENU
        ========================================================= */

        .menu-empty {
            width: 100%;
            height: 100%;

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 34px;
            font-weight: 700;

            color: var(--color-gold);
        }

        /* =========================================================
           RESPONSIVE
        ========================================================= */

        @media (max-width: 1200px) {

            .tv-content {
                padding: 25px;
            }

            .menu-columns {
                grid-template-columns:
                    minmax(0, 0.85fr)
                    minmax(0, 1fr)
                    minmax(0, 0.7fr)
                    minmax(0, 0.65fr);

                gap: 10px;
            }

            .left-column,
            .middle-column,
            .coffee-column,
            .beer-column {
                gap: 10px;
            }

            .menu-section {
                padding: 10px;
            }

            .menu-card {
                padding: 6px 8px;
            }

            .cocktails-section .section-items {
                gap: 4px;
            }

            .cocktails-section .menu-card {
                padding: 5px 6px;
            }
        }

        @media (max-width: 800px) {

            html,
            body {
                height: auto;
                overflow: auto;
            }

            .tv-screen {
                height: auto;
                min-height: 100vh;
                overflow: visible;
            }

            .tv-content {
                padding: 15px;
            }

            .menu-columns {
                grid-template-columns: 1fr;
            }

            .menu-section {
                min-height: auto;
            }

            .section-items {
                overflow: visible;
            }

            .left-column,
            .middle-column,
            .coffee-column,
            .beer-column {
                display: flex;
                flex-direction: column;
                overflow: visible;
            }

            .cocktails-section .section-items {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .menu-card {
                min-height: 0;
            }

            .milkshake-card {
                grid-column: 1 / -1;
            }
        }
    
        /* TV3 — светлая ресторанная тема в едином стиле TV5–TV7.
           Сохраняем исходную сетку, категории, карточки и Blade-логику. */
        html, body { color:#39332c !important; background:#e9e3d8 !important; }
        .tv-content { color:#39332c; }
        .menu-section {
            border:1px solid rgba(133,99,63,.20) !important;
            border-radius:18px !important;
            background:rgba(243,237,226,.58) !important;
            box-shadow:0 5px 16px rgba(67,55,39,.09) !important;
        }
        .section-header {
            margin-bottom:8px !important;
            padding:4px 5px 7px !important;
            border-bottom:0 !important;
        }
        .section-title { color:#6f4a2d !important; text-shadow:none !important; }
        .menu-card {
            border:1px solid rgba(133,99,63,.16) !important;
            border-radius:13px !important;
            background:rgba(255,249,239,.76) !important;
            box-shadow:0 3px 10px rgba(74,57,38,.08) !important;
        }
        .item-name { color:#38332d !important; }
        .item-weight { color:#78836b !important; }
        .item-price, .beer-percent { color:#9b5e2e !important; }
        .item-description, .milkshake-flavor {
            color:#655f56 !important;
            text-shadow:none !important;
        }
        .milkshake-flavors { border-top:1px solid rgba(133,99,63,.16) !important; }
        .milkshake-label { color:#697653 !important; }
        .menu-empty { color:#655f56 !important; }
        .homemade-section .section-title,
        .soft-section .section-title,
        .coffee-section .section-title { color:#596548 !important; }
        .cocktails-section .section-title,
        .desserts-section .section-title,
        .beer-section .section-title { color:#765236 !important; }
        .cocktails-section .menu-card { border-color:rgba(154,170,124,.28) !important; }
        .beer-card .beer-percent { color:#8a6a3f !important; }


        /* Верхняя шапка TV3: логотип слева, без текстового заголовка */
        .tv3-header {
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: flex-start;
            min-height: 100px;
            margin-bottom: clamp(14px, 1.5vw, 26px);
            padding: 0 4px 14px;
        }

        .tv3-logo {
            display: block;
            flex: 0 1 auto;
            width: clamp(150px, 17vw, 270px);
            max-height: 100px;
            height: auto;
            object-fit: contain;
            object-position: left center;
            opacity: .97;
            filter: drop-shadow(0 3px 9px rgba(0, 0, 0, .18));
        }

        @media (max-width: 800px) {
            .tv3-header {
                min-height: 76px;
                margin-bottom: 12px;
                padding: 0 4px 10px;
            }

            .tv3-logo {
                width: clamp(105px, 31vw, 170px);
                max-height: 76px;
            }
        }

        @include('tv.partials.constructor-styles')
        @include('tv.partials.header-system-styles', ['tvHeaderScreen' => 3])
    </style>
    @include('tv.partials.dish-grid-styles', ['dishGridScreen' => 3])
</head>

<body>

    @php
        /*
        |--------------------------------------------------------------------------
        | ГРУППИРОВКА ТОВАРОВ ПО РАЗДЕЛУ И НАЗВАНИЮ
        |--------------------------------------------------------------------------
        */
        $groupedItems = $menuItems
            ->groupBy(function ($item) {
                return (int) $item->menu_section_id . '|' . mb_strtolower(preg_replace('/\\s+/u', ' ', trim((string) $item->name)));
            })
            ->map(function ($items) {
                $first = $items->first();

                $descriptionItem = $items->first(function ($item) {
                    return !empty($item->description);
                });

                $imageItem = $items->first(function ($item) {
                    return !empty($item->image_url);
                });

                return (object) [
                    'name' => trim($first->name),
                    'menu_section_id' => (int) $first->menu_section_id,
                    'description' => $descriptionItem ? $descriptionItem->description : null,
                    'image_url' => $imageItem ? $imageItem->image_url : null,
                    'variants' => $items->sortBy(function ($item) {
                        return (float) $item->weight;
                    })->values(),
                ];
            })
            ->values();

        /*
        |--------------------------------------------------------------------------
        | КАТЕГОРИИ TV3
        | НАЗВАНИЯ РАЗДЕЛОВ ПОЛУЧАЕМ ИЗ БАЗЫ ДАННЫХ
        |--------------------------------------------------------------------------
        */
        // В организации собственные ID разделов. Находим их по названиям,
        // а не используем ID старого общего меню TV3.
        $sectionDefinitions = [
            'homemade' => ['match' => '/варим\\s+сами/u'],
            'cocktails' => ['match' => '/коктейл/u'],
            'soft' => ['match' => '/напит/u'],
            'coffee' => ['match' => '/кофе/u'],
            'desserts' => ['match' => '/морожен/u'],
            'beer' => ['match' => '/пиво/u'],
            'confectionery' => ['match' => '/кондитер/u'],
        ];

        $menuSections = [];

        foreach ($sectionDefinitions as $sectionKey => $definition) {
            $organizationSection = $sections->first(function ($section) use ($definition) {
                return preg_match($definition['match'], mb_strtolower(trim($section->name)));
            });

            if (!$organizationSection) {
                continue;
            }

            $sectionItems = $groupedItems
                ->filter(function ($item) use ($organizationSection) {
                    return (int) $item->menu_section_id === (int) $organizationSection->id;
                })
                ->values();

            $menuSection = [
                'id' => (int) $organizationSection->id,
                'items' => $sectionItems,
            ];

            if ($sectionKey === 'cocktails') {
                $menuSection['milkshake_flavors'] = $sectionItems
                    ->filter(function ($item) {
                        $name = mb_strtolower(trim($item->name));
                        return $name !== 'молочный коктейль' && $name !== 'мохито';
                    })
                    ->map(function ($item) {
                        return trim(preg_replace(
                            '/^молочный\\s+коктейль[\\s\\-–—:]*/iu',
                            '',
                            trim($item->name)
                        ));
                    })
                    ->filter(fn ($flavor) => $flavor !== '')
                    ->unique()
                    ->values();

                $menuSection['items'] = $sectionItems
                    ->reject(function ($item) {
                        $name = mb_strtolower(trim($item->name));
                        return $name !== 'молочный коктейль' && $name !== 'мохито';
                    })
                    ->values();
            }

            $menuSections[$sectionKey] = $menuSection;
        }

        // Неизвестные категории TV3 также показываем, а не теряем.
        $knownSectionIds = collect($menuSections)->pluck('id')->all();
        $extraSections = $sections
            ->reject(fn ($section) => in_array((int) $section->id, $knownSectionIds, true))
            ->values();

        foreach ($extraSections as $index => $extraSection) {
            $key = 'extra-' . $index;
            $menuSections[$key] = [
                'id' => (int) $extraSection->id,
                'items' => $groupedItems
                    ->filter(fn ($item) => (int) $item->menu_section_id === (int) $extraSection->id)
                    ->values(),
            ];
        }

        $menuColumns = [
            [
                'class' => 'left-column',
                'sections' => ['cocktails', 'confectionery'],
            ],
            [
                'class' => 'middle-column',
                'sections' => ['soft', 'homemade'],
            ],
            [
                'class' => 'coffee-column',
                'sections' => ['coffee', 'desserts'],
            ],
            [
                'class' => 'beer-column',
                'sections' => ['beer'],
            ],
        ];

        foreach ($menuColumns as &$column) {
            $column['sections'] = array_values(array_filter(
                $column['sections'],
                fn ($key) => isset($menuSections[$key])
            ));
        }
        unset($column);

        if ($extraSections->isNotEmpty()) {
            $menuColumns[0]['sections'] = array_merge(
                $menuColumns[0]['sections'],
                $extraSections->keys()->map(fn ($index) => 'extra-' . $index)->all()
            );
        }
    @endphp

    <div class="tv-screen">
        <div class="tv-content">
            <header class="tv3-header">
                <img
                    class="tv3-logo"
                    src="{{ asset('images/org/2/elk-i-igolki-logo.png') }}"
                    alt="{{ $organization->name }}"
                >
                <div class="tv3-heading">
                    <h1 class="tv3-title">{{ mb_strtoupper($screenName) }}</h1>
                </div>
            </header>

            <main class="menu-columns">

                @foreach ($menuColumns as $column)
                    <div class="menu-column {{ $column['class'] }}">

                        @foreach ($column['sections'] as $sectionKey)
                            @php
                                $section = $menuSections[$sectionKey] ?? null;
                            @endphp

                            @if ($section)
                                <section class="menu-section {{ $sectionKey }}-section {{ $sectionKey === 'cocktails' ? 'cocktails-section' : '' }}">

                                    <header class="section-header">
                                        <h2 class="section-title">
                                            {{ $sectionNames[$section['id']] ?? '' }}
                                        </h2>
                                    </header>

                                    <div class="section-items">

                                        @forelse ($section['items'] as $item)

                                            @php
                                                $hasDescription = !empty($item->description);

                                                $isMilkshake = $sectionKey === 'cocktails'
                                                    && mb_strtolower(trim($item->name)) === 'молочный коктейль';

                                                $isBeer = $sectionKey === 'beer'
                                                    && $hasDescription
                                                    && preg_match('/\d+(?:[,.]\d+)?\s*%/u', $item->description);

                                                $compactCard = !$hasDescription
                                                    && !$isMilkshake
                                                    && $item->variants->count() === 1;
                                            @endphp

                                            @if ($isMilkshake)

                                                <article class="menu-card milkshake-card">
                                                    <div class="tv3-item-photo">
                                                        <img src="{{ $item->image_url ?: asset('images/org/' . $organization->id . '/not-img.jpeg') }}" alt="{{ $item->name }}" loading="lazy" onerror="this.onerror=null;this.src='{{ asset('images/org/' . $organization->id . '/not-img.jpeg') }}';">
                                                    </div>
                                                    <div class="item-info">

                                                        <div class="item-heading">
                                                            <div class="item-name">
                                                                Молочный коктейль 🥤
                                                            </div>
                                                        </div>

                                                        <div class="item-variants">
                                                            @foreach ($item->variants as $variant)
                                                                <div class="variant-row">

                                                                    <span class="item-weight">
                                                                        @if ($variant->weight !== null)
                                                                            {{ number_format((float) $variant->weight, 0, ',', ' ') }}
                                                                        @endif
                                                                        {{ $variant->unit }}
                                                                    </span>

                                                                    <span class="item-price">
                                                                        {{ number_format((float) $variant->price, 0, ',', ' ') }}
                                                                        <span class="currency">₽</span>
                                                                    </span>

                                                                </div>
                                                            @endforeach
                                                        </div>

                                                        @if ($section['milkshake_flavors']->isNotEmpty())
                                                            <div class="milkshake-flavors">

                                                                <div class="milkshake-label">
                                                                    Вкусы:
                                                                </div>

                                                                @foreach ($section['milkshake_flavors'] as $flavor)
                                                                    <div class="milkshake-flavor">
                                                                        {{ $flavor }}
                                                                    </div>
                                                                @endforeach

                                                            </div>
                                                        @endif

                                                    </div>
                                                </article>

                                            @elseif ($compactCard)

                                                <article class="menu-card compact-card">
                                                    <div class="tv3-item-photo">
                                                        <img src="{{ $item->image_url ?: asset('images/org/' . $organization->id . '/not-img.jpeg') }}" alt="{{ $item->name }}" loading="lazy" onerror="this.onerror=null;this.src='{{ asset('images/org/' . $organization->id . '/not-img.jpeg') }}';">
                                                    </div>
                                                    <div class="item-info">

                                                        <div class="compact-row">

                                                            <span class="item-name">
                                                                {{ $item->name }}
                                                            </span>

                                                            <span class="item-weight">
                                                                @if ($item->variants->first()->weight !== null)
                                                                    {{ number_format((float) $item->variants->first()->weight, 0, ',', ' ') }}
                                                                @endif
                                                                {{ $item->variants->first()->unit }}
                                                            </span>

                                                            <span class="item-price">
                                                                {{ number_format((float) $item->variants->first()->price, 0, ',', ' ') }}
                                                                <span class="currency">₽</span>
                                                            </span>

                                                        </div>

                                                    </div>
                                                </article>

                                            @else

                                                <article class="menu-card {{ $isBeer ? 'beer-card' : '' }}">
                                                    <div class="tv3-item-photo">
                                                        <img src="{{ $item->image_url ?: asset('images/org/' . $organization->id . '/not-img.jpeg') }}" alt="{{ $item->name }}" loading="lazy" onerror="this.onerror=null;this.src='{{ asset('images/org/' . $organization->id . '/not-img.jpeg') }}';">
                                                    </div>
                                                    <div class="item-info">

                                                        <div class="item-heading">

                                                            <div class="item-name">
                                                                {{ $item->name }}
                                                            </div>

                                                            @if ($isBeer)
                                                                <span class="beer-percent">
                                                                    {{ $item->description }}
                                                                </span>
                                                            @endif

                                                        </div>

                                                        @if ($hasDescription && !$isBeer)
                                                            <div class="item-description">
                                                                {{ $item->description }}
                                                            </div>
                                                        @endif

                                                        <div class="item-variants">

                                                            @foreach ($item->variants as $variant)
                                                                <div class="variant-row">

                                                                    <span class="item-weight">
                                                                        @if ($variant->weight !== null)
                                                                            {{ number_format((float) $variant->weight, 0, ',', ' ') }}
                                                                        @endif
                                                                        {{ $variant->unit }}
                                                                    </span>

                                                                    <span class="item-price">
                                                                        {{ number_format((float) $variant->price, 0, ',', ' ') }}
                                                                        <span class="currency">₽</span>
                                                                    </span>

                                                                </div>
                                                            @endforeach

                                                        </div>

                                                    </div>
                                                </article>

                                            @endif

                                        @empty

                                            <div class="menu-empty">
                                                Скоро в меню
                                            </div>

                                        @endforelse

                                    </div>
                                </section>
                            @endif

                        @endforeach
                    </div>
                @endforeach

            </main>
        </div>
    </div>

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
