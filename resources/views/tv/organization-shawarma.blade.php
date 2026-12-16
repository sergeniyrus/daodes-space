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
            background-color: #59402f;
            background-image:
                @if($backgroundUrl) url('{{ $backgroundUrl }}'), @endif
                radial-gradient(ellipse at 12% 0%, #b97848 0%, transparent 46%),
                linear-gradient(135deg, #503526 0%, #67432e 52%, #31443b 100%);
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
                linear-gradient(120deg, rgba(35, 23, 16, .42), rgba(39, 27, 20, .34) 55%, rgba(17, 34, 28, .42));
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
            color: #fff0d;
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
            background: linear-gradient(125deg, rgba(133, 83, 51, .94), rgba(91, 65, 49, .95) 58%, rgba(55, 75, 63, .95));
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
            gap: 8px;
            margin-top: 10px;
        }
        .tv5-option {
            min-width: 0;
            padding: 8px 10px;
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
            display: inline;
            margin: 0 8px 0 0;
            color: #f5c18d;
            font-size: clamp(10px, .72vw, 13px);
            font-weight: 950;
            letter-spacing: .1em;
            line-height: 1.15;
        }
        .tv5-option--more .tv5-option-label { color: #9ce8ca; }
        .tv5-option-weight { display: inline; margin: 0 8px 0 0; }
        .tv5-option-price { display: inline; font-size: clamp(18px, 1.45vw, 27px); }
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
    
        /* Единая компоновка TV5–TV7: шапка 15%, меню — три равных ряда. */
        html, body { width:100%; height:100%; min-height:100%; overflow:hidden; }
        body {
            height:100vh;
            min-height:100vh;
            background-color:#eaf7ff !important;
            background-image:
                radial-gradient(ellipse at 12% 8%, rgba(255,255,255,.98) 0%, transparent 42%),
                radial-gradient(ellipse at 88% 18%, rgba(255,229,190,.82) 0%, transparent 42%),
                linear-gradient(125deg,#d9f3ff 0%,#f4f8ff 38%,#e7f8ed 72%,#fff0d9 100%) !important;
            background-attachment:fixed;
        }
        body::before { display:none !important; }
        .tv5-page {
            width:min(100%,2200px);
            height:100vh;
            min-height:100vh;
            max-height:100vh;
            padding:clamp(8px,.8vw,16px);
            display:grid;
            grid-template-columns:repeat(2,minmax(0,1fr));
            grid-template-rows:15% repeat(3,minmax(0,1fr));
            column-gap:clamp(8px,.8vw,16px);
            row-gap:clamp(7px,.7vh,12px);
            overflow:hidden;
        }
        .tv5-header {
            grid-column:1 / -1;
            grid-row:1;
            min-height:0;
            height:100%;
            margin:0;
            padding:0 clamp(8px,1vw,18px);
            border-bottom:1px solid rgba(255,255,255,.65);
            gap:clamp(12px,2vw,36px);
        }
        .tv5-logo {
            width:auto;
            max-width:32%;
            max-height:90%;
            height:90%;
            object-fit:contain;
        }
        .tv5-heading { min-width:0; }
        .tv5-title {
            font-size:clamp(28px,3.2vw,60px);
            line-height:1;
            text-shadow:0 2px 10px rgba(30,55,75,.18);
        }
        .tv5-section { display:contents; }
        .tv5-grid { display:contents; }
        .tv5-card {
            height:100%;
            min-height:0;
            min-width:0;
            grid-template-columns:minmax(105px,25%) minmax(0,1fr) minmax(118px,20%);
            border-radius:clamp(12px,1.1vw,20px);
        }
        .tv5-photo {
            height:calc(100% - 14px);
            min-height:0;
            margin:7px;
            align-self:stretch;
        }
        .tv5-photo img,
        .tv5-photo-placeholder {
            width:100%;
            height:100%;
            min-height:0;
        }
        .tv5-content { display:contents; }
        .tv5-content > div:first-child {
            grid-column:2;
            grid-row:1;
            align-self:center;
            min-width:0;
            padding:clamp(8px,.85vw,16px);
        }
        .tv5-name {
            font-size:clamp(19px,1.65vw,31px);
            line-height:1.08;
        }
        .tv5-description {
            margin-top:clamp(7px,.7vw,13px);
            font-size:clamp(14px,1.12vw,21px);
            line-height:1.28;
        }
        .tv5-empty { grid-column:1 / -1; min-height:0; }
        @media (max-width:620px) {
            .tv5-page {
                padding:6px;
                grid-template-columns:repeat(2,minmax(0,1fr));
                grid-template-rows:15% repeat(3,minmax(0,1fr));
                gap:5px;
            }
            .tv5-header { flex-direction:row; padding:0 5px; gap:7px; }
            .tv5-logo { width:auto; max-width:30%; height:85%; max-height:85%; }
            .tv5-title { font-size:clamp(17px,4vw,27px); }
            .tv5-card { grid-template-columns:minmax(60px,24%) minmax(0,1fr) minmax(65px,21%); }
            .tv5-photo { margin:4px; height:calc(100% - 8px); }
            .tv5-content > div:first-child { padding:5px; }
            .tv5-name { font-size:clamp(12px,2vw,17px); }
            .tv5-description { font-size:clamp(10px,1.5vw,13px); margin-top:4px; }
        }

        .tv5-card { grid-template-columns:minmax(105px,25%) minmax(0,1fr) minmax(130px,22%); }
        .tv5-content > div:first-child { grid-column:2; grid-row:1; }
        .tv5-options {
            grid-column:3; grid-row:1;
            display:flex; flex-direction:column; justify-content:flex-start;
            min-width:0; height:100%; gap:clamp(5px,.6vh,10px);
            margin:0; padding:clamp(7px,.65vw,12px) clamp(6px,.55vw,10px) clamp(7px,.65vw,12px) 0;
        }
        .tv5-option {
            display:flex; flex-direction:column; justify-content:flex-start;
            flex:1 1 0; min-height:0; padding:clamp(5px,.55vw,10px);
            border-radius:10px;
        }
        .tv5-option-label { display:block; margin:0 0 3px; font-size:clamp(9px,.68vw,13px); }
        .tv5-option-weight { display:block; order:-1; margin:0 0 5px; font-size:clamp(11px,.82vw,15px); }
        .tv5-option-price { display:block; margin-top:auto; font-size:clamp(18px,1.65vw,31px); }
        @media (max-width:620px) {
            .tv5-card { grid-template-columns:minmax(60px,24%) minmax(0,1fr) minmax(65px,22%); }
            .tv5-options { padding:5px 4px 5px 0; gap:4px; }
            .tv5-option { padding:4px; }
            .tv5-option-price { font-size:clamp(12px,2vw,17px); }
            .tv5-option-weight { font-size:clamp(9px,1.5vw,12px); }
            .tv5-option-label { font-size:8px; }
        }

    
        /* Финальная настройка читаемости и пропорций карточек. */
        body {
            background-color:#c8dce9 !important;
            background-image:
                radial-gradient(ellipse at 12% 8%, rgba(255,255,255,.52) 0%, transparent 42%),
                radial-gradient(ellipse at 88% 18%, rgba(255,220,174,.34) 0%, transparent 42%),
                linear-gradient(125deg,#b9d8e8 0%,#cbd8e7 38%,#c4ddcf 72%,#e6cfb2 100%) !important;
        }
        .tv5-title {
            color:#fffaf0;
            text-shadow:
                0 2px 3px rgba(15,28,43,.9),
                0 5px 12px rgba(15,28,43,.72),
                0 0 22px rgba(15,28,43,.48);
        }
        .tv5-card { grid-template-columns:minmax(105px,25%) minmax(0,1fr) minmax(118px,20%); }
        .tv5-photo {
            width:calc(100% - 14px);
            height:auto;
            max-height:calc(100% - 14px);
            aspect-ratio:1 / 1;
            margin:0;
            justify-self:center;
            align-self:center;
            overflow:hidden;
        }
        .tv5-photo img,
        .tv5-photo-placeholder {
            display:block;
            width:100%;
            height:100%;
            min-height:0;
            object-fit:cover;
        }
        .tv5-content > div:first-child {
            align-self:stretch;
            padding-top:clamp(11px,1vw,19px);
        }
        .tv5-name {
            position:relative;
            margin:0 0 clamp(8px,.7vw,13px);
            padding-bottom:clamp(7px,.55vw,11px);
        }
        .tv5-name::after {
            content:"";
            display:block;
            width:clamp(84px,10vw,172px);
            height:6px;
            margin-top:clamp(6px,.55vw,10px);
            border-radius:3px;
            background:linear-gradient(90deg,#ffe2bd,rgba(255,226,189,.18));
            box-shadow:0 2px 7px rgba(0,0,0,.2);
        }
        .tv5-description {
            font-size:clamp(16px,1.3vw,24px);
            line-height:1.3;
        }
        @media (max-width:620px) {
            .tv5-photo {
                width:calc(100% - 8px);
                max-height:calc(100% - 8px);
                margin:0;
            }
            .tv5-content > div:first-child { padding-top:8px; }
            .tv5-description { font-size:clamp(11px,1.7vw,15px); }
        }

        .tv5-options {
            align-items:stretch;
            justify-content:center;
        }
        .tv5-option {
            align-items:center;
            justify-content:center;
            text-align:center;
        }
        .tv5-option-label { order:0; text-align:center; }
        .tv5-option-price {
            order:1;
            width:100%;
            margin:5px 0 4px;
            text-align:center;
            font-size:clamp(23px,2.15vw,41px);
        }
        .tv5-option-weight {
            order:2;
            width:100%;
            margin:0;
            text-align:center;
            font-size:clamp(14px,1.15vw,22px);
        }
        @media (max-width:620px) {
            .tv5-option-price { font-size:clamp(14px,2.3vw,20px); }
            .tv5-option-weight { font-size:clamp(10px,1.7vw,14px); }
        }

    
        /* Масштабирование фото при изменении размера окна, включая полноэкранный F11. */
        .tv5-content {
            padding-left:8px;
        }

        .tv5-card {
            container-type:size;
            /* Ширина фотоколонки растёт вместе с высотой карточки в fullscreen. */
            grid-template-columns:minmax(105px,min(38cqh,34%)) minmax(0,1fr) minmax(118px,20%);
        }
        .tv5-photo {
            /* Фото прижато к левому краю: небольшой отступ слева, сверху и снизу. */
            width:min(calc(100% - 5px), calc(100cqh - 10px));
            height:auto;
            max-height:none;
            aspect-ratio:1 / 1;
            margin:0 0 0 5px;
            border-radius:20px;
            justify-self:start;
            align-self:center;
        }
        .tv5-photo img,
        .tv5-photo-placeholder {
            width:100%;
            height:100%;
            min-width:0;
            min-height:0;
            object-fit:cover;
        }
            @media (max-width:620px) {
            .tv5-card {
                grid-template-columns:minmax(60px,24%) minmax(0,1fr) minmax(65px,22%);
            }
        }

        /* Финальная корректировка расстояний, акцентов и фотографий. */
        .tv5-card {
            grid-template-columns:minmax(105px,min(38cqh,29%)) minmax(0,1fr) minmax(118px,20%);
        }
        .tv5-content > div:first-child {
            padding-left:4px;
        }
        .tv5-name::after {
            width:clamp(168px,20vw,344px);
            height:6px;
        }
        .tv5-title span {
            color:#ffe2bd !important;
        }
        .tv5-photo {
            background:#dce5eb !important;
        }
        .tv5-photo::after {
            display:none !important;
            content:none !important;
            background:none !important;
        }
        .tv5-photo img {
            filter:none !important;
            opacity:1 !important;
        }
        .tv5-photo-placeholder {
            background:#dce5eb !important;
        }
        @media (max-width:620px) {
            .tv5-card {
                grid-template-columns:minmax(60px,24%) minmax(0,1fr) minmax(65px,22%);
            }
            .tv5-content > div:first-child {
                padding-left:4px;
            }
        }

        /* Единый интервал между фото и текстом при обычном и полноэкранном просмотре. */
        .tv5-card {
            grid-template-columns:minmax(105px,29%) minmax(0,1fr) minmax(118px,20%);
        }
        .tv5-photo {
            width:calc(100% - 10px);
            max-width:100%;
            max-height:calc(100% - 10px);
            height:auto;
            aspect-ratio:1 / 1;
            margin:0 0 0 5px;
        }
        .tv5-content > div:first-child {
            padding-left:4px;
        }
        .tv5-name::after {
            height:3px;
        }
        .tv5-description {
            margin-top:2px;
        }
        @media (max-width:620px) {
            .tv5-card {
                grid-template-columns:minmax(60px,24%) minmax(0,1fr) minmax(65px,22%);
            }
        }

        
        /* Компактнее заголовок: описание начинается выше на всех TV5–TV7. */
        .tv5-name {
            margin-bottom:clamp(2px,.2vw,4px);
            padding-bottom:clamp(2px,.2vw,4px);
        }
        .tv5-name::after {
            margin-top:clamp(2px,.2vw,4px);
        }

        /* Фото сохраняет почти полную высоту карточки при обычном показе и F11. */
        .tv5-card {
            container-type:size;
        }
        .tv5-photo {
            width:auto;
            height:calc(100cqh - 10px);
            max-width:calc(100% - 5px);
            max-height:none;
            aspect-ratio:1 / 1;
            margin:0 0 0 5px;
            justify-self:start;
            align-self:center;
        }
        .tv5-photo img,
        .tv5-photo-placeholder {
            width:100%;
            height:100%;
            min-width:0;
            min-height:0;
            object-fit:cover;
        }


        /* Не даём текстовой колонке прилипать к увеличенному фото в F11. */
        .tv5-content > div:first-child {
            padding-left:clamp(10px,1vw,18px);
        }

        /* Амперсанд в заголовке не выделяется отдельным цветом. */
        .tv5-title span {
            color:inherit !important;
        }
    
        /* Убираем линию-разделитель между шапкой и карточками блюд. */
        .tv5-header {
            border-bottom:0 !important;
        }


        /* Единая светлая ресторанная тема: TV5 — тёплый песочный акцент. */
        body {
            color:#39332c !important;
            background-color:#e9e3d8 !important;
            @if($backgroundUrl)
                background-image:url('{{ $backgroundUrl }}') !important;
                background-size:{{ $backgroundFit === 'stretch' ? '100% 100%' : $backgroundFit }} !important;
            @else
            background-image:
                radial-gradient(ellipse at 12% 8%, rgba(255,255,255,.72) 0%, transparent 42%),
                radial-gradient(ellipse at 88% 18%, rgba(214,184,145,.22) 0%, transparent 42%),
                linear-gradient(125deg,#e9e3d8 0%,#eee8df 52%,#e4ddd1 100%) !important;
            @endif
            background-position:center center !important;
            background-repeat:no-repeat !important;
            background-attachment:fixed;
        }
        body::before { display:none !important; }
        .tv5-header { border-bottom:0 !important; }
        .tv5-title {
            color:goldenrod !important;
            text-shadow:
                0 1px 2px rgba(42,27,9,.98),
                0 3px 5px rgba(42,27,9,.92),
                0 6px 12px rgba(42,27,9,.82),
                0 10px 22px rgba(42,27,9,.68),
                0 0 18px rgba(126,82,18,.42) !important;
        }
        .tv5-title span { color:inherit !important; }
        .tv5-card {
            background:#fff9ef !important;
            border:1px solid rgba(133,99,63,.18) !important;
            box-shadow:0 7px 20px rgba(74,57,38,.13), inset 0 1px 0 rgba(255,255,255,.9) !important;
        }
        .tv5-card::before {
            background:linear-gradient(90deg,transparent,#c49a6c,#d8b58c,transparent) !important;
            opacity:.8 !important;
        }
        .tv5-name { color:#38332d !important; }
        .tv5-name::after {
            background:linear-gradient(90deg,#c49a6c,rgba(196,154,108,.12)) !important;
            box-shadow:none !important;
        }
        .tv5-description { color:#655f56 !important; }
        .tv5-option {
            background:#f2e8d9 !important;
            border:1px solid rgba(155,112,68,.2) !important;
        }
        .tv5-option--more {
            background:#e9eee4 !important;
            border-color:rgba(105,135,94,.25) !important;
        }
        .tv5-option-label { color:#8d6038 !important; }
        .tv5-option--more .tv5-option-label { color:#59734f !important; }
        .tv5-option-weight { color:#71695f !important; }
        .tv5-option-price { color:#9b5e2e !important; }
        .tv5-option--more .tv5-option-price { color:#627b50 !important; }
        .tv5-option-variant { display:flex; align-items:baseline; justify-content:space-between; gap:8px; padding-top:5px; margin-top:5px; border-top:1px solid rgba(133,99,63,.14); }
        .tv5-option-variant .tv5-option-weight { display:inline; margin:0; }
        .tv5-option-variant .tv5-option-price { display:inline; font-size:clamp(15px,1.3vw,24px); }

        .tv5-photo, .tv5-photo-placeholder { background:#e8dfd2 !important; }
        .tv5-photo-placeholder { color:#786b5d !important; }
        .tv5-empty {
            color:#5f554a !important;
            background:#fff9ef !important;
            border-color:rgba(155,112,68,.3) !important;
        }

        /* Общие пропорции шапки TV5–TV8; цветовые темы экранов остаются индивидуальными. */
        .tv5-header {
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:clamp(12px,2vw,32px);
            width:100%;
            height:100%;
            min-width:0;
            min-height:0;
            margin:0;
            padding:0 clamp(8px,1vw,18px);
            border:0 !important;
        }
        .tv5-logo {
            flex:0 1 auto;
            width:auto;
            height:90%;
            max-width:32%;
            max-height:90%;
            object-fit:contain;
            object-position:left center;
        }
        .tv5-heading {
            flex:1 1 0;
            min-width:0;
            margin-left:auto;
            text-align:right;
        }
        .tv5-title {
            max-width:100%;
            margin:0;
            font-size:clamp(26px,3.2vw,58px);
            line-height:1.02;
            overflow-wrap:anywhere;
        }

        @include('tv.partials.constructor-styles')
        @include('tv.partials.header-system-styles', ['tvHeaderScreen' => 5])
    </style>
    @include('tv.partials.dish-grid-styles', ['dishGridScreen' => 5])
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
                <h1 class="tv5-title">{{ mb_strtoupper($screenName) }}</h1>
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

                    $baseName = preg_replace('/\s+/u', ' ', trim(preg_replace(
                        '/\s*\(больше мяса\)\s*$/iu',
                        '',
                        $shawarmaItem->name
                    )));

                    if (!$shawarmaRows->has($baseName)) {
                        $shawarmaRows->put($baseName, [
                            'standard' => collect(),
                            'more' => collect(),
                        ]);
                    }

                    $row = $shawarmaRows->get($baseName);
                    $row[$isMoreMeat ? 'more' : 'standard']->push($shawarmaItem);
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
                            $sourceItem = $standardItem->first() ?? $moreMeatItem->first();
                        @endphp

                        <article class="tv5-card">
                            <div class="tv5-photo">
                                <img
                                    src="{{ ($sourceItem?->image_url) ?: asset('images/org/' . $organization->id . '/not-img.jpeg') }}"
                                    alt="{{ $baseName }}"
                                    loading="lazy"
                                    onerror="this.onerror=null;this.src='{{ asset('images/org/' . $organization->id . '/not-img.jpeg') }}';"
                                >
                            </div>

                            <div class="tv5-content">
                                <div>
                                    <h2 class="tv5-name">{{ $baseName }}</h2>
                                    @if ($sourceItem && $sourceItem->description)
                                        <div class="tv5-description">{{ $sourceItem->description }}</div>
                                    @endif
                                </div>

                                <div class="tv5-options">
                                    @if ($standardItem->isNotEmpty())
                                        <div class="tv5-option">
                                            <span class="tv5-option-label">СТАНДАРТ</span>
                                            @foreach ($standardItem->sortBy(fn ($variant) => $variant->weight === null ? PHP_FLOAT_MAX : (float) $variant->weight) as $variant)
                                                <div class="tv5-option-variant">
                                                    <span class="tv5-option-weight">{{ $variant->weight !== null ? number_format((float) $variant->weight, 0, ',', ' ') : '—' }} {{ $variant->unit }}</span>
                                                    <span class="tv5-option-price">{{ number_format((float) $variant->price, 0, ',', ' ') }} ₽</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif

                                    @if ($moreMeatItem->isNotEmpty())
                                        <div class="tv5-option tv5-option--more">
                                            <span class="tv5-option-label">БОЛЬШЕ МЯСА</span>
                                            @foreach ($moreMeatItem->sortBy(fn ($variant) => $variant->weight === null ? PHP_FLOAT_MAX : (float) $variant->weight) as $variant)
                                                <div class="tv5-option-variant">
                                                    <span class="tv5-option-weight">{{ $variant->weight !== null ? number_format((float) $variant->weight, 0, ',', ' ') : '—' }} {{ $variant->unit }}</span>
                                                    <span class="tv5-option-price">{{ number_format((float) $variant->price, 0, ',', ' ') }} ₽</span>
                                                </div>
                                            @endforeach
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
