@php
    $design = is_array($screenDesign ?? null) ? $screenDesign : [];
    $fontFamilies = [
        'inter' => 'Inter, Arial, sans-serif',
        'arial' => 'Arial, Helvetica, sans-serif',
        'georgia' => 'Georgia, serif',
        'verdana' => 'Verdana, sans-serif',
    ];
    $fontFamily = $fontFamilies[$design['font_family'] ?? 'inter'] ?? $fontFamilies['inter'];
    $number = static fn ($key, $default, $min, $max) => max($min, min($max, is_numeric($design[$key] ?? null) ? (float) $design[$key] : $default));
    $color = static function ($key, $default) use ($design) {
        $value = (string) ($design[$key] ?? $default);
        return preg_match('/^#[0-9A-Fa-f]{6}$/', $value) ? $value : $default;
    };
    $titleSize = $number('title_size', 52, 20, 120);
    $sectionSize = $number('section_size', 30, 14, 72);
    $itemSize = $number('item_size', 27, 12, 60);
    $descriptionSize = $number('description_size', 18, 10, 36);
    $weightSize = $number('weight_size', 20, 10, 36);
    $priceSize = $number('price_size', 34, 14, 72);
    $fontWeight = $number('font_weight', 800, 400, 900);
    $lineHeight = $number('line_height', 1.2, .9, 1.8);
    $gridColumns = $number('grid_columns', 0, 0, 4);
    $cardGap = $number('card_gap', 12, 0, 40);
    $cardPadding = $number('card_padding', 12, 0, 40);
    $imageSize = $number('image_size', 28, 12, 45);
    $cardRadius = $number('card_radius', 14, 0, 40);
    $cardOpacity = $number('card_opacity', 82, 30, 100);
    $backgroundColor = $color('background_color', '#E9E3D8');
    $titleColor = $color('title_color', '#39332C');
    $sectionColor = $color('section_color', '#6B563E');
    $itemColor = $color('item_color', '#39332C');
    $descriptionColor = $color('description_color', '#655F56');
    $weightColor = $color('weight_color', '#78836B');
    $priceColor = $color('price_color', '#9B5E2E');
    $cardColor = $color('card_color', '#FFF9EF');
