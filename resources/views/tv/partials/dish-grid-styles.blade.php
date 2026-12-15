@php
    $design = is_array($screenDesign ?? null) ? $screenDesign : [];
    $dishColumns = max(0, min(3, (int) ($design['dish_columns'] ?? 0)));
    $dishGridScreen = (int) ($dishGridScreen ?? 0);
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
