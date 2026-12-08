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
        /* TV1: единая светлая ресторанная тема и карточки как на TV5–TV7. */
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

        .tv1-header {
            justify-content:space-between;
            min-height:clamp(88px,13vh,150px);
            margin-bottom:clamp(10px,1vw,18px);
            padding:0 4px;
            border:0 !important;
        }
        .tv1-logo {
            width:auto;
            max-width:32%;
            height:90%;
            max-height:clamp(70px,11vh,132px);
            object-fit:contain;
            filter:drop-shadow(0 3px 8px rgba(42,27,9,.2));
        }
        .tv1-heading {
            min-width:0;
            margin-left:auto;
            text-align:right;
        }
        .tv1-title {
            margin:0;
            color:goldenrod !important;
            font-size:clamp(28px,3.2vw,60px);
            font-weight:950;
            line-height:1;
            letter-spacing:-.035em;
            text-shadow:
                0 1px 2px rgba(42,27,9,.98),
                0 3px 5px rgba(42,27,9,.92),
                0 6px 12px rgba(42,27,9,.82),
                0 10px 22px rgba(42,27,9,.68),
                0 0 18px rgba(126,82,18,.42) !important;
        }

        /* Разделы остаются в исходных трёх колонках, меняется только оформление. */
        .tv1-panel {
            border:1px solid rgba(133,99,63,.2) !important;
            border-radius:20px;
            background:rgba(255,249,239,.68) !important;
            box-shadow:0 7px 20px rgba(74,57,38,.11), inset 0 1px 0 rgba(255,255,255,.78) !important;
            backdrop-filter:blur(7px);
        }
        .tv1-panel--pasta,
        .tv1-panel--grill,
        .tv1-panel--hotdogs {
            border-color:rgba(133,99,63,.2) !important;
            background:rgba(255,249,239,.68) !important;
        }
        .tv1-section-title,
        .tv1-panel--pasta .tv1-section-title,
        .tv1-panel--grill .tv1-section-title,
        .tv1-panel--hotdogs .tv1-section-title {
            color:#8d6038 !important;
            font-size:clamp(19px,1.55vw,29px);
            letter-spacing:.045em;
            text-shadow:none;
        }
        .tv1-section-title::after,
        .tv1-panel--pasta .tv1-section-title::after,
        .tv1-panel--grill .tv1-section-title::after,
        .tv1-panel--hotdogs .tv1-section-title::after {
            height:1px;
            background:linear-gradient(90deg,rgba(196,154,108,.65),transparent) !important;
        }

        /* Карточка TV5–TV7: фото слева, название/описание по центру,
           цена и вес в отдельной правой колонке. */
        .tv1-card {
            container-type:size;
            grid-template-columns:minmax(105px,34%) minmax(0,1fr) minmax(100px,20%);
            border:1px solid rgba(133,99,63,.18) !important;
            border-radius:clamp(12px,1.1vw,20px);
            background:#fff9ef !important;
            box-shadow:0 7px 20px rgba(74,57,38,.13), inset 0 1px 0 rgba(255,255,255,.9) !important;
        }
        .tv1-card::before {
            background:linear-gradient(90deg,transparent,#c49a6c,#d8b58c,transparent) !important;
            opacity:.8 !important;
        }
        .tv1-photo {
            width:auto;
            height:calc(100cqh - 10px);
            max-width:calc(100% - 5px);
            max-height:none;
            aspect-ratio:1 / 1;
            margin:0 0 0 5px;
            justify-self:start;
            align-self:center;
            border-radius:16px;
            background:#e8dfd2 !important;
        }
        .tv1-photo::after { display:none !important; content:none !important; }
        .tv1-photo img {
            width:100%;
            height:100%;
            min-width:0;
            min-height:0;
            object-fit:cover;
            filter:none !important;
            opacity:1 !important;
        }
        .tv1-photo-placeholder {
            width:100%;
            height:100%;
            min-height:0;
            color:#786b5d !important;
            background:#e8dfd2 !important;
        }
        .tv1-content { display:contents; }
        .tv1-content > div:first-child {
            grid-column:2;
            grid-row:1;
            align-self:stretch;
            min-width:0;
            padding:clamp(11px,1vw,19px) clamp(10px,1vw,18px);
        }
        .tv1-name,
        .tv1-panel--pasta .tv1-name,
        .tv1-panel--grill .tv1-name,
        .tv1-panel--hotdogs .tv1-name {
            position:relative;
            margin:0 0 clamp(2px,.2vw,4px);
            padding-bottom:clamp(2px,.2vw,4px);
            color:#38332d !important;
            font-size:clamp(19px,1.65vw,31px);
            line-height:1.08;
        }
        .tv1-name::after {
            content:"";
            display:block;
            width:clamp(110px,13vw,230px);
            height:3px;
            margin-top:clamp(2px,.2vw,4px);
            border-radius:3px;
            background:linear-gradient(90deg,#c49a6c,rgba(196,154,108,.12)) !important;
        }
        .tv1-description,
        .tv1-panel--pasta .tv1-description,
        .tv1-panel--grill .tv1-description,
        .tv1-panel--hotdogs .tv1-description {
            margin-top:2px;
            color:#655f56 !important;
            font-size:clamp(14px,1.12vw,21px);
            line-height:1.3;
            -webkit-line-clamp:4;
        }
        .tv1-meta {
            grid-column:3;
            grid-row:1;
            display:flex;
            flex-direction:column;
            flex-wrap:nowrap;
            align-items:center;
            justify-content:center;
            min-width:0;
            height:100%;
            margin:0;
            padding:clamp(8px,.8vw,15px);
            border:0 !important;
            border-radius:0;
            background:transparent !important;
            text-align:center;
        }
        .tv1-price,
        .tv1-panel--pasta .tv1-price,
        .tv1-panel--grill .tv1-price,
        .tv1-panel--hotdogs .tv1-price {
            order:1;
            width:100%;
            color:#9b5e2e !important;
            font-size:clamp(25px,2.2vw,43px);
            line-height:1.05;
            text-align:center;
            text-shadow:none;
        }
        .tv1-weight,
        .tv1-panel--pasta .tv1-weight,
        .tv1-panel--grill .tv1-weight,
        .tv1-panel--hotdogs .tv1-weight {
            order:2;
            width:100%;
            margin:clamp(6px,.55vw,10px) 0 0;
            color:#71695f !important;
            font-size:clamp(14px,1.15vw,22px);
            font-weight:750;
            text-align:center;
            white-space:normal;
        }
        .tv1-empty {
            color:#5f554a !important;
            background:#fff9ef !important;
            border:1px solid rgba(133,99,63,.2);
            border-radius:14px;
        }

        @media (max-width:1100px) {
            .tv1-card { grid-template-columns:minmax(80px,28%) minmax(0,1fr) minmax(78px,20%); }
            .tv1-content > div:first-child { padding:8px; }
            .tv1-name { font-size:clamp(15px,1.8vw,22px); }
            .tv1-description { font-size:clamp(11px,1.1vw,15px); }
            .tv1-price { font-size:clamp(18px,2vw,26px); }
            .tv1-weight { font-size:clamp(11px,1.1vw,15px); }
        }
        @media (max-width:760px) {
            .tv1-header { min-height:90px; }
            .tv1-logo { max-width:30%; height:85%; }
            .tv1-title { font-size:clamp(20px,5vw,34px); }
            .tv1-card { grid-template-columns:minmax(100px,32%) minmax(0,1fr); }
            .tv1-photo { width:calc(100% - 8px); height:auto; max-height:calc(100% - 8px); margin:0 0 0 4px; }
            .tv1-content { display:flex; padding:8px; }
            .tv1-meta { display:flex; flex-direction:row; grid-column:1 / -1; grid-row:auto; height:auto; justify-content:space-between; text-align:left; }
            .tv1-price,.tv1-weight { width:auto; text-align:left; }
            .tv1-price { font-size:21px; }
            .tv1-weight { margin:0; font-size:13px; }
        }

        /* Текст карточек и разделов уменьшен на 20%, заголовок «НАШИ НОВИНКИ» намеренно выделен крупнее. */
        .tv1-title {
            font-size:clamp(36px,3.8vw,72px) !important;
            font-weight:950;
            letter-spacing:-.025em;
        }
        .tv1-section-title,
        .tv1-panel--pasta .tv1-section-title,
        .tv1-panel--grill .tv1-section-title,
        .tv1-panel--hotdogs .tv1-section-title {
            font-size:clamp(15.2px,1.24vw,23.2px) !important;
        }
        .tv1-name,
        .tv1-panel--pasta .tv1-name,
        .tv1-panel--grill .tv1-name,
        .tv1-panel--hotdogs .tv1-name {
            font-size:clamp(15.2px,1.32vw,24.8px) !important;
        }
        .tv1-description,
        .tv1-panel--pasta .tv1-description,
        .tv1-panel--grill .tv1-description,
        .tv1-panel--hotdogs .tv1-description {
            font-size:clamp(11.2px,.896vw,16.8px) !important;
        }
        .tv1-price,
        .tv1-panel--pasta .tv1-price,
        .tv1-panel--grill .tv1-price,
        .tv1-panel--hotdogs .tv1-price {
            font-size:clamp(20px,1.76vw,34.4px) !important;
        }
        .tv1-weight,
        .tv1-panel--pasta .tv1-weight,
        .tv1-panel--grill .tv1-weight,
        .tv1-panel--hotdogs .tv1-weight {
            font-size:clamp(11.2px,.92vw,17.6px) !important;
        }
        .tv1-photo-placeholder {
            font-size:clamp(7.2px,.52vw,9.6px) !important;
        }
        .tv1-empty { font-size:clamp(10.4px,.8vw,14.4px) !important; }

        @media (max-width:1100px) {
            .tv1-name { font-size:clamp(12px,1.44vw,17.6px) !important; }
            .tv1-description { font-size:8px !important; }
            .tv1-price { font-size:clamp(14.4px,1.6vw,20.8px) !important; }
            .tv1-weight { font-size:clamp(8.8px,.88vw,12px) !important; }
        }
        @media (max-width:760px) {
            .tv1-title { font-size:clamp(30px,6vw,42px) !important; }
            .tv1-name { font-size:clamp(13.6px,3.2vw,19.2px) !important; }
            .tv1-description { font-size:clamp(9.6px,2.24vw,12.8px) !important; }
            .tv1-weight { font-size:10.4px !important; }
            .tv1-price { font-size:16.8px !important; }
        }

        /* Цена и вес дополнительно уменьшены на 10% относительно текущих размеров. */
        .tv1-price,
        .tv1-panel--pasta .tv1-price,
        .tv1-panel--grill .tv1-price,
        .tv1-panel--hotdogs .tv1-price {
            font-size:clamp(18px,1.584vw,30.96px) !important;
        }
        .tv1-weight,
        .tv1-panel--pasta .tv1-weight,
        .tv1-panel--grill .tv1-weight,
        .tv1-panel--hotdogs .tv1-weight {
            font-size:clamp(10.08px,.828vw,15.84px) !important;
        }
        @media (max-width:1100px) {
            .tv1-price { font-size:clamp(12.96px,1.44vw,18.72px) !important; }
            .tv1-weight { font-size:clamp(7.92px,.792vw,10.8px) !important; }
        }
        @media (max-width:760px) {
            .tv1-price { font-size:15.12px !important; }
            .tv1-weight { font-size:9.36px !important; }
        }

        /* Название и цена/вес располагаются в одной верхней строке;
           описание занимает всю ширину двух текстовых колонок ниже. */
        .tv1-card {
            grid-template-rows:auto minmax(0,1fr);
        }
        .tv1-photo {
            grid-column:1;
            grid-row:1 / span 2;
        }
        .tv1-content > div:first-child {
            display:contents;
        }
        .tv1-name,
        .tv1-panel--pasta .tv1-name,
        .tv1-panel--grill .tv1-name,
        .tv1-panel--hotdogs .tv1-name {
            grid-column:2;
            grid-row:1;
            align-self:center;
            min-width:0;
            margin:0;
            padding:clamp(10px,.8vw,15px) 0 clamp(4px,.35vw,7px) clamp(10px,1vw,18px);
            -webkit-line-clamp:2;
            display:-webkit-box;
            -webkit-box-orient:vertical;
            overflow:hidden;
        }
        .tv1-name::after {
            margin-top:clamp(3px,.25vw,5px);
        }
        .tv1-meta {
            grid-column:3;
            grid-row:1;
            align-self:stretch;
            height:auto;
            padding:clamp(7px,.6vw,11px) clamp(6px,.6vw,11px);
        }
        .tv1-description,
        .tv1-panel--pasta .tv1-description,
        .tv1-panel--grill .tv1-description,
        .tv1-panel--hotdogs .tv1-description {
            grid-column:2 / 4;
            grid-row:2;
            align-self:start;
            min-width:0;
            margin:0;
            padding:0 clamp(10px,1vw,18px) clamp(8px,.7vw,13px);
            -webkit-line-clamp:3;
        }
        @media (max-width:760px) {
            .tv1-card {
                grid-template-rows:auto auto;
            }
            .tv1-photo {
                grid-column:1;
                grid-row:1;
            }
            .tv1-content > div:first-child {
                display:block;
                padding:8px;
            }
            .tv1-name,
            .tv1-panel--pasta .tv1-name,
            .tv1-panel--grill .tv1-name,
            .tv1-panel--hotdogs .tv1-name {
                display:block;
                grid-column:auto;
                grid-row:auto;
                padding:0;
                margin:0 0 4px;
                overflow:visible;
            }
            .tv1-description,
            .tv1-panel--pasta .tv1-description,
            .tv1-panel--grill .tv1-description,
            .tv1-panel--hotdogs .tv1-description {
                grid-column:auto;
                grid-row:auto;
                padding:0;
                margin-top:2px;
            }
            .tv1-meta {
                grid-column:1 / -1;
                grid-row:auto;
            }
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
            <div class="tv1-heading">
                <h1 class="tv1-title">НАШИ НОВИНКИ</h1>
            </div>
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
