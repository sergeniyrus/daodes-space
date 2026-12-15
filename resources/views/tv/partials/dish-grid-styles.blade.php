@php
    $design = is_array($screenDesign ?? null) ? $screenDesign : [];
    $dishColumns = max(0, min(3, (int) ($design['dish_columns'] ?? 0)));
    $dishGridScreen = (int) ($dishGridScreen ?? 0);
    if ($dishGridScreen === 4 && (int) ($screenNumber ?? 4) !== 4) {
        $dishGridScreen = 0;
    }
    $sectionCount = isset($sections) && is_countable($sections) ? count($sections) : 0;
@endphp
@if ($dishColumns > 0)
<style id="tv-dish-grid-settings">
    @if ($dishGridScreen === 1)
        .tv1-grid { grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; grid-template-rows: none !important; grid-auto-rows: minmax(0, 1fr) !important; align-content: stretch !important; }
        @if ($sectionCount <= 1)
            .tv1-columns { grid-template-columns: minmax(0, 1fr) !important; }
            .tv1-columns > .tv1-column { display: contents !important; }
        @endif
    @elseif ($dishGridScreen === 2)
        .section-items.tv-layout-grid { grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; grid-template-rows: repeat(var(--tv2-item-rows), minmax(0, 1fr)) !important; align-items: stretch !important; }
    @elseif ($dishGridScreen === 3)
        .section-items { display: grid !important; grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; grid-auto-rows: minmax(0, 1fr) !important; align-content: stretch !important; }
        @if ($sectionCount <= 1)
            .menu-columns { grid-template-columns: minmax(0, 1fr) !important; }
            .menu-columns > .menu-column { display: contents !important; }
        @endif
    @elseif ($dishGridScreen === 4)
        .tv-sections { grid-template-columns: minmax(0, 1fr) !important; }
        .section-items, .tv-layout-grid { display: grid !important; grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; grid-auto-rows: minmax(0, 1fr) !important; }
    @elseif ($dishGridScreen === 5)
        .tv5-page { grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; }
    @elseif ($dishGridScreen === 6)
        .tv6-page { grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; }
    @elseif ($dishGridScreen === 7)
        .tv7-page { grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; }
    @elseif ($dishGridScreen === 8)
        .tv8-page { grid-template-columns: repeat({{ $dishColumns }}, minmax(0, 1fr)) !important; }
    @endif
</style>
@endif

<script>
(() => {
    const columns = {{ $dishColumns }};
    const screen = {{ $dishGridScreen }};
    if (columns < 1) return;
    const pageSize = columns * 3;
    const start = () => {
        let groups = [];
        if (screen >= 1 && screen <= 4) {
            const selectors = {
                1: ['.tv1-grid', '.tv1-card'],
                2: ['.section-items.tv-layout-grid', '.menu-card'],
                3: ['.section-items', '.menu-card'],
                4: ['.section-items, .tv-layout-grid', '.tv-item, .menu-card']
            };
            const pair = selectors[screen];
            document.querySelectorAll(pair[0]).forEach(container => {
                const cards = Array.from(container.children).filter(el => el.matches(pair[1]));
                if (cards.length > pageSize) groups.push(cards);
            });
        } else {
            const pair = {
                5: ['.tv5-page', '.tv5-card'],
                6: ['.tv6-page', '.tv6-card'],
                7: ['.tv7-page', '.tv7-card'],
                8: ['.tv8-page', '.tv8-card']
            }[screen];
            const container = pair ? document.querySelector(pair[0]) : null;
            if (container) {
                const cards = Array.from(container.querySelectorAll(pair[1]));
                if (cards.length > pageSize) groups.push(cards);
            }
        }
        groups.forEach(cards => {
            let page = 0;
            const pages = Math.ceil(cards.length / pageSize);
            const render = () => {
                const first = page * pageSize;
                cards.forEach((card, index) => {
                    card.hidden = index < first || index >= first + pageSize;
                });
            };
            render();
            window.setInterval(() => {
                page = (page + 1) % pages;
                render();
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
