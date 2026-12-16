<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#101b19">
    <title>{{ $organization->name }} — {{ $screenName }}</title>
    <style>
        * { box-sizing: border-box; }
        html, body { width: 100%; min-height: 100%; margin: 0; }
        body {
            min-height: 100vh;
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
        .tv6-page {
            position: relative;
            z-index: 1;
            width: min(100%, 2200px);
            min-height: 100vh;
            margin: 0 auto;
            padding: clamp(10px, 1.1vw, 22px);
        }
        .tv6-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: clamp(18px, 3vw, 54px);
            margin-bottom: clamp(10px, 1.2vh, 18px);
            padding: 0 4px 10px;
            border-bottom: 1px solid rgba(126, 225, 203, .24);
        }
        .tv6-logo {
            display: block;
            flex: 0 1 auto;
            width: clamp(135px, 16vw, 235px);
            max-height: 76px;
            height: auto;
            object-fit: contain;
            object-position: left center;
            opacity: .97;
            filter: drop-shadow(0 3px 9px rgba(0, 0, 0, .48));
        }
        .tv6-heading { flex: 0 1 auto; margin-left: auto; text-align: right; }
        .tv6-title {
            margin: 0;
            color: #e8fff8;
            font-size: clamp(32px, 3.8vw, 68px);
            font-weight: 950;
            line-height: .98;
            letter-spacing: -.045em;
            text-shadow: 0 5px 24px rgba(0,0,0,.4);
        }
        .tv6-title span { color: #76e3c4; }
        .tv6-section { margin: 0 0 14px; }
         .tv6-section-title {
            display: none;
            align-items: center;
            gap: 14px;
            margin: 0 0 16px;
            color: #caffee;
            font-size: clamp(21px, 1.7vw, 31px);
            font-weight: 950;
            letter-spacing: .055em;
            text-transform: uppercase;
            text-shadow: 0 3px 15px rgba(0,0,0,.38);
        }
        .tv6-section-title::after {
            content: "";
            height: 2px;
            flex: 1;
            border-radius: 2px;
            background: linear-gradient(90deg, rgba(111, 230, 199, .62), transparent);
        }
        .tv6-section--pasta .tv6-section-title { color: #e2d5ff; }
        .tv6-section--pasta .tv6-section-title::after {
            background: linear-gradient(90deg, rgba(184, 145, 255, .7), transparent);
        }
        .tv6-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: clamp(12px, 1.15vw, 22px);
        }
        .tv6-card {
            position: relative;
            display: grid;
            grid-template-columns: minmax(105px, 25%) minmax(0, 1fr);
            height: clamp(145px, 16.5vh, 190px);
            min-height: 145px;
            min-width: 0;
            overflow: hidden;
            border: 1px solid rgba(111, 225, 199, .25);
            border-radius: 20px;
            background: linear-gradient(125deg, rgba(73, 139, 119, .94), rgba(65, 111, 102, .95) 58%, rgba(92, 82, 130, .95));
            box-shadow: 0 14px 34px rgba(0,0,0,.28), inset 0 1px 0 rgba(255,255,255,.07);
        }
        .tv6-card::before {
            content: "";
            position: absolute;
            z-index: 3;
            top: 0;
            left: 18px;
            right: 18px;
            height: 2px;
            pointer-events: none;
            background: linear-gradient(90deg, transparent, #8ff5d8, #35cdbb, #b8fff0, transparent);
            opacity: .95;
        }
        .tv6-section--pasta .tv6-card {
            border-color: rgba(192, 166, 255, .3);
            background: linear-gradient(125deg, rgba(73, 48, 112, .96), rgba(43, 37, 72, .96) 58%, rgba(28, 31, 48, .97));
        }
        .tv6-section--pasta .tv6-card::before {
            background: linear-gradient(90deg, transparent, #e0c2ff, #a58aff, #f1d7ff, transparent);
        }
        .tv6-photo {
            position: relative;
            z-index: 1;
            align-self: stretch;
            height: calc(100% - 12px);
            min-height: 0;
            margin: 6px;
            overflow: hidden;
            border-radius: 14px;
            background: linear-gradient(145deg, #237d70, #244c4b 55%, #252b48);
        }
        .tv6-section--pasta .tv6-photo {
            background: linear-gradient(145deg, #8761b5, #493d70 55%, #282b48);
        }
        .tv6-photo::after {
            content: "";
            position: absolute;
            inset: 0;
            pointer-events: none;
            background: linear-gradient(90deg, transparent 60%, rgba(13, 24, 23, .28));
        }
        .tv6-photo img {
            display: block;
            width: 100%;
            height: 100%;
            min-height: 0;
            border-radius: inherit;
            object-fit: cover;
        }
        .tv6-photo-placeholder {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 100%;
            min-height: 0;
            padding: 10px;
            color: rgba(238, 255, 249, .78);
            font-size: 13px;
            font-weight: 900;
            letter-spacing: .16em;
            text-align: center;
            text-transform: uppercase;
            background:
                radial-gradient(circle at 50% 35%, rgba(142, 255, 222, .2), transparent 38%),
                linear-gradient(145deg, #286e64, #253d40 60%, #292d49);
        }
        .tv6-section--pasta .tv6-photo-placeholder {
            background:
                radial-gradient(circle at 50% 35%, rgba(222, 194, 255, .22), transparent 38%),
                linear-gradient(145deg, #7656a2, #393451 60%, #292d49);
        }
        .tv6-content {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-width: 0;
            padding: clamp(9px, .8vw, 15px);
        }
        .tv6-name {
            margin: 0;
            color: #edfff9;
            font-size: clamp(17px, 1.35vw, 25px);
            font-weight: 950;
            line-height: 1.08;
            letter-spacing: -.02em;
            overflow-wrap: anywhere;
        }
        .tv6-section--pasta .tv6-name::after {
            background:linear-gradient(90deg,#e2d5ff,rgba(226,213,255,.18));
        }
        .tv6-section--pasta .tv6-name { color: #f3edff; }
        .tv6-description {
            margin-top: 5px;
            color: #c8e5dc;
            font-size: clamp(11px, .78vw, 15px);
            line-height: 1.22;
        }
        .tv6-section--pasta .tv6-description { color: #ddd1f2; }
        .tv6-meta {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-top: 5px;
            padding: 5px 8px;
            border: 1px solid rgba(126, 235, 207, .25);
            border-radius: 13px;
            background: linear-gradient(145deg, rgba(18, 113, 96, .42), rgba(22, 65, 60, .58));
        }
        .tv6-section--pasta .tv6-meta {
            border-color: rgba(203, 178, 255, .28);
            background: linear-gradient(145deg, rgba(112, 78, 166, .4), rgba(57, 48, 91, .62));
        }
        .tv6-weight {
            color: #b9e8d9;
            font-size: clamp(11px, .8vw, 15px);
            font-weight: 750;
            white-space: nowrap;
        }
        .tv6-section--pasta .tv6-weight { color: #ded0f7; }
        .tv6-price {
            color: #aaffdf;
            font-size: clamp(17px, 1.25vw, 24px);
            font-weight: 950;
            line-height: 1;
            white-space: nowrap;
            text-shadow: 0 2px 12px rgba(87, 255, 202, .12);
        }
        .tv6-section--pasta .tv6-price {
            color: #e4d0ff;
            text-shadow: 0 2px 12px rgba(192, 145, 255, .16);
        }
        .tv6-empty {
            grid-column: 1 / -1;
            padding: 44px 24px;
            border: 1px dashed rgba(139, 232, 209, .35);
            border-radius: 18px;
            color: #d7fff1;
            background: rgba(14, 37, 34, .78);
            font-size: clamp(18px, 1.5vw, 27px);
            text-align: center;
        }
        @media (max-width: 1050px) {
            .tv6-grid { grid-template-columns: 1fr; }
             .tv6-card { grid-template-columns: minmax(105px, 25%) minmax(0, 1fr); height: clamp(145px, 18vh, 190px); }
        }
        @media (max-width: 620px) {
            .tv6-page { padding: 14px; }
            .tv6-header { align-items: center; flex-direction: row; gap: 12px; padding-bottom: 14px; }
            .tv6-logo { width: clamp(105px, 31vw, 170px); max-height: 76px; }
            .tv6-title { font-size: clamp(22px, 6.4vw, 36px); }
            .tv6-card { grid-template-columns: 1fr; height: auto; min-height: 0; }
            .tv6-photo, .tv6-photo img, .tv6-photo-placeholder { min-height: 0; max-height: 230px; }
            .tv6-content { padding: 15px; }
            .tv6-name { font-size: 23px; }
            .tv6-meta { margin-top: 13px; }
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
        .tv6-page {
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
        .tv6-header {
            grid-column:1 / -1;
            grid-row:1;
            min-height:0;
            height:100%;
            margin:0;
            padding:0 clamp(8px,1vw,18px);
            border-bottom:1px solid rgba(255,255,255,.65);
            gap:clamp(12px,2vw,36px);
        }
        .tv6-logo {
            width:auto;
            max-width:32%;
            max-height:90%;
            height:90%;
            object-fit:contain;
        }
        .tv6-heading { min-width:0; }
        .tv6-title {
            font-size:clamp(28px,3.2vw,60px);
            line-height:1;
            text-shadow:0 2px 10px rgba(30,55,75,.18);
        }
        .tv6-section { display:contents; }
        .tv6-grid { display:contents; }
        .tv6-card {
            height:100%;
            min-height:0;
            min-width:0;
            grid-template-columns:minmax(105px,25%) minmax(0,1fr) minmax(118px,20%);
            border-radius:clamp(12px,1.1vw,20px);
        }
        .tv6-photo {
            height:calc(100% - 14px);
            min-height:0;
            margin:7px;
            align-self:stretch;
        }
        .tv6-photo img,
        .tv6-photo-placeholder {
            width:100%;
            height:100%;
            min-height:0;
        }
        .tv6-content { display:contents; }
        .tv6-content > div:first-child {
            grid-column:2;
            grid-row:1;
            align-self:center;
            min-width:0;
            padding:clamp(8px,.85vw,16px);
        }
        .tv6-name {
            font-size:clamp(19px,1.65vw,31px);
            line-height:1.08;
        }
        .tv6-description {
            margin-top:clamp(7px,.7vw,13px);
            font-size:clamp(14px,1.12vw,21px);
            line-height:1.28;
        }
        .tv6-empty { grid-column:1 / -1; min-height:0; }
        @media (max-width:620px) {
            .tv6-page {
                padding:6px;
                grid-template-columns:repeat(2,minmax(0,1fr));
                grid-template-rows:15% repeat(3,minmax(0,1fr));
                gap:5px;
            }
            .tv6-header { flex-direction:row; padding:0 5px; gap:7px; }
            .tv6-logo { width:auto; max-width:30%; height:85%; max-height:85%; }
            .tv6-title { font-size:clamp(17px,4vw,27px); }
            .tv6-card { grid-template-columns:minmax(60px,24%) minmax(0,1fr) minmax(65px,21%); }
            .tv6-photo { margin:4px; height:calc(100% - 8px); }
            .tv6-content > div:first-child { padding:5px; }
            .tv6-name { font-size:clamp(12px,2vw,17px); }
            .tv6-description { font-size:clamp(10px,1.5vw,13px); margin-top:4px; }
        }

        .tv6-meta {
            grid-column:3; grid-row:1;
            display:flex; flex-direction:column; flex-wrap:nowrap;
            align-items:flex-start; justify-content:flex-start;
            min-width:0; height:100%; margin:0;
            padding:clamp(10px,.9vw,17px) clamp(7px,.7vw,13px);
            border:0; border-left:1px solid rgba(255,255,255,.14);
            border-radius:0;
            background:transparent;
        }
        .tv6-weight {
            order:-1;
            display:block;
            margin:0 0 clamp(8px,.8vw,15px);
            font-size:clamp(12px,.95vw,18px);
            white-space:normal;
        }
        .tv6-price {
            display:block;
            margin-top:0;
            font-size:clamp(22px,2vw,38px);
            line-height:1.05;
            white-space:normal;
        }
        @media (max-width:620px) {
            .tv6-meta { padding:7px 4px; }
            .tv6-weight { font-size:clamp(9px,1.4vw,12px); margin-bottom:5px; }
            .tv6-price { font-size:clamp(13px,2vw,18px); }
        }

    
        /* Финальная настройка читаемости и пропорций карточек. */
        body {
            background-color:#c8dce9 !important;
            background-image:
                radial-gradient(ellipse at 12% 8%, rgba(255,255,255,.52) 0%, transparent 42%),
                radial-gradient(ellipse at 88% 18%, rgba(255,220,174,.34) 0%, transparent 42%),
                linear-gradient(125deg,#b9d8e8 0%,#cbd8e7 38%,#c4ddcf 72%,#e6cfb2 100%) !important;
        }
        .tv6-title {
            color:#fffaf0;
            text-shadow:
                0 2px 3px rgba(15,28,43,.9),
                0 5px 12px rgba(15,28,43,.72),
                0 0 22px rgba(15,28,43,.48);
        }
        .tv6-card { grid-template-columns:minmax(105px,25%) minmax(0,1fr) minmax(118px,20%); }
        .tv6-photo {
            width:calc(100% - 14px);
            height:auto;
            max-height:calc(100% - 14px);
            aspect-ratio:1 / 1;
            margin:0;
            justify-self:center;
            align-self:center;
            overflow:hidden;
        }
        .tv6-photo img,
        .tv6-photo-placeholder {
            display:block;
            width:100%;
            height:100%;
            min-height:0;
            object-fit:cover;
        }
        .tv6-content > div:first-child {
            align-self:stretch;
            padding-top:clamp(11px,1vw,19px);
        }
        .tv6-name {
            position:relative;
            margin:0 0 clamp(8px,.7vw,13px);
            padding-bottom:clamp(7px,.55vw,11px);
        }
        .tv6-name::after {
            content:"";
            display:block;
            width:clamp(84px,10vw,172px);
            height:6px;
            margin-top:clamp(6px,.55vw,10px);
            border-radius:3px;
            background:linear-gradient(90deg,#caffee,rgba(202,255,238,.18));
            box-shadow:0 2px 7px rgba(0,0,0,.2);
        }
        .tv6-description {
            font-size:clamp(16px,1.3vw,24px);
            line-height:1.3;
        }
        @media (max-width:620px) {
            .tv6-photo {
                width:calc(100% - 8px);
                max-height:calc(100% - 8px);
                margin:0;
            }
            .tv6-content > div:first-child { padding-top:8px; }
            .tv6-description { font-size:clamp(11px,1.7vw,15px); }
        }

        .tv6-meta {
            align-items:center;
            justify-content:center;
            text-align:center;
            border-left:0;
            padding:clamp(8px,.8vw,15px);
        }
        .tv6-price {
            order:1;
            width:100%;
            text-align:center;
            font-size:clamp(27px,2.45vw,47px);
        }
        .tv6-weight {
            order:2;
            width:100%;
            margin:clamp(6px,.55vw,10px) 0 0;
            text-align:center;
            font-size:clamp(15px,1.3vw,24px);
        }
        @media (max-width:620px) {
            .tv6-price { font-size:clamp(15px,2.5vw,21px); }
            .tv6-weight { font-size:clamp(10px,1.7vw,14px); }
        }

    
        /* Убираем визуальную полосу/подложку между описанием и блоком цены/веса. */
        .tv6-content,
        .tv6-content > div:first-child,
        .tv6-meta {
            border:0 !important;
            box-shadow:none !important;
        }
        .tv6-meta {
            background:transparent !important;
            border-left:0 !important;
            border-radius:0 !important;
        }

        /* Масштабирование фото при изменении размера окна, включая полноэкранный F11. */
        .tv6-content {
            padding-left:8px;
        }

        .tv6-card {
            container-type:size;
            /* Ширина фотоколонки растёт вместе с высотой карточки в fullscreen. */
            grid-template-columns:minmax(105px,min(38cqh,34%)) minmax(0,1fr) minmax(118px,20%);
        }
        .tv6-photo {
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
        .tv6-photo img,
        .tv6-photo-placeholder {
            width:100%;
            height:100%;
            min-width:0;
            min-height:0;
            object-fit:cover;
        }
            @media (max-width:620px) {
            .tv6-card {
                grid-template-columns:minmax(60px,24%) minmax(0,1fr) minmax(65px,22%);
            }
        }

        /* Финальная корректировка расстояний, акцентов и фотографий. */
        .tv6-card {
            grid-template-columns:minmax(105px,min(38cqh,29%)) minmax(0,1fr) minmax(118px,20%);
        }
        .tv6-content > div:first-child {
            padding-left:4px;
        }
        .tv6-name::after {
            width:clamp(168px,20vw,344px);
            height:6px;
        }
        .tv6-title span {
            color:#caffee !important;
        }
        .tv6-photo {
            background:#dce5eb !important;
        }
        .tv6-photo::after {
            display:none !important;
            content:none !important;
            background:none !important;
        }
        .tv6-photo img {
            filter:none !important;
            opacity:1 !important;
        }
        .tv6-photo-placeholder {
            background:#dce5eb !important;
        }
        @media (max-width:620px) {
            .tv6-card {
                grid-template-columns:minmax(60px,24%) minmax(0,1fr) minmax(65px,22%);
            }
            .tv6-content > div:first-child {
                padding-left:4px;
            }
        }

        /* Единый интервал между фото и текстом при обычном и полноэкранном просмотре. */
        .tv6-card {
            grid-template-columns:minmax(105px,29%) minmax(0,1fr) minmax(118px,20%);
        }
        .tv6-photo {
            width:calc(100% - 10px);
            max-width:100%;
            max-height:calc(100% - 10px);
            height:auto;
            aspect-ratio:1 / 1;
            margin:0 0 0 5px;
        }
        .tv6-content > div:first-child {
            padding-left:4px;
        }
        .tv6-name::after {
            height:3px;
        }
        .tv6-description {
            margin-top:2px;
        }
        @media (max-width:620px) {
            .tv6-card {
                grid-template-columns:minmax(60px,24%) minmax(0,1fr) minmax(65px,22%);
            }
        }

        
        /* Компактнее заголовок: описание начинается выше на всех TV5–TV7. */
        .tv6-name {
            margin-bottom:clamp(2px,.2vw,4px);
            padding-bottom:clamp(2px,.2vw,4px);
        }
        .tv6-name::after {
            margin-top:clamp(2px,.2vw,4px);
        }

        /* Фото сохраняет почти полную высоту карточки при обычном показе и F11. */
        .tv6-card {
            container-type:size;
        }
        .tv6-photo {
            width:auto;
            height:calc(100cqh - 10px);
            max-width:calc(100% - 5px);
            max-height:none;
            aspect-ratio:1 / 1;
            margin:0 0 0 5px;
            justify-self:start;
            align-self:center;
        }
        .tv6-photo img,
        .tv6-photo-placeholder {
            width:100%;
            height:100%;
            min-width:0;
            min-height:0;
            object-fit:cover;
        }


        /* Не даём текстовой колонке прилипать к увеличенному фото в F11. */
        .tv6-content > div:first-child {
            padding-left:clamp(10px,1vw,18px);
        }

        /* Амперсанд в заголовке не выделяется отдельным цветом. */
        .tv6-title span {
            color:inherit !important;
        }
    
        /* Убираем линию-разделитель между шапкой и карточками блюд. */
        .tv6-header {
            border-bottom:0 !important;
        }


        /* Единая светлая ресторанная тема: TV6 — лёгкий оливковый акцент. */
        body {
            color:#39332c !important;
            background-color:#e9e3d8 !important;
            @if($backgroundUrl)
                background-image:url('{{ $backgroundUrl }}') !important;
                background-size:{{ $backgroundFit === 'stretch' ? '100% 100%' : $backgroundFit }} !important;
            @else
            background-image:
                radial-gradient(ellipse at 12% 8%, rgba(255,255,255,.72) 0%, transparent 42%),
                radial-gradient(ellipse at 88% 18%, rgba(190,201,169,.22) 0%, transparent 42%),
                linear-gradient(125deg,#e9e3d8 0%,#eee8df 52%,#e4ddd1 100%) !important;
            @endif
            background-position:center center !important;
            background-repeat:no-repeat !important;
            background-attachment:fixed;
        }
        body::before { display:none !important; }
        .tv6-header { border-bottom:0 !important; }
        .tv6-title {
            color:goldenrod !important;
            text-shadow:
                0 1px 2px rgba(42,27,9,.98),
                0 3px 5px rgba(42,27,9,.92),
                0 6px 12px rgba(42,27,9,.82),
                0 10px 22px rgba(42,27,9,.68),
                0 0 18px rgba(126,82,18,.42) !important;
        }
        .tv6-title span { color:inherit !important; }
        .tv6-card {
            background:#fff9ef !important;
            border:1px solid rgba(133,99,63,.18) !important;
            box-shadow:0 7px 20px rgba(74,57,38,.13), inset 0 1px 0 rgba(255,255,255,.9) !important;
        }
        .tv6-card::before {
            background:linear-gradient(90deg,transparent,#9aaa7c,#c5b88b,transparent) !important;
            opacity:.8 !important;
        }
        .tv6-name { color:#38332d !important; }
        .tv6-name::after {
            background:linear-gradient(90deg,#9aaa7c,rgba(154,170,124,.12)) !important;
            box-shadow:none !important;
        }
        .tv6-description { color:#655f56 !important; }
        .tv6-price { color:#9b5e2e !important; }
        .tv6-weight { color:#71695f !important; }
        .tv6-meta { background:transparent !important; }
        .tv6-photo, .tv6-photo-placeholder { background:#e8dfd2 !important; }
        .tv6-photo-placeholder { color:#786b5d !important; }
        .tv6-empty {
            color:#5f554a !important;
            background:#fff9ef !important;
            border-color:rgba(133,99,63,.3) !important;
        }
        .tv6-section--wok .tv6-card::before {
            background:linear-gradient(90deg,transparent,#8eaa78,#c3c99b,transparent) !important;
        }
        .tv6-section--pasta .tv6-card::before {
            background:linear-gradient(90deg,transparent,#c49a6c,#d9bd96,transparent) !important;
        }
        .tv6-variants { display:flex; flex-direction:column; gap:4px; min-width:0; }
        .tv6-variants .tv6-meta { margin-top:0; }
.tv6-variants { grid-column:3; grid-row:1; display:flex; flex-direction:column; justify-content:center; gap:4px; min-width:0; padding:clamp(6px,.6vw,11px); border-left:1px solid rgba(255,255,255,.14); }
        .tv6-variants .tv6-meta { grid-column:auto; grid-row:auto; height:auto; margin:0; padding:3px 4px; border:0; }
        .tv6-variants .tv6-weight { margin:0 0 3px; font-size:clamp(10px,.8vw,15px); }
        .tv6-variants .tv6-price { font-size:clamp(16px,1.35vw,25px); }

        /* Общие пропорции шапки TV5–TV8; цветовые темы экранов остаются индивидуальными. */
        .tv6-header {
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
        .tv6-logo {
            flex:0 1 auto;
            width:auto;
            height:90%;
            max-width:32%;
            max-height:90%;
            object-fit:contain;
            object-position:left center;
        }
        .tv6-heading {
            flex:1 1 0;
            min-width:0;
            margin-left:auto;
            text-align:right;
        }
        .tv6-title {
            max-width:100%;
            margin:0;
            font-size:clamp(26px,3.2vw,58px);
            line-height:1.02;
            overflow-wrap:anywhere;
        }

        @include('tv.partials.constructor-styles')
        @include('tv.partials.header-system-styles', ['tvHeaderScreen' => 6])
    </style>
    @include('tv.partials.dish-grid-styles', ['dishGridScreen' => 6])
</head>
<body>
    <main class="tv6-page">
        <header class="tv6-header">
            <img
                class="tv6-logo"
                src="{{ asset('images/org/2/elk-i-igolki-logo.png') }}"
                alt="{{ $organization->name }}"
            >
            <div class="tv6-heading">
                <h1 class="tv6-title">{{ mb_strtoupper($screenName) }}</h1>
            </div>
        </header>

        @forelse ($sections as $section)
            @php
                $isPastaSection = str_contains(mb_strtolower($section->name), 'паста');
            @endphp

            <section class="tv6-section {{ $isPastaSection ? 'tv6-section--pasta' : 'tv6-section--wok' }}">
                {{-- Section names hidden: the main title already identifies the menu. --}}

                <div class="tv6-grid">
                    @forelse ($section->tv_display_items as $item)
                        <article class="tv6-card">
                            <div class="tv6-photo">
                                <img
                                    src="{{ $item->image_url ?: asset('images/org/' . $organization->id . '/not-img.jpeg') }}"
                                    alt="{{ $item->name }}"
                                    loading="lazy"
                                    onerror="this.onerror=null;this.src='{{ asset('images/org/' . $organization->id . '/not-img.jpeg') }}';"
                                >
                            </div>

                            <div class="tv6-content">
                                <div>
                                    <h3 class="tv6-name">{{ $item->name }}</h3>
                                    @if ($item->description)
                                        <div class="tv6-description">{{ $item->description }}</div>
                                    @endif
                                </div>

                                <div class="tv6-variants">
                                    @foreach ($item->variants as $variant)
                                        <div class="tv6-meta">
                                            <span class="tv6-weight">
                                                @if ($variant->weight !== null)
                                                    {{ number_format((float) $variant->weight, 0, ',', ' ') }}
                                                @endif
                                                {{ $variant->unit }}
                                            </span>
                                            <span class="tv6-price">{{ number_format((float) $variant->price, 0, ',', ' ') }} ₽</span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </article>
                    @empty
                        <div class="tv6-empty">В этом разделе пока нет доступных блюд</div>
                    @endforelse
                </div>
            </section>
        @empty
            <div class="tv6-empty">Разделы «Лапша WOK» и «Паста» пока не найдены или временно недоступны.</div>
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
