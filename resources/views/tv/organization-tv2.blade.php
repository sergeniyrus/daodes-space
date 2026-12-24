<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>{{ $organization->name }} — TV2</title>

    <style>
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

        /* SCREEN */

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

        /* Шапка TV2 повторяет TV3: только логотип слева, без отдельной строки заголовка. */
        .tv2-header {
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
            min-height: 160px;
            margin-bottom: clamp(14px, 1.5vw, 26px);
            padding: 0 4px 14px;
        }

        .tv2-screen-title {
            min-width: 0;
            margin: 0 0 0 auto;
            color: #38332D;
            font-size: clamp(84px, 7.5vw, 144px);
            line-height: 1.02;
            font-weight: 900;
            text-align: right;
            text-transform: uppercase;
            text-shadow: 0 2px 8px rgba(255, 249, 239, .45);
        }

        .tv2-logo {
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
            .tv2-header {
                min-height: 112px;
                margin-bottom: 12px;
                padding: 0 4px 10px;
                gap: 12px;
            }

            .tv2-logo {
                width: clamp(105px, 31vw, 170px);
                max-height: 76px;
            }

            .tv2-screen-title {
                font-size: clamp(57px, 13.5vw, 84px);
            }

        }

        .tv-content {
            width: 100%;
            height: 100%;
            padding: 30px 30px;

            display: flex;
            flex-direction: column;
        }

        /* MAIN COLUMNS */

        .menu-columns {
            flex: 1;
            min-height: 0;

            display: grid;

            grid-template-columns: minmax(0, 0.93fr) minmax(0, 1.07fr) minmax(0, 1fr);

            gap: 18px;
        }

        /* COLUMN LAYOUT */

        .menu-column {
            min-width: 0;
            min-height: 0;
        }

        /* Один раздел должен занимать всю высоту колонки,
           чтобы выбранная сетка (например, 2×3 для 6 блюд) имела место. */
        .menu-column > .menu-section {
            flex: 1 1 0;
        }

        .left-column {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        /* CENTRAL COLUMN — 70 / 30 */

        .middle-column {
            display: flex;
            flex-direction: column;
            grid-template-rows: 7fr 3fr;
            gap: 10px;
            overflow: hidden;
        }

        /* RIGHT COLUMN — 45 / 55 */

        .right-column {
            display: flex;
            flex-direction: column;
            grid-template-rows: 60fr 40fr;
            gap: 10px;
            overflow: hidden;
        }

        /* CATEGORY */

        .menu-section {
            min-width: 0;
            min-height: 0;

            display: flex;
            flex-direction: column;

            padding: 10px;

            border: 1px solid rgba(218, 183, 111, 0.35);
            border-radius: 15px;

            background: rgba(35, 47, 40, 0.52);

            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.3);

            overflow: hidden;
        }

        /* CATEGORY HEADER */

        .section-header {
            flex-shrink: 0;

            /* margin-bottom: 5px; */
            padding: 3px 5px 5px;

            border-bottom: none;
        }

        .section-title {
            margin: 0;

            font-size: clamp(22px, 1.7vw, 32px);
            line-height: 1.2;

            font-weight: 900;

            color: #ffaa00;
            text-transform: uppercase;
        }

        /* CATEGORY ITEMS */

        .section-items {
            flex: 1;
            min-height: 0;

            display: flex;
            flex-direction: column;
            align-items: stretch;

            gap: 8px;

            overflow: hidden;
        }

        /* Фотография блюда в карточке TV2. Размер адаптируется к выбранной сетке. */
        .tv2-item-photo {
            flex: 0 0 clamp(64px, 7vw, 118px);
            width: clamp(64px, 7vw, 118px);
            aspect-ratio: 1 / 1;
            align-self: center;
            margin: 4px clamp(8px, .8vw, 14px);
            overflow: hidden;
            border-radius: 9px;
            background: rgba(120, 131, 107, .12);
        }

        .tv2-item-photo img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        /* MENU CARD */

        .menu-card {
            flex: 0 0 auto;

            min-width: 0;
            min-height: 0;

            display: flex;
            align-items: stretch;

            padding: 5px 12px;

            border: 1px solid rgba(218, 183, 111, 0.22);
            border-radius: 10px;

            background: rgba(42, 55, 48, 0.62);

            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.22);

            overflow: hidden;
        }

        .item-info {
            width: 100%;
            min-width: 0;

            display: flex;
            flex-direction: column;
        }

        /* DISH HEADING */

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

            font-size: clamp(18px, 1.3vw, 28px);
            line-height: 1.2;
            font-weight: 900;

            color: #76d8fb;
        }

        .item-heading .item-name {
            flex: 1 1 auto;

            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        /* WEIGHT */

        .item-inline-weight {
            flex-shrink: 0;

            font-size: clamp(16px, 1.05vw, 20px);
            font-weight: 700;

            color: #00ff15;
            white-space: nowrap;
        }

        /* PRICE */

        .item-inline-price {
            flex-shrink: 0;

            font-size: clamp(20px, 1.4vw, 29px);
            font-weight: 900;

            color: #ffaa00;
            white-space: nowrap;
        }

        /* DESCRIPTION */

        .item-description {
            margin-bottom: 5px;

            font-size: clamp(12px, 0.8vw, 16px);
            line-height: 1.35;

            /* color: #f1ead8;
            text-shadow: 0 1px 3px rgba(0, 0, 0, 0.75); */

            overflow: hidden;

            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
        }

        /* TV2 — DESCRIPTION IN SETS AND SNACKS */
.left-column .item-description {
    font-size: clamp(14px, 0.95vw, 18px);
    line-height: 1.4;
    -webkit-line-clamp: 3;
}

/* TV2 — SANDWICHES DESCRIPTION */
.right-column .menu-section:last-child .item-description {
    font-size: clamp(14px, 0.95vw, 18px);
    line-height: 1.4;
    -webkit-line-clamp: 3;
}

        /* VARIANTS */

        .item-variants {
            margin-top: auto;

            display: flex;
            flex-direction: column;

            gap: 3px;
        }

        .variant-row {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: clamp(10px, 1vw, 18px);
            min-width: 0;
        }

        /* Вес и цена стоят рядом справа, а не по противоположным краям карточки. */
        .variant-row .item-weight {
            flex: 0 1 auto;
            text-align: right;
        }

        .variant-row .item-price {
            flex: 0 0 auto;
        }

        .item-weight {
            min-width: 0;

            font-size: clamp(16px, 1.05vw, 20px);
            font-weight: 700;

            color: #a8cfc2;

            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .item-price {
            flex-shrink: 0;

            font-size: clamp(20px, 1.4vw, 29px);
            font-weight: 900;

            color: #ffaa00;

            white-space: nowrap;
        }

        .currency {
            font-size: 0.75em;
        }

        /* COMPACT PRODUCTS */

        .menu-card.compact-card {
            padding: 7px 12px;
            min-height: 0;
        }

        .compact-card .item-info {
            justify-content: center;
        }

        .compact-card .item-heading {
            margin-bottom: 0;
        }

        /* SETS */

        .menu-card.set-card {
            padding: 7px 12px;
        }

        .set-card .item-heading {
            margin-bottom: 3px;
        }

        .set-card .item-name {
            flex: 1 1 auto;
        }

        .set-card .item-inline-weight,
        .set-card .item-inline-price {
            flex-shrink: 0;
        }

        /* SAUCES — EXPAND TO FIT THE LONGEST ROW */

        .menu-section[data-section-id="14"] {
            width: max-content;
            min-width: 100%;
            max-width: calc(100% + 220px);
            align-self: flex-start;
        }

        .menu-section[data-section-id="14"] .section-items {
            align-items: flex-start;
        }

        .menu-section[data-section-id="14"] .menu-card {
            width: max-content;
            min-width: 100%;
            max-width: 100%;
        }

        .menu-section[data-section-id="14"] .sauce-combined-card .item-name {
            white-space: nowrap;
        }

        .menu-section[data-section-id="14"] .section-header {
            margin-bottom: 8px;
            padding-bottom: 7px;
        }

        .menu-section[data-section-id="14"] .section-title {
            font-size: clamp(19px, 1.3vw, 26px);
        }

        .menu-section[data-section-id="14"] .section-items {
            gap: 5px;
        }

        .menu-section[data-section-id="14"] .menu-card {
            padding: 5px 9px;
        }

        .menu-section[data-section-id="14"] .item-name {
            font-size: clamp(18px, 1.3vw, 28px);
        }

        .menu-section[data-section-id="14"] .item-inline-price,
        .menu-section[data-section-id="14"] .item-price {
            font-size: clamp(20px, 1.4vw, 29px);
        }

        .menu-section[data-section-id="14"] .variant-row .item-weight {
            margin-left: auto;
        }

        /* COMBINED SAUCES — TWO LINES */

        .menu-section[data-section-id="14"] .sauce-combined-card {
            padding: 5px 9px;
        }

        .menu-section[data-section-id="14"] .sauce-combined-card .item-info {
            justify-content: center;
        }

        .menu-section[data-section-id="14"] .sauce-combined-card .item-heading {
            align-items: center;
            margin-bottom: 0;
        }

        .menu-section[data-section-id="14"] .sauce-combined-card .item-name {
            /* white-space: pre-line; */
            overflow: hidden;
            text-overflow: clip;
            line-height: 1.3;
            font-size: clamp(18px, 1.3vw, 28px);
        }

        /* EMPTY MENU */

        .menu-empty {
            width: 100%;
            height: 100%;

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 30px;
            font-weight: 700;

            color: #ffd27a;
        }

        /* RESPONSIVE */

        @media (max-width: 1200px) {

            .tv-content {
                padding: 25px;
            }

            .menu-columns {
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 10px;
            }

            .middle-column,
            .right-column {
                gap: 10px;
            }

            .menu-section {
                padding: 10px;
            }

            .menu-card {
                padding: 8px 10px;
            }

            .item-name {
                font-size: 18px;
            }

            .item-price,
            .item-inline-price {
                font-size: 19px;
            }

            .item-inline-weight,
            .item-weight {
                font-size: 15px;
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

            .middle-column {
                grid-template-rows: auto auto;
                overflow: visible;
            }

            .menu-section[data-section-id="14"] {
                width: 100%;
                max-width: 100%;
            }

            .menu-section[data-section-id="14"] .menu-card {
                width: 100%;
                max-width: 100%;
            }

            .menu-section[data-section-id="14"] .sauce-combined-card .item-name {
                white-space: normal;
            }

            .right-column {
                grid-template-rows: auto auto;
                overflow: visible;
            }

            .menu-card {
                min-height: 0;
            }
        }


        /* TV2 — светлая тема в едином стиле TV5–TV7.
           Меняются только цвета и визуальное оформление; сетка и контент сохранены. */
        html,
        body {
            color: #38332D;
            background: #E9E3D8;
        }

        .menu-section {
            border: 1px solid #D8CCB9;
            border-radius: 18px;
            background: rgba(243, 237, 226, 0.58);
            box-shadow: 0 5px 16px rgba(67, 55, 39, .09);
        }

        .section-title {
            color: #38332D;
        }

        .menu-card {
            border: 1px solid #E5DCCF;
            border-radius: 13px;
            background: rgba(255, 249, 239, 0.68);
            box-shadow: 0 2px 8px rgba(67, 55, 39, .07);
        }

        .item-name {
            color: #38332D;
        }

        .item-inline-weight,
        .item-weight {
            color: #78836B;
        }

        .item-inline-price,
        .item-price {
            color: #9B5E2E;
        }

        .item-description {
            color: #655F56;
            text-shadow: none;
        }

        .menu-empty {
            color: #655F56;
        }

        /* Небольшие оливковые акценты вместо ярких холодных цветов. */
        .menu-section[data-section-id="14"] .item-name {
            color: #555F49;
        }

        .menu-section[data-section-id="14"] .item-inline-price,
        .menu-section[data-section-id="14"] .item-price {
            color: #8A6A3F;
        }


        /* TV2: adaptive dish-card presets (1, 2, 4, 6, 8, 9 and 12). */
        .menu-columns {
            grid-template-columns: repeat(var(--tv2-column-count, 3), minmax(0, 1fr));
        }

        .section-items.tv-layout-grid {
            display: grid;
            grid-template-columns: repeat(var(--tv2-item-columns), minmax(0, 1fr));
            grid-template-rows: repeat(var(--tv2-item-rows), minmax(0, 1fr));
            align-items: stretch;
            gap: 8px;
            overflow: hidden;
        }

        .tv-layout-grid > .menu-card {
            width: 100%;
            height: 100%;
            min-width: 0;
            min-height: 0;
            flex: initial;
            padding: clamp(6px, .7vw, 12px);
        }

        .tv-layout-grid .item-info {
            min-height: 0;
            justify-content: space-between;
            overflow: hidden;
        }

        .tv-layout-grid .item-heading {
            min-height: 0;
            flex-wrap: wrap;
            align-items: flex-start;
            gap: 4px 8px;
        }

        .tv-layout-grid .item-heading .item-name {
            flex: 1 1 100%;
            white-space: normal;
            overflow: hidden;
            text-overflow: clip;
            display: -webkit-box;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
            line-height: 1.12;
        }

        .tv-layout-grid .item-description {
            margin: 3px 0;
            -webkit-line-clamp: 3;
            font-size: clamp(11px, .8vw, 16px);
            line-height: 1.25;
        }

        .tv-layout-grid .item-variants {
            margin-top: auto;
            gap: 2px;
        }

        .tv-layout-1 .item-name { font-size: clamp(28px, 2.5vw, 48px); }
        .tv-layout-1 .item-inline-price,
        .tv-layout-1 .item-price { font-size: clamp(25px, 2.1vw, 40px); }
        .tv-layout-1 .item-weight,
        .tv-layout-1 .item-inline-weight { font-size: clamp(17px, 1.3vw, 24px); }

        .tv-layout-2 .item-name,
        .tv-layout-4 .item-name { font-size: clamp(22px, 1.8vw, 34px); }
        .tv-layout-2 .item-inline-price,
        .tv-layout-2 .item-price,
        .tv-layout-4 .item-inline-price,
        .tv-layout-4 .item-price { font-size: clamp(20px, 1.55vw, 30px); }

        .tv-layout-6 .item-name,
        .tv-layout-8 .item-name,
        .tv-layout-9 .item-name,
        .tv-layout-12 .item-name { font-size: clamp(17px, 1.25vw, 25px); }
        .tv-layout-6 .item-inline-price,
        .tv-layout-6 .item-price,
        .tv-layout-8 .item-inline-price,
        .tv-layout-8 .item-price,
        .tv-layout-9 .item-inline-price,
        .tv-layout-9 .item-price,
        .tv-layout-12 .item-inline-price,
        .tv-layout-12 .item-price { font-size: clamp(17px, 1.2vw, 24px); }
        .tv-layout-6 .item-weight,
        .tv-layout-6 .item-inline-weight,
        .tv-layout-8 .item-weight,
        .tv-layout-8 .item-inline-weight,
        .tv-layout-9 .item-weight,
        .tv-layout-9 .item-inline-weight,
        .tv-layout-12 .item-weight,
        .tv-layout-12 .item-inline-weight { font-size: clamp(13px, .9vw, 18px); }


        /* Keep the legacy sauce emphasis without overriding its grid geometry. */
        .menu-section[data-section-id="14"] {
            width: 100%;
            min-width: 0;
            max-width: 100%;
            align-self: stretch;
        }
        .menu-section[data-section-id="14"] .section-items.tv-layout-grid {
            align-items: stretch;
        }
        .menu-section[data-section-id="14"] .menu-card {
            width: 100%;
            min-width: 0;
            max-width: 100%;
        }

        @media (max-width: 800px) {
            .menu-columns { grid-template-columns: 1fr; }
            .section-items.tv-layout-grid {
                grid-template-columns: repeat(min(2, var(--tv2-item-columns)), minmax(0, 1fr));
                grid-template-rows: none;
                grid-auto-rows: minmax(110px, auto);
                overflow: visible;
            }
            .tv-layout-grid > .menu-card { height: auto; min-height: 110px; }
        }

        /* TV2: цвета палитры читаются из organizations.tv_screens_config. */
        .tv2-screen-title { color: var(--tv2-screen-title); }
        .menu-section {
            background: var(--tv2-section-bg);
            border-color: var(--tv2-section-border);
            box-shadow: 0 5px 18px rgba(190, 0, 20, .16);
        }
        .section-title { color: var(--tv2-section-title); }
        .menu-card {
            background: var(--tv2-card-bg);
            border-color: var(--tv2-card-border);
            box-shadow: 0 3px 12px rgba(190, 0, 20, .12);
        }
        .item-name,
        .menu-section[data-section-id="14"] .item-name { color: var(--tv2-item-name); }
        .item-description { color: var(--tv2-description); }
        .item-inline-weight,
        .item-weight { color: var(--tv2-weight); }
        .item-inline-price,
        .item-price,
        .menu-section[data-section-id="14"] .item-inline-price,
        .menu-section[data-section-id="14"] .item-price { color: var(--tv2-price); }

        /* TV2: увеличенные фотографии и крупная читаемая типографика для всех сеток. */
        .tv2-item-photo {
            flex: 0 0 clamp(88px, 8vw, 145px);
            width: clamp(88px, 8vw, 145px);
            max-width: 38%;
            aspect-ratio: 1 / 1;
            margin-right: clamp(10px, 1vw, 18px);
            border-radius: 12px;
        }
        .tv-layout-grid > .menu-card {
            padding: clamp(8px, .85vw, 15px);
            gap: 0;
        }
        .tv-layout-grid .item-heading .item-name {
            font-size: clamp(24px, 1.75vw, 36px);
            line-height: 1.18;
        }
        .section-title {
            font-size: clamp(29px, 2.2vw, 42px);
            line-height: 1.16;
        }
        .tv-layout-grid .item-description {
            font-size: clamp(15px, 1.05vw, 20px);
            line-height: 1.3;
            -webkit-line-clamp: 3;
        }
        .tv-layout-grid .item-weight,
        .tv-layout-grid .item-inline-weight {
            font-size: clamp(18px, 1.25vw, 25px);
        }
        .tv-layout-grid .item-price,
        .tv-layout-grid .item-inline-price {
            font-size: clamp(24px, 1.75vw, 35px);
        }
        .tv-layout-1 .item-name { font-size: clamp(38px, 3.1vw, 58px); }
        .tv-layout-2 .item-name,
        .tv-layout-4 .item-name { font-size: clamp(30px, 2.2vw, 43px); }
        .tv-layout-6 .item-name,
        .tv-layout-8 .item-name,
        .tv-layout-9 .item-name,
        .tv-layout-12 .item-name { font-size: clamp(24px, 1.75vw, 36px); }
        .tv-layout-1 .item-description,
        .tv-layout-2 .item-description,
        .tv-layout-4 .item-description { font-size: clamp(17px, 1.25vw, 24px); }
        .tv-layout-1 .item-weight,
        .tv-layout-1 .item-inline-weight,
        .tv-layout-2 .item-weight,
        .tv-layout-2 .item-inline-weight,
        .tv-layout-4 .item-weight,
        .tv-layout-4 .item-inline-weight { font-size: clamp(20px, 1.5vw, 29px); }
        .tv-layout-1 .item-price,
        .tv-layout-1 .item-inline-price,
        .tv-layout-2 .item-price,
        .tv-layout-2 .item-inline-price,
        .tv-layout-4 .item-price,
        .tv-layout-4 .item-inline-price { font-size: clamp(26px, 2vw, 39px); }

        @media (max-width: 1200px) and (min-width: 801px) {
            .tv2-item-photo {
                flex-basis: clamp(82px, 8vw, 118px);
                width: clamp(82px, 8vw, 118px);
            }
            .tv-layout-grid .item-heading .item-name { font-size: clamp(22px, 1.8vw, 30px); }
            .tv-layout-grid .item-description { font-size: clamp(15px, 1.1vw, 17px); }
        }

        @media (max-width: 800px) {
            .tv2-item-photo {
                flex-basis: clamp(96px, 28vw, 150px);
                width: clamp(96px, 28vw, 150px);
                max-width: 40%;
            }
            .tv-layout-grid .item-heading .item-name { font-size: clamp(22px, 5vw, 30px); }
            .tv-layout-grid .item-description { font-size: clamp(15px, 3.4vw, 19px); }
            .tv-layout-grid .item-weight,
            .tv-layout-grid .item-inline-weight { font-size: clamp(17px, 4vw, 22px); }
            .tv-layout-grid .item-price,
            .tv-layout-grid .item-inline-price { font-size: clamp(22px, 5vw, 29px); }
        }


        /* TV2: более крупные фото, прозрачные поверхности и светлые заголовки. */
        .tv2-item-photo {
            flex: 0 0 clamp(112px, 10vw, 188px);
            width: clamp(112px, 10vw, 188px);
            max-width: 44%;
            border-radius: 14px;
            box-shadow: 0 0 0 1px rgba(255, 255, 255, .72),
                        0 4px 16px rgba(255, 255, 255, .28);
        }

        .menu-section {
            background: color-mix(in srgb, var(--tv2-section-bg) 58%, transparent);
            backdrop-filter: blur(2px);
            -webkit-backdrop-filter: blur(2px);
            border-color: color-mix(in srgb, var(--tv2-section-border) 68%, rgba(255, 255, 255, .75));
            box-shadow: 0 0 0 1px rgba(255, 255, 255, .32),
                        0 5px 22px rgba(255, 255, 255, .20),
                        0 5px 18px rgba(67, 55, 39, .08);
        }

        .menu-card {
            background: color-mix(in srgb, var(--tv2-card-bg) 56%, transparent);
            backdrop-filter: blur(2px);
            -webkit-backdrop-filter: blur(2px);
            border-color: color-mix(in srgb, var(--tv2-card-border) 62%, rgba(255, 255, 255, .8));
            box-shadow: 0 0 0 1px rgba(255, 255, 255, .36),
                        0 3px 14px rgba(255, 255, 255, .22),
                        0 3px 10px rgba(67, 55, 39, .07);
        }

        .section-title {
            font-size: clamp(34px, 2.6vw, 50px);
            line-height: 1.12;
            text-shadow: 0 1px 0 rgba(255, 255, 255, .98),
                         0 0 8px rgba(255, 255, 255, .95),
                         0 0 17px rgba(255, 255, 255, .78),
                         0 2px 5px rgba(255, 255, 255, .58);
        }

        .menu-section[data-section-id="14"] .section-title {
            font-size: clamp(30px, 2.2vw, 44px);
        }

        @media (max-width: 1200px) and (min-width: 801px) {
            .tv2-item-photo {
                flex-basis: clamp(104px, 9vw, 150px);
                width: clamp(104px, 9vw, 150px);
            }
            .section-title {
                font-size: clamp(30px, 2.5vw, 40px);
            }
        }

        @media (max-width: 800px) {
            .tv2-item-photo {
                flex-basis: clamp(112px, 32vw, 168px);
                width: clamp(112px, 32vw, 168px);
                max-width: 44%;
            }
            .section-title {
                font-size: clamp(28px, 6vw, 38px);
            }
        }


        /* TV2: ещё крупнее фотографии и шапка с логотипом/названием экрана. */
        .tv2-header {
            min-height: 132px;
            gap: clamp(24px, 3vw, 48px);
            margin-bottom: clamp(16px, 1.8vw, 30px);
            padding-bottom: 16px;
        }

        .tv2-logo {
            width: clamp(190px, 21vw, 340px);
            max-height: 132px;
        }

        .tv2-screen-title {
            font-size: clamp(40px, 3.4vw, 66px);
            line-height: 1.08;
            text-shadow: 0 2px 0 rgba(255, 255, 255, .95),
                         0 0 12px rgba(255, 255, 255, .9),
                         0 3px 10px rgba(67, 55, 39, .16);
        }

        .tv2-item-photo {
            flex: 0 0 clamp(136px, 12vw, 224px);
            width: clamp(136px, 12vw, 224px);
            max-width: 48%;
            border-radius: 16px;
            box-shadow: 0 0 0 2px rgba(255, 255, 255, .82),
                        0 6px 20px rgba(67, 55, 39, .18);
        }

        @media (max-width: 1200px) and (min-width: 801px) {
            .tv2-header {
                min-height: 116px;
            }

            .tv2-logo {
                width: clamp(175px, 23vw, 290px);
                max-height: 116px;
            }

            .tv2-screen-title {
                font-size: clamp(36px, 3.8vw, 54px);
            }

            .tv2-item-photo {
                flex-basis: clamp(124px, 11vw, 176px);
                width: clamp(124px, 11vw, 176px);
            }
        }

        @media (max-width: 800px) {
            .tv2-header {
                min-height: 100px;
                gap: 14px;
                margin-bottom: 14px;
                padding-bottom: 12px;
            }

            .tv2-logo {
                width: clamp(130px, 35vw, 205px);
                max-height: 100px;
            }

            .tv2-screen-title {
                font-size: clamp(25px, 6vw, 38px);
                line-height: 1.08;
            }

            .tv2-item-photo {
                flex-basis: clamp(124px, 34vw, 180px);
                width: clamp(124px, 34vw, 180px);
                max-width: 48%;
            }
        }


        /* Keep dish photos clear of the card edges in normal windowed mode. */
        .tv2-item-photo {
            align-self: center;
            flex-shrink: 0;
            margin-top: 10px;
            margin-bottom: 10px;
            max-height: calc(100% - 20px);
            max-width: calc(100% - 20px);
        }

        @include('tv.partials.constructor-styles')
        @include('tv.partials.header-system-styles', ['tvHeaderScreen' => 2])
    </style>
    @include('tv.partials.dish-grid-styles', ['dishGridScreen' => 2])
</head>

<body>

    @php
        /*
         * Группируем строки menu_items в карточки блюд.
         * Одинаковые названия и варианты с количеством "N шт." попадают
         * в одну карточку, а вес/цена остаются отдельными вариантами.
         */

        $buildSectionItems = function ($sectionId) use ($menuItems) {

            $items = $menuItems
                ->where('menu_section_id', $sectionId)
                ->groupBy(function ($item) use ($sectionId) {

                    $name = preg_replace('/\\s+/u', ' ', trim((string) $item->name));

                    if ($sectionId === 14) {
                        $name = preg_replace('/^Соус\s+/ui', '', $name);
                    }

                    $name = preg_replace('/\s+\d+\s*шт\.?$/ui', '', $name);

                    return mb_strtolower(trim($name));
                })
                ->map(function ($variants) use ($sectionId) {

                    $firstVariant = $variants->first();
                    $name = trim($firstVariant->name);

                    if ($sectionId === 14) {
                        $name = preg_replace('/^Соус\s+/ui', '', $name);
                    }

                    $name = preg_replace('/\s+\d+\s*шт\.?$/ui', '', $name);

                    $description = $variants->first(function ($variant) {
                        return !empty($variant->description);
                    });

                    // Для сгруппированной карточки берём первое доступное фото
                    // из вариантов блюда, чтобы выбор сетки не скрывал изображения.
                    $image = $variants->first(function ($variant) {
                        return !empty($variant->image_url);
                    });

                    return (object) [
                        'name' => trim($name),
                        'description' => $description ? $description->description : null,
                        'image_url' => $image ? $image->image_url : null,
                        'variants' => $variants->values(),
                    ];
                })
                ->values();

            /*
             * ОБЪЕДИНЕНИЕ СОУСОВ
             *
             * Группа 1:
             * Сырный, чесночный
             * Барбекю, кетчуп
             *
             * Группа 2:
             * Сметана, майонез
             * Сгущёнка
             *
             * Масло сливочное остаётся отдельной карточкой.
             */

            if ($sectionId === 14) {

                // Нормализация названий:
                // убираем "Соус", пробелы и приводим ё к е.
                $normalizeSauceName = function ($name) {

                    $name = preg_replace('/^Соус\s+/ui', '', trim($name));

                    $name = mb_strtolower(trim($name));

                    return str_replace('ё', 'е', $name);
                };

                // Названия первой группы
                $firstSauceGroupNames = [
                    'сырный',
                    'чесночный',
                    'барбекю',
                    'кетчуп',
                ];

                // Названия второй группы
                $secondSauceGroupNames = [
                    'сметана',
                    'майонез',
                    'сгущенка',
                ];

                // Создание объединённой карточки
                $makeCombinedSauce = function (
                    $names,
                    $displayName
                ) use ($items, $normalizeSauceName) {

                    $firstVariant = null;

                    /*
                     * Ищем первую существующую позицию
                     * в порядке, заданном массивом названий.
                     */
                    foreach ($names as $name) {

                        $sourceItem = $items->first(function ($item) use (
                            $name,
                            $normalizeSauceName
                        ) {
                            return $normalizeSauceName($item->name) === $name;
                        });

                        if ($sourceItem && $sourceItem->variants->isNotEmpty()) {
                            $firstVariant = $sourceItem->variants->first();
                            break;
                        }
                    }

                    // Если ни одной позиции нет, карточку не создаём
                    if (!$firstVariant) {
                        return null;
                    }

                    return (object) [
                        'name' => $displayName,
                        'description' => null,
                        'image_url' => $firstVariant->image_url ?? null,
                        'variants' => collect([$firstVariant]),
                        'is_combined_sauce' => true,
                    ];
                };

                // Создаём две объединённые карточки
                $sauceGroups = collect([

                    $makeCombinedSauce(
                        $firstSauceGroupNames,
                        "Сырный, Чесночный, Барбекю, Кетчуп"
                    ),

                    $makeCombinedSauce(
                        $secondSauceGroupNames,
                        "Сметана, Майонез, Сгущёнка"
                    ),

                ])->filter()->values();

                // Список названий, которые уже объединены
                $excludedNames = array_merge(
                    $firstSauceGroupNames,
                    $secondSauceGroupNames
                );

                // Удаляем исходные позиции объединённых групп
                $remainingSauces = $items->reject(function ($item) use (
                    $excludedNames,
                    $normalizeSauceName
                ) {

                    return in_array(
                        $normalizeSauceName($item->name),
                        $excludedNames,
                        true
                    );

                });

                /*
                 * Добавляем две объединённые карточки в начало.
                 *
                 * Все остальные соусы, включая масло сливочное,
                 * остаются без изменений.
                 */
                $items = $sauceGroups
                    ->concat($remainingSauces)
                    ->values();
            }

            return $items;
        };

        // Все разделы TV2 формируются из выборки контроллера.
        // Менеджер управляет составом и порядком через поле tv_screen.
        $menuSections = $sections
            ->mapWithKeys(function ($section) use ($sectionNames, $buildSectionItems) {
                return [
                    $section->id => [
                        'id' => $section->id,
                        'title' => $sectionNames[$section->id] ?? $section->name,
                        'items' => $buildSectionItems((int) $section->id),
                    ],
                ];
            })
            ->all();

        // Размещаем разделы по трём колонкам, сохраняя порядок менеджера.
        $sectionIds = array_keys($menuSections);
        $columnCount = min(3, max(1, count($sectionIds)));
        $menuColumns = [];

        for ($columnIndex = 0; $columnIndex < $columnCount; $columnIndex++) {
            $startIndex = (int) ceil(count($sectionIds) * $columnIndex / $columnCount);
            $endIndex = (int) ceil(count($sectionIds) * ($columnIndex + 1) / $columnCount);

            $menuColumns[] = [
                'class' => ['left-column', 'middle-column', 'right-column'][$columnIndex],
                'sections' => array_slice($sectionIds, $startIndex, $endIndex - $startIndex),
            ];
        }
    @endphp

    <div
        class="tv-screen"
        style="
            --tv2-section-bg: {{ $tv2Colors['section_bg'] }};
            --tv2-section-border: {{ $tv2Colors['section_border'] }};
            --tv2-section-title: {{ $tv2Colors['section_title'] }};
            --tv2-card-bg: {{ $tv2Colors['card_bg'] }};
            --tv2-card-border: {{ $tv2Colors['card_border'] }};
            --tv2-item-name: {{ $tv2Colors['item_name'] }};
            --tv2-description: {{ $tv2Colors['description'] }};
            --tv2-weight: {{ $tv2Colors['weight'] }};
            --tv2-price: {{ $tv2Colors['price'] }};
            --tv2-screen-title: {{ $tv2Colors['screen_title'] }};
        "
    >

        <div class="tv-content">

            <header class="tv2-header">
                <img
                    class="tv2-logo"
                    src="{{ asset('images/org/2/elk-i-igolki-logo.png') }}"
                    alt="{{ $organization->name }}"
                >
                <h1 class="tv2-screen-title">{{ $screenName }}</h1>
            </header>

            <main class="menu-columns" style="--tv2-column-count: {{ count($menuColumns) }};">

                @foreach ($menuColumns as $column)

                    <div class="menu-column {{ $column['class'] }}">

                        @foreach ($column['sections'] as $sectionId)

                            @php
                                $section = $menuSections[$sectionId];
                                $itemCount = $section['items']->count();

                                $dishColumns = (int) ($screenDesign['dish_columns'] ?? 0);
                                if (in_array($dishColumns, [1, 2, 3], true)) {
                                    $layoutColumns = $dishColumns;
                                    $layoutRows = min(3, max(1, (int) ceil($itemCount / $layoutColumns)));
                                    $layoutPreset = match (true) {
                                        $layoutColumns === 1 => 1,
                                        $layoutColumns === 2 && $itemCount <= 2 => 2,
                                        $layoutColumns === 2 && $itemCount <= 4 => 4,
                                        $layoutColumns === 2 && $itemCount <= 6 => 6,
                                        $layoutColumns === 2 => 8,
                                        $layoutColumns === 3 && $itemCount <= 9 => 9,
                                        default => 12,
                                    };
                                } else {
                                // Сетка может быть задана менеджером на весь TV2.
                                // Если блюд больше выбранной вместимости, добавляем строки,
                                // чтобы сохранить все позиции без обрезания.
                                if ($screenLayout !== null && in_array($screenLayout, [1, 2, 4, 6, 8, 9, 12], true)) {
                                    $layoutPreset = $screenLayout;
                                    [$layoutColumns, $presetRows] = match ($screenLayout) {
                                        1 => [1, 1],
                                        2 => [2, 1],
                                        4 => [2, 2],
                                        6 => [2, 3],
                                        8 => [2, 4],
                                        9 => [3, 3],
                                        12 => [3, 4],
                                    };
                                    $layoutRows = max($presetRows, (int) ceil($itemCount / $layoutColumns));
                                } elseif ($itemCount <= 1) {
                                    $layoutColumns = 1;
                                    $layoutRows = 1;
                                    $layoutPreset = 1;
                                } elseif ($itemCount === 2) {
                                    $layoutColumns = 2;
                                    $layoutRows = 1;
                                    $layoutPreset = 2;
                                } elseif ($itemCount <= 4) {
                                    $layoutColumns = 2;
                                    $layoutRows = 2;
                                    $layoutPreset = 4;
                                } elseif ($itemCount <= 6) {
                                    $layoutColumns = 2;
                                    $layoutRows = 3;
                                    $layoutPreset = 6;
                                } elseif ($itemCount <= 8) {
                                    $layoutColumns = 2;
                                    $layoutRows = 4;
                                    $layoutPreset = 8;
                                } elseif ($itemCount === 9) {
                                    $layoutColumns = 3;
                                    $layoutRows = 3;
                                    $layoutPreset = 9;
                                } else {
                                    $layoutColumns = 3;
                                    $layoutRows = 4;
                                    $layoutPreset = 12;
                                }
                                }
                            @endphp

                            <section class="menu-section" data-section-id="{{ $sectionId }}">

                                {{-- CATEGORY HEADER --}}

                                <header class="section-header">
                                    @if (count($menuSections) > 0)
                                        <h2 class="section-title">
                                            {{ $section['title'] }}
                                        </h2>
                                    @endif
                                </header>

                                {{-- CATEGORY ITEMS --}}

                                <div
                                    class="section-items tv-layout-grid tv-layout-{{ $layoutPreset }}"
                                    style="--tv2-item-columns: {{ $layoutColumns }}; --tv2-item-rows: {{ $layoutRows }};"
                                    data-layout-count="{{ $itemCount }}"
                                >

                                    @forelse ($section['items'] as $item)

                                        @php
                                            $isSet = preg_match(
                                                '/набор\s*№?\s*[1-5]/ui',
                                                $item->name
                                            );

                                            $isSmallSnack = preg_match(
                                                '/арахис|фисташк|гренк|сухарик/ui',
                                                $item->name
                                            );

                                            $hasDescription = !empty($item->description);

                                            $singleVariant = $item->variants->count() === 1;

                                            $firstVariant = $item->variants->first();

                                            $isCombinedSauce = !empty($item->is_combined_sauce);

                                            $isSandwich = $sectionId === 17;

                                            $compactCard = (!$hasDescription && $singleVariant);
                                        @endphp

                                        <article class="menu-card
                                            {{ $compactCard ? 'compact-card' : '' }}
                                            {{ $isSet ? 'set-card' : '' }}
                                            {{ $isSmallSnack ? 'compact-card' : '' }}
                                            {{ $isCombinedSauce ? 'sauce-combined-card' : '' }}">

                                            <div class="tv2-item-photo">
                                                <img
                                                    src="{{ $item->image_url ?: asset('images/org/' . $organization->id . '/not-img.jpeg') }}"
                                                    alt="{{ $item->name }}"
                                                    loading="lazy"
                                                    onerror="this.onerror=null;this.src='{{ asset('images/org/' . $organization->id . '/not-img.jpeg') }}';"
                                                >
                                            </div>

                                            <div class="item-info">

                                                {{-- NAME + WEIGHT + PRICE --}}

                                                @if ($isSet || ($compactCard && !$hasDescription) || ($isSandwich && $singleVariant))

                                                    <div class="item-heading">

                                                        <div class="item-name">
                                                            {{ $item->name }}
                                                        </div>

                                                        @if ($singleVariant)

                                                            <span class="item-inline-weight">
                                                                {{ $firstVariant->weight !== null ? number_format((float) $firstVariant->weight, 0, ',', ' ') : '' }}
                                                                {{ $firstVariant->unit }}

                                                                @if (preg_match('/\s+(\d+)\s*шт\.?$/ui', $firstVariant->name, $matches))
                                                                    · {{ $matches[1] }} шт.
                                                                @endif
                                                            </span>

                                                            <span class="item-inline-price">
                                                                {{ number_format((float) $firstVariant->price, 0, ',', ' ') }}
                                                                <span class="currency">₽</span>
                                                            </span>

                                                        @endif

                                                    </div>

                                                @else

                                                    <div class="item-heading">
                                                        <div class="item-name">
                                                            {{ $item->name }}
                                                        </div>
                                                    </div>

                                                @endif

                                                {{-- DESCRIPTION --}}

                                                @if ($hasDescription)

                                                    <div class="item-description">
                                                        {{ $item->description }}
                                                    </div>

                                                @endif

                                                {{-- VARIANTS --}}

                                                @if (!$compactCard && (!$isSet || !$singleVariant) && !($isSandwich && $singleVariant))

                                                    <div class="item-variants">

                                                        @foreach ($item->variants as $variant)

                                                            <div class="variant-row">

                                                                <span class="item-weight">
                                                                    {{ $variant->weight !== null ? number_format((float) $variant->weight, 0, ',', ' ') : '' }}
                                                                    {{ $variant->unit }}

                                                                    @if (preg_match('/\s+(\d+)\s*шт\.?$/ui', $variant->name, $matches))
                                                                        · {{ $matches[1] }} шт.
                                                                    @endif
                                                                </span>

                                                                <span class="item-price">
                                                                    {{ number_format((float) $variant->price, 0, ',', ' ') }}
                                                                    <span class="currency">₽</span>
                                                                </span>

                                                            </div>

                                                        @endforeach

                                                    </div>

                                                @endif

                                            </div>

                                        </article>

                                    @empty

                                        <div class="menu-empty">
                                            Раздел пока пуст
                                        </div>

                                    @endforelse

                                </div>

                            </section>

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