@endphp
@if($hasCustomScreenDesign)
:root {
    --tv-design-font-family: {!! $fontFamily !!};
    --tv-design-title-size: {{ $titleSize }}px;
    --tv-design-section-size: {{ $sectionSize }}px;
    --tv-design-item-size: {{ $itemSize }}px;
    --tv-design-description-size: {{ $descriptionSize }}px;
    --tv-design-weight-size: {{ $weightSize }}px;
    --tv-design-price-size: {{ $priceSize }}px;
    --tv-design-font-weight: {{ $fontWeight }};
    --tv-design-line-height: {{ $lineHeight }};
    --tv-design-grid-columns: {{ $gridColumns }};
    --tv-design-card-gap: {{ $cardGap }}px;
    --tv-design-card-padding: {{ $cardPadding }}px;
    --tv-design-image-size: {{ $imageSize }}%;
    --tv-design-card-radius: {{ $cardRadius }}px;
    --tv-design-card-opacity: {{ $cardOpacity }}%;
    --tv-design-background: {{ $backgroundColor }};
    --tv-design-title-color: {{ $titleColor }};
    --tv-design-section-color: {{ $sectionColor }};
    --tv-design-item-color: {{ $itemColor }};
    --tv-design-description-color: {{ $descriptionColor }};
    --tv-design-weight-color: {{ $weightColor }};
    --tv-design-price-color: {{ $priceColor }};
    --tv-design-card-color: {{ $cardColor }};
}
body:has(.tv1-page), body:has(.tv2-header), body:has(.tv3-header),
body:has(.tv5-page), body:has(.tv6-page), body:has(.tv7-page), body:has(.tv8-page),
body.tv-screen--4 {
    font-family: var(--tv-design-font-family) !important;
    background-color: var(--tv-design-background) !important;
}
.tv1-title, .tv2-screen-title, .tv3-header, .tv5-title, .tv6-title, .tv7-title, .tv8-title, .tv-number {
    color: var(--tv-design-title-color) !important;
    font-family: var(--tv-design-font-family) !important;
    font-size: var(--tv-design-title-size) !important;
    font-weight: var(--tv-design-font-weight) !important;
    line-height: var(--tv-design-line-height) !important;
}
.tv1-section-title, .section-title, .tv-section-title, .tv5-section-title, .tv6-section-title, .tv7-section-title, .tv8-section-title {
    color: var(--tv-design-section-color) !important;
    font-size: var(--tv-design-section-size) !important;
    font-family: var(--tv-design-font-family) !important;
    font-weight: var(--tv-design-font-weight) !important;
    line-height: var(--tv-design-line-height) !important;
}
.tv1-name, .item-name, .tv-item-name, .tv5-name, .tv6-name, .tv7-name, .tv8-name, .tv-shawarma-name, .tv5-option-label {
    color: var(--tv-design-item-color) !important;
    font-size: var(--tv-design-item-size) !important;
    font-family: var(--tv-design-font-family) !important;
    font-weight: var(--tv-design-font-weight) !important;
    line-height: var(--tv-design-line-height) !important;
}
.tv1-description, .item-description, .tv-item-description, .tv-shawarma-description,
.tv5-description, .tv6-description, .tv7-description, .tv8-description {
    color: var(--tv-design-description-color) !important;
    font-size: var(--tv-design-description-size) !important;
    line-height: var(--tv-design-line-height) !important;
}
.tv1-weight, .item-weight, .item-inline-weight, .tv-item-weight, .tv-shawarma-weight,
.tv6-weight, .tv7-weight, .tv8-weight, .tv5-option-weight {
    color: var(--tv-design-weight-color) !important;
    font-size: var(--tv-design-weight-size) !important;
}
.tv1-price, .item-price, .item-inline-price, .tv-item-price, .tv-shawarma-price,
.tv5-option-price, .tv6-price, .tv7-price, .tv8-price {
    color: var(--tv-design-price-color) !important;
    font-size: var(--tv-design-price-size) !important;
    font-weight: var(--tv-design-font-weight) !important;
}
.tv1-card, .menu-card, .tv-item, .tv-shawarma-row, .tv5-card, .tv6-card, .tv7-card, .tv8-card {
    border-radius: var(--tv-design-card-radius) !important;
    padding: var(--tv-design-card-padding) !important;
    background: color-mix(in srgb, var(--tv-design-card-color) var(--tv-design-card-opacity), transparent) !important;
}
.tv1-columns, .menu-columns, .tv-sections, .tv5-grid, .tv6-grid, .tv7-grid, .tv8-grid {
    gap: var(--tv-design-card-gap) !important;
}
.tv2-item-photo {
    width: var(--tv-design-image-size) !important;
    max-width: var(--tv-design-image-size) !important;
}
.tv1-card {
    grid-template-columns: minmax(82px, var(--tv-design-image-size)) minmax(0, 1fr) !important;
}
.tv5-card {
    grid-template-columns: minmax(90px, var(--tv-design-image-size)) minmax(0, 1fr) minmax(90px, 20%) !important;
}
.tv6-card, .tv7-card, .tv8-card {
    grid-template-columns: minmax(90px, var(--tv-design-image-size)) minmax(0, 1fr) minmax(90px, 20%) !important;
}
@media (max-width: 620px) {
    .tv5-card, .tv6-card, .tv7-card, .tv8-card {
        grid-template-columns: 1fr !important;
    }
}

@if($gridColumns > 0)
.tv1-columns, .menu-columns, .tv-sections, .tv5-grid, .tv6-grid, .tv7-grid, .tv8-grid {
    grid-template-columns: repeat({{ (int) $gridColumns }}, minmax(0, 1fr)) !important;
}
.section-items.tv-layout-grid {
    grid-template-columns: repeat({{ (int) $gridColumns }}, minmax(0, 1fr)) !important;
}
@endif

@endif
