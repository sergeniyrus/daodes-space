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
            background-color: #0a1a1a;
            background-image: @if($backgroundUrl) url('{{ $backgroundUrl }}'), @endif
                linear-gradient(135deg, #0a1a1a, #101a18 55%, #0a1a1a);
            background-size: @if($backgroundUrl) {{ $backgroundFit === 'stretch' ? '100% 100%' : $backgroundFit }}, @endif cover;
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
            grid-template-columns: clamp(42px, 4.2vw, 72px) minmax(0, 1fr) minmax(145px, .42fr) minmax(145px, .42fr);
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
        .tv-screen--4 .tv-shawarma-head span:nth-child(4) { grid-column: 4; }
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
        .tv4-item-photo {
            width: clamp(42px, 4.2vw, 72px);
            aspect-ratio: 1 / 1;
            align-self: center;
            overflow: hidden;
            border-radius: 8px;
            background: rgba(133,99,63,.12);
        }
        .tv4-item-photo img { display:block; width:100%; height:100%; object-fit:cover; }
        .tv-item {
            display: grid; grid-template-columns: clamp(42px, 4.2vw, 72px) minmax(0, 1fr) auto;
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
        /* TV4: современная контрастная тема в атмосфере TV2 */
        .tv-screen--4 {
            color-scheme: dark;
        }
        .tv-screen--4::before {
            content: "";
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            background:
                radial-gradient(ellipse at 12% 8%, rgba(34, 112, 91, .24), transparent 42%),
                linear-gradient(135deg, rgba(3, 12, 10, .82), rgba(5, 19, 16, .66) 52%, rgba(10, 15, 13, .82));
            -webkit-backdrop-filter: saturate(.82);
            backdrop-filter: saturate(.82);
        }
        .tv-screen--4 .tv-page {
            position: relative;
            z-index: 1;
            padding: clamp(16px, 1.65vw, 30px);
        }
        .tv-screen--4 .tv-sections {
            gap: clamp(12px, 1.25vw, 22px);
        }
        .tv-screen--4 .tv-column {
            gap: clamp(10px, .9vw, 16px);
        }
        .tv-screen--4 .tv-section {
            position: relative;
            overflow: hidden;
            padding: clamp(12px, 1.05vw, 19px);
            border: 1px solid rgba(226, 190, 112, .34);
            border-radius: 18px;
            background: linear-gradient(145deg, rgba(18, 38, 31, .91), rgba(8, 24, 20, .88));
            box-shadow: 0 12px 30px rgba(0, 0, 0, .28), inset 0 1px 0 rgba(255, 255, 255, .055);
        }
        .tv-screen--4 .tv-section::before {
            content: "";
            position: absolute;
            top: 0;
            left: 18px;
            right: 18px;
            height: 2px;
            border-radius: 0 0 3px 3px;
            background: linear-gradient(90deg, transparent, rgba(232, 190, 104, .8), rgba(91, 190, 160, .55), transparent);
        }
        .tv-screen--4 .tv-section-title {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 0 0 12px;
            padding: 3px 4px 10px;
            color: #f5d58a;
            border-bottom: 1px solid rgba(226, 190, 112, .2);
            font-size: clamp(21px, 1.7vw, 32px);
            font-weight: 900;
            line-height: 1.12;
            letter-spacing: .035em;
            text-shadow: 0 2px 12px rgba(0, 0, 0, .42);
        }
        .tv-screen--4 .tv-items {
            gap: 8px;
        }
        .tv-screen--4 .tv-item {
            min-width: 0;
            gap: 12px;
            padding: clamp(9px, .72vw, 13px) clamp(11px, .9vw, 16px);
            border: 1px solid rgba(188, 207, 190, .13);
            border-radius: 13px;
            background: linear-gradient(105deg, rgba(29, 51, 42, .88), rgba(19, 38, 32, .82));
            box-shadow: 0 4px 12px rgba(0, 0, 0, .16), inset 0 1px 0 rgba(255, 255, 255, .035);
            transition: border-color .2s ease, background .2s ease;
        }
        .tv-screen--4 .tv-item-name,
        .tv-screen--4 .tv-shawarma-name {
            color: #f5f2e8;
            font-size: clamp(17px, 1.25vw, 25px);
            font-weight: 800;
            line-height: 1.16;
            letter-spacing: .005em;
        }
        .tv-screen--4 .tv-item-description,
        .tv-screen--4 .tv-shawarma-description {
            margin-top: 4px;
            color: #c6d3c9;
            font-size: clamp(12px, .92vw, 17px);
            line-height: 1.28;
        }
        .tv-screen--4 .tv-item-meta {
            gap: 5px;
        }
        .tv-screen--4 .tv-item-weight,
        .tv-screen--4 .tv-shawarma-weight {
            color: #a9c8bb;
            font-size: clamp(12px, .9vw, 16px);
            font-weight: 600;
            letter-spacing: .015em;
        }
        .tv-screen--4 .tv-item-price,
        .tv-screen--4 .tv-shawarma-price {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 82px;
            padding: 5px 10px;
            border: 1px solid rgba(242, 190, 91, .3);
            border-radius: 10px;
            color: #ffd27b;
            background: rgba(130, 82, 24, .2);
            font-size: clamp(18px, 1.4vw, 27px);
            font-weight: 900;
            line-height: 1;
            text-shadow: 0 1px 8px rgba(255, 187, 74, .16);
            white-space: nowrap;
        }
        .tv-screen--4 .tv-shawarma-head {
            padding: 0 12px 7px;
            color: #b7d9ca;
            font-size: clamp(10px, .76vw, 14px);
            font-weight: 800;
            letter-spacing: .09em;
        }
        .tv-screen--4 .tv-shawarma-row {
            min-height: 0;
            padding: 9px 12px;
            border: 1px solid rgba(188, 207, 190, .13);
            border-radius: 13px;
            background: linear-gradient(105deg, rgba(29, 51, 42, .88), rgba(19, 38, 32, .82));
            box-shadow: 0 4px 12px rgba(0, 0, 0, .16);
        }
        .tv-screen--4 .tv-shawarma-option {
            gap: 6px;
        }
        .tv-screen--4 .tv-shawarma-price {
            min-width: 74px;
            padding: 5px 8px;
        }
        .tv-screen--4 .tv-empty {
            color: #f5d58a;
            border-color: rgba(226, 190, 112, .35);
            background: rgba(8, 24, 20, .88);
        }
        /* TV4: отдельная выразительная градиентная палитра для каждого раздела */
        .tv-screen--4 .tv-section::after {
            content: "";
            position: absolute;
            z-index: 0;
            inset: 0;
            pointer-events: none;
            opacity: .72;
            background: radial-gradient(ellipse at 100% 0%, var(--section-glow, rgba(72, 160, 130, .2)), transparent 58%);
        }
        .tv-screen--4 .tv-section-title,
        .tv-screen--4 .tv-items {
            position: relative;
            z-index: 1;
        }
        .tv-screen--4 .tv-section--shawarma {
            --section-glow: rgba(255, 151, 67, .27);
            border-color: rgba(244, 164, 91, .48);
            background: linear-gradient(125deg, rgba(92, 48, 27, .58) 0%, rgba(52, 34, 26, .58) 48%, rgba(23, 29, 23, .58) 100%);
        }
        .tv-screen--4 .tv-section--shawarma::before {
            background: linear-gradient(90deg, #ffbd70, #f07843, #ffe0a3);
        }
        .tv-screen--4 .tv-section--shawarma .tv-shawarma-row {
            border-color: rgba(255, 190, 125, .22);
            background: linear-gradient(105deg, rgba(115, 64, 37, .76), rgba(62, 42, 31, .76));
        }
        .tv-screen--4 .tv-section--hotdogs {
            --section-glow: rgba(255, 92, 112, .25);
            border-color: rgba(255, 133, 133, .45);
            background: linear-gradient(125deg, rgba(91, 35, 48, .58) 0%, rgba(53, 29, 39, .58) 52%, rgba(24, 27, 25, .58) 100%);
        }
        .tv-screen--4 .tv-section--hotdogs::before {
            background: linear-gradient(90deg, #ffbd75, #ff647b, #ffd1a0);
        }
        .tv-screen--4 .tv-section--hotdogs .tv-item {
            border-color: rgba(255, 153, 153, .2);
            background: linear-gradient(105deg, rgba(117, 49, 61, .76), rgba(62, 35, 43, .76));
        }
        .tv-screen--4 .tv-section--pasta {
            --section-glow: rgba(177, 129, 255, .27);
            border-color: rgba(183, 151, 255, .46);
            background: linear-gradient(125deg, rgba(66, 43, 99, .58) 0%, rgba(39, 31, 62, .58) 52%, rgba(21, 26, 26, .58) 100%);
        }
        .tv-screen--4 .tv-section--pasta::before {
            background: linear-gradient(90deg, #e0b7ff, #a58aff, #f4d0ff);
        }
        .tv-screen--4 .tv-section--pasta .tv-item {
            border-color: rgba(194, 169, 255, .22);
            background: linear-gradient(105deg, rgba(83, 58, 119, .76), rgba(48, 39, 69, .76));
        }
        .tv-screen--4 .tv-section--wok {
            --section-glow: rgba(58, 211, 190, .26);
            border-color: rgba(90, 218, 196, .46);
            background: linear-gradient(125deg, rgba(17, 83, 79, .58) 0%, rgba(17, 51, 53, .58) 52%, rgba(18, 28, 27, .58) 100%);
        }
        .tv-screen--4 .tv-section--wok::before {
            background: linear-gradient(90deg, #8ff5d8, #35cdbb, #c0ffe8);
        }
        .tv-screen--4 .tv-section--wok .tv-item {
            border-color: rgba(105, 230, 207, .2);
            background: linear-gradient(105deg, rgba(22, 100, 91, .76), rgba(23, 57, 57, .76));
        }
        .tv-screen--4 .tv-section--shawarma .tv-section-title { color: #ffe0b0; }
        .tv-screen--4 .tv-section--hotdogs .tv-section-title { color: #ffd0cf; }
        .tv-screen--4 .tv-section--pasta .tv-section-title { color: #e5d5ff; }
        .tv-screen--4 .tv-section--wok .tv-section-title { color: #c0fff0; }
        .tv-screen--4 .tv-section--shawarma .tv-item-price,
        .tv-screen--4 .tv-section--shawarma .tv-shawarma-price { color: #ffe0a0; background: rgba(151, 83, 29, .34); border-color: rgba(255, 196, 115, .42); }
        .tv-screen--4 .tv-section--hotdogs .tv-item-price { color: #ffd0a8; background: rgba(151, 53, 65, .34); border-color: rgba(255, 155, 151, .4); }
        .tv-screen--4 .tv-section--pasta .tv-item-price { color: #e5d5ff; background: rgba(103, 70, 155, .36); border-color: rgba(195, 164, 255, .4); }
        .tv-screen--4 .tv-section--wok .tv-item-price { color: #bffff0; background: rgba(23, 125, 111, .34); border-color: rgba(107, 235, 208, .4); }
        @media (max-width: 1100px) {
            .tv-screen--4 .tv-page { padding: 14px; }
            .tv-screen--4 .tv-section { padding: 12px; }
            .tv-screen--4 .tv-shawarma-head,
            .tv-screen--4 .tv-shawarma-row {
                grid-template-columns: clamp(38px, 3.8vw, 60px) minmax(0, 1fr) minmax(112px, .42fr) minmax(112px, .42fr);
                column-gap: 8px;
            }
        }
        @media (max-width: 800px) {
            .tv-screen--4 .tv-sections {
                grid-template-columns: 1fr;
                gap: 12px;
            }
            .tv-screen--4 .tv-column { gap: 12px; }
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
            .tv4-item-photo { width: 54px; }
            .tv-item-name { font-size: 20px; }
            .tv-item-description { font-size: 16px; }
            .tv-item-price { font-size: 21px; }
        }

        /* TV4: компактная раскладка на всю высоту ТВ без прокрутки. */
        @media (min-width: 801px) {
            html {
                height: 100%;
            }
            body.tv-screen--4 {
                height: 100%;
                min-height: 0;
                overflow: hidden;
            }
            .tv-screen--4 .tv-page {
                display: flex;
                flex-direction: column;
                width: 100%;
                height: 100vh;
                height: 100dvh;
                min-height: 0;
                padding: clamp(7px, .65vw, 12px);
                overflow: hidden;
            }
            .tv-screen--4 .tv-sections {
                flex: 1 1 auto;
                height: 100%;
                min-height: 0;
                align-items: stretch;
                gap: clamp(7px, .65vw, 12px);
            }
            .tv-screen--4 .tv-column {
                height: 100%;
                min-height: 0;
                gap: clamp(5px, .55vh, 9px);
            }
            .tv-screen--4 .tv-section {
                display: flex;
                flex: var(--tv4-grow, 1) 1 0;
                flex-direction: column;
                min-height: 0;
                padding: clamp(7px, .65vw, 12px);
                border-radius: 13px;
            }
            .tv-screen--4 .tv-section::before {
                left: 12px;
                right: 12px;
            }
            .tv-screen--4 .tv-section-title {
                flex: 0 0 auto;
                gap: 7px;
                margin: 0 0 clamp(4px, .45vh, 7px);
                padding: 1px 2px 2px;
                border-bottom: 0;
                font-size: clamp(17px, 1.45vw, 25px);
                line-height: 1.05;
            }
            .tv-screen--4 .tv-items,
            .tv-screen--4 .tv-section--shawarma .tv-items {
                display: flex;
                flex: 1 1 auto;
                flex-direction: column;
                min-height: 0;
                gap: clamp(2px, .3vh, 5px);
            }
            .tv-screen--4 .tv-item,
            .tv-screen--4 .tv-shawarma-row {
                flex: 1 1 0;
                min-height: 0;
                gap: 7px;
                padding: clamp(3px, .42vh, 6px) clamp(6px, .55vw, 10px);
                border-radius: 9px;
            }
            .tv-screen--4 .tv-item > div:nth-child(2) {
                min-width: 0;
            }
            .tv-screen--4 .tv4-item-photo {
                width: clamp(30px, 3.1vh, 46px);
                border-radius: 6px;
            }
            .tv-screen--4 .tv-shawarma-row .tv4-item-photo {
                width: clamp(30px, 3.1vh, 46px);
            }
            .tv-screen--4 .tv-item-name,
            .tv-screen--4 .tv-shawarma-name {
                font-size: clamp(12px, 1.28vh, 18px);
                line-height: 1.08;
                overflow-wrap: anywhere;
            }
            .tv-screen--4 .tv-item-description,
            .tv-screen--4 .tv-shawarma-description {
                margin-top: 2px;
                font-size: clamp(10px, .98vh, 13px);
                line-height: 1.12;
                overflow-wrap: anywhere;
            }
            .tv-screen--4 .tv-item-meta {
                flex: 0 0 auto;
                gap: 2px;
            }
            .tv-screen--4 .tv-item-weight,
            .tv-screen--4 .tv-shawarma-weight {
                font-size: clamp(10px, .95vh, 13px);
            }
            .tv-screen--4 .tv-item-price,
            .tv-screen--4 .tv-shawarma-price {
                min-width: 0;
                padding: 3px 6px;
                border-radius: 7px;
                font-size: clamp(13px, 1.42vh, 19px);
            }
            .tv-screen--4 .tv-shawarma-head {
                flex: 0 0 auto;
                grid-template-columns: clamp(30px, 3.1vh, 46px) minmax(0, 1fr) minmax(105px, .42fr) minmax(105px, .42fr);
                padding: 0 7px 3px;
                font-size: clamp(9px, .82vh, 11px);
            }
            .tv-screen--4 .tv-shawarma-row {
                grid-template-columns: clamp(30px, 3.1vh, 46px) minmax(0, 1fr) minmax(105px, .42fr) minmax(105px, .42fr);
                column-gap: clamp(4px, .45vw, 8px);
            }
            .tv-screen--4 .tv-shawarma-option {
                gap: 3px;
            }
        }

        /* TV4: светлые карточки и тёплая палитра в едином стиле с TV5–TV7. */
        .tv-screen--4 .tv-section {
            border: 1px solid rgba(133,99,63,.22);
            background: linear-gradient(145deg, rgba(255,249,239,.58), rgba(247,239,226,.58));
            box-shadow: 0 8px 22px rgba(74,57,38,.13), inset 0 1px 0 rgba(255,255,255,.92);
        }
        .tv-screen--4 .tv-section::before {
            background: linear-gradient(90deg, transparent, #9aaa7c, #c5b88b, transparent) !important;
            opacity: .85;
        }
        .tv-screen--4 .tv-section::after {
            opacity: .08;
        }
        .tv-screen--4 .tv-section-title,
        .tv-screen--4 .tv-section--shawarma .tv-section-title,
        .tv-screen--4 .tv-section--hotdogs .tv-section-title,
        .tv-screen--4 .tv-section--pasta .tv-section-title,
        .tv-screen--4 .tv-section--wok .tv-section-title {
            color: #5f4935;
            text-shadow: 0 1px 2px rgba(255,255,255,.75);
        }
        .tv-screen--4 .tv-item,
        .tv-screen--4 .tv-shawarma-row,
        .tv-screen--4 .tv-section--shawarma .tv-shawarma-row,
        .tv-screen--4 .tv-section--hotdogs .tv-item,
        .tv-screen--4 .tv-section--pasta .tv-item,
        .tv-screen--4 .tv-section--wok .tv-item {
            border: 1px solid rgba(133,99,63,.16);
            background: rgba(255,249,239,.76);
            box-shadow: 0 5px 14px rgba(74,57,38,.10), inset 0 1px 0 rgba(255,255,255,.76);
        }
        .tv-screen--4 .tv-item-name,
        .tv-screen--4 .tv-shawarma-name {
            color: #38332d;
        }
        .tv-screen--4 .tv-item-description,
        .tv-screen--4 .tv-shawarma-description {
            color: #655f56;
        }
        .tv-screen--4 .tv-item-weight,
        .tv-screen--4 .tv-shawarma-weight {
            color: #71695f;
        }
        .tv-screen--4 .tv-item-price,
        .tv-screen--4 .tv-shawarma-price,
        .tv-screen--4 .tv-section--shawarma .tv-item-price,
        .tv-screen--4 .tv-section--hotdogs .tv-item-price,
        .tv-screen--4 .tv-section--pasta .tv-item-price,
        .tv-screen--4 .tv-section--wok .tv-item-price {
            color: #9b5e2e;
            background: #f2e8d9;
            border: 1px solid rgba(155,112,68,.22);
            text-shadow: none;
        }
        .tv-screen--4 .tv-shawarma-head {
            color: #75634d;
        }
        @media (min-width: 801px) {
            .tv-screen--4 .tv-item-name,
            .tv-screen--4 .tv-shawarma-name {
                font-size: clamp(19px, 2.15vh, 30px);
                line-height: 1.12;
            }
            .tv-screen--4 .tv-item-description,
            .tv-screen--4 .tv-shawarma-description {
                font-size: clamp(14px, 1.65vh, 22px);
                line-height: 1.16;
            }
            .tv-screen--4 .tv-item-weight,
            .tv-screen--4 .tv-shawarma-weight {
                font-size: clamp(11px, 1.02vh, 14px);
            }
            .tv-screen--4 .tv-item-price,
            .tv-screen--4 .tv-shawarma-price {
                font-size: clamp(16px, 1.72vh, 23px);
                padding: 4px 7px;
            }
        }


        /* TV4: больше прозрачности, чтобы фон читался сквозь панели и карточки. */
        .tv-screen--4::before {
            background:
                radial-gradient(ellipse at 12% 8%, rgba(34, 112, 91, .08), transparent 42%),
                linear-gradient(135deg, rgba(3, 12, 10, .12), rgba(5, 19, 16, .08) 52%, rgba(10, 15, 13, .12));
            -webkit-backdrop-filter: none;
            backdrop-filter: none;
        }
        .tv-screen--4 .tv-section,
        .tv-screen--4 .tv-section--shawarma,
        .tv-screen--4 .tv-section--hotdogs,
        .tv-screen--4 .tv-section--pasta,
        .tv-screen--4 .tv-section--wok {
            background: linear-gradient(145deg, rgba(255,249,239,.48), rgba(247,239,226,.48));
        }
        .tv-screen--4 .tv-item,
        .tv-screen--4 .tv-shawarma-row,
        .tv-screen--4 .tv-section--shawarma .tv-shawarma-row,
        .tv-screen--4 .tv-section--hotdogs .tv-item,
        .tv-screen--4 .tv-section--pasta .tv-item,
        .tv-screen--4 .tv-section--wok .tv-item {
            background: rgba(255,249,239,.64);
        }

        /* TV4: крупная типографика, верхнее выравнивание карточек и читаемый вес. */
        @media (min-width: 801px) {
            .tv-screen--4 .tv-item,
            .tv-screen--4 .tv-shawarma-row {
                align-items: start;
            }
            .tv-screen--4 .tv-item-name,
            .tv-screen--4 .tv-shawarma-name {
                font-size: clamp(22px, 2.55vh, 36px);
                line-height: 1.08;
            }
            .tv-screen--4 .tv-item-description,
            .tv-screen--4 .tv-shawarma-description {
                font-size: clamp(16px, 1.95vh, 26px);
                line-height: 1.12;
            }
            .tv-screen--4 .tv-item-meta {
                padding-top: 2px;
            }
            .tv-screen--4 .tv-item-weight,
            .tv-screen--4 .tv-shawarma-weight {
                font-size: clamp(15px, 1.55vh, 21px);
                line-height: 1.15;
                font-weight: 700;
            }
            .tv-screen--4 .tv-shawarma-option {
                align-items: flex-start;
                padding-top: 2px;
            }
        }
        @media (max-width: 800px) {
            .tv-screen--4 .tv-item,
            .tv-screen--4 .tv-shawarma-row {
                align-items: start;
            }
            .tv-screen--4 .tv-item-name,
            .tv-screen--4 .tv-shawarma-name {
                font-size: 22px;
                line-height: 1.1;
            }
            .tv-screen--4 .tv-item-description,
            .tv-screen--4 .tv-shawarma-description {
                font-size: 17px;
                line-height: 1.15;
            }
            .tv-screen--4 .tv-item-weight,
            .tv-screen--4 .tv-shawarma-weight {
                font-size: 16px;
                font-weight: 700;
            }
        }
        .tv-item-variants { display:flex; flex-direction:column; justify-content:center; gap:3px; flex:0 0 auto; min-width:0; }
        .tv-item-variants .tv-item-meta { margin:0; }
        .tv-shawarma-variant { display:flex; flex-direction:column; gap:2px; padding:3px 0; }
        @include('tv.partials.constructor-styles')
        @include('tv.partials.header-system-styles', ['tvHeaderScreen' => 4])
    </style>
    @include('tv.partials.dish-grid-styles', ['dishGridScreen' => 4])
</head>
<body class="{{ $screen === 4 ? 'tv-screen--4' : '' }}">
    <main class="tv-page">
        @if ($screen !== 4)
            <header class="tv-heading">
                <div class="tv-brand">{{ $organization->name }}</div>
                <div class="tv-number">МЕНЮ · {{ $screenName }}</div>
            </header>
        @else
            <header class="tv4-header">
                <img
                    class="tv4-logo"
                    src="{{ asset('images/org/2/elk-i-igolki-logo.png') }}"
                    alt="{{ $organization->name }}"
                >
                <div class="tv4-heading">
                    <h1 class="tv4-title">{{ mb_strtoupper($screenName) }}</h1>
                </div>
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
