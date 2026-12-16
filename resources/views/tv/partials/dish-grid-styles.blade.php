@php
    $design = is_array($screenDesign ?? null) ? $screenDesign : [];
    $dishColumns = max(0, min(12, (int) ($design['dish_columns'] ?? 0)));
    $dishRows = max(0, min(6, (int) ($design['dish_rows'] ?? 0)));
    $dishGridEnabled = $dishColumns > 0 || $dishRows > 0;
    $dishGridScreen = (int) ($dishGridScreen ?? 0);
    if ($dishGridScreen === 4 && (int) ($screenNumber ?? 4) !== 4) {
        $dishGridScreen = 0;
    }
    $sectionCount = isset($sections) && is_countable($sections) ? count($sections) : 0;
    $gridRows = $dishRows > 0 ? $dishRows : 3;
@endphp
@if ($dishGridEnabled)
<style id="tv-dish-grid-settings">
    @if ($dishGridScreen === 1)
        .tv1-grid {
            @if ($dishColumns > 0) grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; @endif
            grid-template-rows: repeat({{ $gridRows }}, minmax(0, 1fr)) !important;
            grid-auto-rows: minmax(0, 1fr) !important;
            align-content: stretch !important;
        }
        @if ($sectionCount <= 1)
            .tv1-columns { grid-template-columns: minmax(0, 1fr) !important; }
            .tv1-columns > .tv1-column { display: contents !important; }
        @endif
    @elseif ($dishGridScreen === 2)
        .section-items.tv-layout-grid {
            @if ($dishColumns > 0) grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; @endif
            grid-template-rows: repeat({{ $gridRows }}, minmax(0, 1fr)) !important;
            align-items: stretch !important;
            align-content: stretch !important;
        }
    @elseif ($dishGridScreen === 3)
        .section-items {
            display: grid !important;
            @if ($dishColumns > 0) grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; @endif
            grid-template-rows: repeat({{ $gridRows }}, minmax(0, 1fr)) !important;
            grid-auto-rows: minmax(0, 1fr) !important;
            align-content: stretch !important;
        }
        @if ($sectionCount <= 1)
            .menu-columns { grid-template-columns: minmax(0, 1fr) !important; }
            .menu-columns > .menu-column { display: contents !important; }
        @endif
    @elseif ($dishGridScreen === 4)
        .tv-sections { grid-template-columns: minmax(0, 1fr) !important; }
        .tv-items {
            display: grid !important;
            @if ($dishColumns > 0) grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; @endif
            grid-template-rows: repeat({{ $gridRows }}, minmax(0, 1fr)) !important;
            grid-auto-rows: minmax(0, 1fr) !important;
        }
    @elseif ($dishGridScreen === 5)
        .tv5-page {
            @if ($dishColumns > 0) grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; @endif
            grid-template-rows: 15% repeat({{ $gridRows }}, minmax(0, 1fr)) !important;
            grid-auto-rows: minmax(0, 1fr) !important;
            align-content: stretch !important;
        }
    @elseif ($dishGridScreen === 6)
        .tv6-page {
            @if ($dishColumns > 0) grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; @endif
            grid-template-rows: 15% repeat({{ $gridRows }}, minmax(0, 1fr)) !important;
            grid-auto-rows: minmax(0, 1fr) !important;
            align-content: stretch !important;
        }
    @elseif ($dishGridScreen === 7)
        .tv7-page {
            @if ($dishColumns > 0) grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; @endif
            grid-template-rows: 15% repeat({{ $gridRows }}, minmax(0, 1fr)) !important;
            grid-auto-rows: minmax(0, 1fr) !important;
            align-content: stretch !important;
        }
    @elseif ($dishGridScreen === 8)
        .tv8-page {
            @if ($dishColumns > 0) grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; @endif
            grid-template-rows: 15% repeat({{ $gridRows }}, minmax(0, 1fr)) !important;
            grid-auto-rows: minmax(0, 1fr) !important;
            align-content: stretch !important;
        }
    @endif
    /* Авторские display-правила карточек перекрывают стандартный [hidden] браузера. */
    .tv1-card[hidden], .menu-card[hidden], .tv-item[hidden],
    .tv5-card[hidden], .tv6-card[hidden], .tv7-card[hidden], .tv8-card[hidden] {
        display: none !important;
    }
</style>
<script>
(() => {
    const configuredColumns = {{ $dishColumns }};
    const configuredRows = {{ $dishRows }};
    const screen = {{ $dishGridScreen }};
    if (configuredColumns < 1 && configuredRows < 1) return;

    const selectors = {
        1: ['.tv1-grid', '.tv1-card'],
        2: ['.section-items.tv-layout-grid', '.menu-card'],
        3: ['.section-items', '.menu-card'],
        4: ['.tv-items', '.tv-item'],
        5: ['.tv5-page', '.tv5-card'],
        6: ['.tv6-page', '.tv6-card'],
        7: ['.tv7-page', '.tv7-card'],
        8: ['.tv8-page', '.tv8-card']
    };
    const pair = selectors[screen];
    if (!pair) return;

    const start = () => {
        document.querySelectorAll(pair[0]).forEach(container => {
            const cards = Array.from(container.querySelectorAll(pair[1]));
            if (cards.length < 1) return;

            const computed = window.getComputedStyle(container);
            const renderedColumns = Math.max(1, computed.gridTemplateColumns.trim().split(/\s+/).length);
            const columns = configuredColumns > 0 ? configuredColumns : renderedColumns;
            const rows = configuredRows > 0 ? configuredRows : 3;
            const pageSize = Math.max(1, columns * rows);

            const render = page => {
                const first = page * pageSize;
                cards.forEach((card, index) => {
                    card.hidden = index < first || index >= first + pageSize;
                });
            };

            if (cards.length <= pageSize) {
                cards.forEach(card => { card.hidden = false; });
                return;
            }

            const pages = Math.ceil(cards.length / pageSize);
            let page = 0;
            render(page);
            window.setInterval(() => {
                page = (page + 1) % pages;
                render(page);
            }, 12000);
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
})();
</script>
@endif
