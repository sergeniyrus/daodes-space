@extends('organizations.layouts.management')

@section('title_page')
    Студия TV{{ $screen }} — {{ $organization->name }}
@endsection

@section('management-content')
@php
$configuredScreenName = trim((string) ($config['name'] ?? ''));
$screenName = $configuredScreenName !== '' ? $configuredScreenName : 'TV-экран ' . $screen;
if ((int) $screen === 1 && in_array($screenName, ['TV1', 'TV-экран 1'], true)) {
    $screenName = 'НАШИ НОВИНКИ';
}
$defaults = [
 'font_family'=>'inter',
 'title_size'=>match((int)$screen){1=>72,2=>120,5,6,7,8=>60,default=>52},
 'section_size'=>match((int)$screen){1=>27,2=>38,default=>30},
 'item_size'=>match((int)$screen){1=>25,2=>32,default=>27},
 'description_size'=>match((int)$screen){1=>13,4=>20,default=>18},
 'weight_size'=>(int)$screen===1?14:20,'price_size'=>(int)$screen===1?20:34,
 'font_weight'=>900,'line_height'=>(int)$screen===1?1.1:1.2,'grid_columns'=>0,'dish_columns'=>0,'dish_rows'=>0,
 'card_gap'=>(int)$screen===2?0:12,'card_padding'=>(int)$screen===2?12:((int)$screen===4?8:0),
 'image_size'=>match((int)$screen){1=>31,2=>28,default=>25},
 'card_radius'=>match((int)$screen){1=>16,5,6,7,8=>18,default=>14},
 'card_opacity'=>(int)$screen===2?68:((int)$screen===4?64:100),
 'background_color'=>match((int)$screen){1,3=>'#101B19',2=>(($config['theme']??'bright-red')==='bright-red'?'#FFF0F0':'#F3EDE2'),default=>'#E9E3D8'},
 'title_color'=>match((int)$screen){1,3=>'#E8FFF8',2=>$config['colors']['screen_title']??'#C90016',5,6,7,8=>'#DAA520',default=>'#39332C'},
 'section_color'=>match((int)$screen){1,3=>'#CAFFEE',2=>$config['colors']['section_title']??'#C90016',default=>'#6B563E'},
 'item_color'=>match((int)$screen){1,3=>'#EDFFF9',2=>$config['colors']['item_name']??'#A90012',default=>'#38332D'},
 'description_color'=>match((int)$screen){1,3=>'#C8E5DC',2=>$config['colors']['description']??'#492126',default=>'#655F56'},
 'weight_color'=>match((int)$screen){1,3=>'#B9E8D9',2=>$config['colors']['weight']??'#8D1B28',default=>'#71695F'},
 'price_color'=>match((int)$screen){1,3=>'#AAFFDF',2=>$config['colors']['price']??'#E00018',default=>'#9B5E2E'},
 'card_color'=>match((int)$screen){1,3=>'#42635A',2=>$config['colors']['card_bg']??'#FFFFFF',default=>'#FFF9EF'}
];
$legacyColorMap = [
 'background_color' => $config['colors']['background'] ?? null,
 'title_color' => $config['colors']['screen_title'] ?? null,
 'section_color' => $config['colors']['section_title'] ?? null,
 'item_color' => $config['colors']['item_name'] ?? null,
 'description_color' => $config['colors']['description'] ?? null,
 'weight_color' => $config['colors']['weight'] ?? null,
 'price_color' => $config['colors']['price'] ?? null,
 'card_color' => $config['colors']['card_bg'] ?? null,
];
foreach ($legacyColorMap as $key => $value) {
 if (is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/', $value)) $defaults[$key] = $value;
}
$d = array_merge($defaults, $design);
$dishRowsValue = max(0, min(6, (int) ($d['dish_rows'] ?? 0)));
$dishColumnsValue = max(0, min(12, (int) ($d['dish_columns'] ?? 0)));
// Автоматический режим включается, только если оба параметра не заданы.
if ($dishRowsValue === 0 || $dishColumnsValue === 0) {
    $dishRowsValue = 0;
    $dishColumnsValue = 0;
}
$dishTotalValue = $dishRowsValue * $dishColumnsValue;
$themes = [
 'aurora'=>['name'=>'Aurora','colors'=>['background_color'=>'#101820','title_color'=>'#EAFBF8','section_color'=>'#7BE0CE','item_color'=>'#FFFFFF','description_color'=>'#C6D8D5','weight_color'=>'#9DC8BE','price_color'=>'#7BE0CE','card_color'=>'#243A42']],
 'nordic'=>['name'=>'Nordic','colors'=>['background_color'=>'#E8EEF2','title_color'=>'#243746','section_color'=>'#456A7D','item_color'=>'#263A46','description_color'=>'#60717B','weight_color'=>'#668A83','price_color'=>'#A45D36','card_color'=>'#FFFFFF']],
 'minimal'=>['name'=>'Minimal','colors'=>['background_color'=>'#F4F4F1','title_color'=>'#202421','section_color'=>'#59645D','item_color'=>'#202421','description_color'=>'#727A74','weight_color'=>'#77847A','price_color'=>'#2E6958','card_color'=>'#FFFFFF']],
 'editorial'=>['name'=>'Editorial','colors'=>['background_color'=>'#F0E7D8','title_color'=>'#30291F','section_color'=>'#8B5E3C','item_color'=>'#342C24','description_color'=>'#71665B','weight_color'=>'#82745E','price_color'=>'#A14F2D','card_color'=>'#FFF9EF']],
 'neon'=>['name'=>'Neon','colors'=>['background_color'=>'#090D19','title_color'=>'#F6F7FF','section_color'=>'#6CF5E5','item_color'=>'#F4F6FF','description_color'=>'#B5BED4','weight_color'=>'#8CCDC5','price_color'=>'#FFCE6B','card_color'=>'#1B2440']],
 'warm'=>['name'=>'Warm','colors'=>['background_color'=>'#241D18','title_color'=>'#FFF1DC','section_color'=>'#E7B77A','item_color'=>'#FFF7ED','description_color'=>'#D2BFA9','weight_color'=>'#B9A17E','price_color'=>'#F2C078','card_color'=>'#49372B']],
 'glass'=>['name'=>'Glass','colors'=>['background_color'=>'#17212B','title_color'=>'#F2F8FF','section_color'=>'#A9D7F2','item_color'=>'#FFFFFF','description_color'=>'#C4D0DC','weight_color'=>'#9CB6C9','price_color'=>'#F4D18B','card_color'=>'#526577']]
];
@endphp
<style>
html,body{background:#080d16;color:#eaf0f6;margin:0}.tv-studio{min-height:100vh;padding:18px;box-sizing:border-box;background:radial-gradient(circle at 20% 0%,#1d3340 0,transparent 34%),#080d16}
.tv-studio-head{display:flex;align-items:center;justify-content:space-between;gap:14px;max-width:1800px;margin:0 auto 16px}.tv-studio-head h1{margin:0;color:#f3d17b;font-size:clamp(20px,2vw,30px)}.tv-studio-actions{display:flex;gap:8px;flex-wrap:wrap}
.tv-studio-btn{min-height:38px;padding:8px 13px;border:1px solid #536a7b;border-radius:9px;background:#172534;color:#eaf0f6;font-weight:700;cursor:pointer;text-decoration:none}.tv-studio-btn.primary{background:#d7b76b;color:#17202a;border-color:#d7b76b}
.tv-studio-layout{display:grid;grid-template-columns:240px minmax(480px,1fr) 330px;gap:14px;max-width:1900px;margin:auto;align-items:start}.studio-panel{padding:14px;border:1px solid #314555;border-radius:14px;background:rgba(17,29,41,.94);min-width:0}.studio-panel h2{margin:0 0 12px;color:#e8c879;font-size:16px}.studio-sections{display:grid;gap:7px;max-height:72vh;overflow:auto}.studio-section{display:flex;align-items:flex-start;gap:8px;padding:9px;border:1px solid #344655;border-radius:8px;background:#111e2a}.studio-section small{display:block;color:#9eacb8;margin-top:3px}.studio-canvas-wrap{min-width:0}.studio-canvas{aspect-ratio:16/9;width:100%;display:flex;flex-direction:column;gap:var(--gap);padding:2.2%;box-sizing:border-box;overflow:hidden;border-radius:12px;background:var(--bg);color:var(--title);border:1px solid #617486;box-shadow:0 18px 55px #0008}
.studio-canvas h2{font-size:clamp(18px,2.4vw,var(--title-size));margin:0;color:var(--title);font-weight:800}.studio-canvas-grid{flex:1;min-height:0;display:grid;grid-template-columns:repeat(var(--cols),minmax(0,1fr));gap:var(--gap)}.studio-preview-card[hidden]{display:none!important}.studio-preview-card{min-width:0;overflow:hidden;padding:var(--pad);border-radius:var(--radius);background:color-mix(in srgb,var(--card) calc(var(--opacity)*1%),transparent);display:flex;flex-direction:column;justify-content:center}.studio-preview-card strong{font-size:clamp(9px,1.35vw,22px);color:var(--item)}.studio-preview-card span{font-size:clamp(8px,.9vw,14px);color:var(--desc)}.studio-preview-card small{margin-top:5px;color:var(--price);font-weight:800}
.studio-controls{display:grid;grid-template-columns:1fr 1fr;gap:9px}.studio-controls label{display:grid;gap:4px;font-size:12px;color:#bac8d4}.studio-controls input,.studio-controls select{width:100%;min-width:0;box-sizing:border-box;min-height:34px;padding:5px 7px;border-radius:7px;border:1px solid #415669;background:#0d1722;color:#fff}.studio-controls input[type=color]{height:36px;padding:2px}.studio-field-wide{grid-column:1/-1}.studio-themes{display:grid;grid-template-columns:repeat(2,1fr);gap:7px;margin-bottom:12px}.studio-theme{padding:8px;border:1px solid #43576a;border-radius:8px;background:#101b27;color:#fff;text-align:left;cursor:pointer}.studio-theme.active{border-color:#e8c879;box-shadow:0 0 0 1px #e8c879}.studio-theme i{display:block;height:19px;border-radius:5px;margin-bottom:5px}
.studio-note{font-size:12px;color:#91a2b1;line-height:1.45;margin:8px 0}.studio-toast{color:#8fe0bc;font-weight:700}
@media(max-width:1100px){.tv-studio-layout{grid-template-columns:220px minmax(0,1fr)}.studio-settings-panel{grid-column:1/-1}.studio-controls{grid-template-columns:repeat(4,minmax(0,1fr))}}
@media(max-width:700px){.tv-studio{padding:9px}.tv-studio-head{align-items:flex-start;flex-direction:column}.tv-studio-layout{grid-template-columns:1fr}.studio-sections{max-height:250px}.studio-controls{grid-template-columns:1fr 1fr}.studio-canvas-wrap{grid-row:1}.studio-canvas{min-height:240px}}
</style>
<div class="tv-studio">
 <header class="tv-studio-head">
  <div><h1>🎨 Студия дизайна · TV{{ $screen }}</h1><div class="studio-note">{{ $organization->name }} · изменения сохраняются отдельно для этого экрана</div></div>
  <div class="tv-studio-actions">
   <button class="tv-studio-btn" type="button" id="studio-export">Экспорт темы</button>
   <button class="tv-studio-btn" type="button" id="studio-import-trigger">Импорт темы</button>
   <input type="file" id="studio-import-file" accept="application/json,.json" hidden>
   <a class="tv-studio-btn" href="{{ route('organizations.tv.studio',$organization) }}">▦ Сменить экран</a>
   <a class="tv-studio-btn" href="{{ route('organizations.manage',$organization) }}#tv">← Управление</a>
   <button class="tv-studio-btn primary" type="submit" form="studio-form">Сохранить экран</button>
  </div>
 </header>
 <form id="studio-form" method="POST" action="{{ route('organizations.tv.constructor.save',[$organization,$screen]) }}">
  @csrf @method('PUT')
  <div class="tv-studio-layout">
   <aside class="studio-panel">
    <h2>Разделы меню</h2><p class="studio-note">Отметьте разделы, которые должны отображаться на TV{{ $screen }}. Порядок можно изменить в редакторе меню организации.</p>
    <div class="studio-sections">
     @foreach($sections as $section)
      <label class="studio-section"><input type="checkbox" name="section_ids[]" value="{{ $section->id }}" @checked(in_array((int)$section->id,$selectedSectionIds,true))><span><b>{{ $section->name }}</b><small>{{ $section->items_count }} активных блюд</small></span></label>
     @endforeach
    </div>
   </aside>
   <main class="studio-canvas-wrap">
    <div class="studio-panel" style="margin-bottom:12px">
     <h2>Предпросмотр 16:9</h2>
     <div id="studio-canvas" class="studio-canvas">
      <h2 id="preview-title">{{ $screenName }}</h2>
      <div id="preview-grid" class="studio-canvas-grid">
       @for($previewIndex = 0; $previewIndex < 72; $previewIndex++)
       <div class="studio-preview-card"><strong>Название блюда {{ $previewIndex + 1 }}</strong><span>Описание и состав блюда</span><small>250 г · 500 ₽</small></div>
      @endfor
      </div>
     </div>
     <h2 style="margin-top:14px">Реальный экран · предпросмотр</h2>
     <p class="studio-note">Ниже отображается настоящий TV-экран с меню организации. Изменения оформления применяются в предпросмотре сразу; новый состав разделов вступит в силу после сохранения.</p>
     <iframe id="studio-live-frame" title="Живой предпросмотр TV{{ $screen }}" src="{{ route('organization.tv',$organization) }}?screen={{ $screen }}" style="display:block;width:100%;aspect-ratio:16/9;min-height:460px;border:1px solid #536a7b;border-radius:10px;background:#fff"></iframe>
    </div>
    <div class="studio-panel"><h2>Название экрана</h2><input class="tv-studio-btn" style="width:100%;text-align:left" name="screen_name" maxlength="60" value="{{ old('screen_name', $screenName) }}" required></div>
   </main>
   <aside class="studio-panel studio-settings-panel">
    <h2>7 готовых тем</h2>
    <input type="hidden" name="design_theme" id="studio-theme" value="{{ in_array($config['design_theme'] ?? '', ['aurora','nordic','minimal','editorial','neon','warm','glass'], true) ? $config['design_theme'] : '' }}">
    <div class="studio-themes" id="studio-themes">
     @foreach($themes as $key=>$theme)
      <button type="button" class="studio-theme" data-theme="{{ $key }}"><i style="background:linear-gradient(90deg,{{ $theme['colors']['background_color'] }},{{ $theme['colors']['section_color'] }})"></i>{{ $theme['name'] }}</button>
     @endforeach
    </div>
    @if((int) $screen === 2)
    <h2>Настройки сетки TV2</h2>
    <div class="studio-controls">
     <label>Цветовая схема
      <select name="screen_theme">
       <option value="bright-red" @selected(old('screen_theme', $config['theme'] ?? 'bright-red') === 'bright-red')>Ярко-красная</option>
       <option value="classic-light" @selected(old('screen_theme', $config['theme'] ?? 'bright-red') === 'classic-light')>Светлая классическая</option>
      </select>
     </label>
     <label>Количество блюд на экране
      <select name="screen_layout">
       @foreach([0=>'Авто — подобрать автоматически',1=>'1 блюдо',2=>'2 блюда',4=>'4 блюда · 2 × 2',6=>'6 блюд · 2 × 3',8=>'8 блюд · 2 × 4',9=>'9 блюд · 3 × 3',12=>'12 блюд · 3 × 4'] as $layoutValue=>$layoutLabel)
        <option value="{{ $layoutValue }}" @selected((int) old('screen_layout', $config['layout'] ?? 0) === $layoutValue)>{{ $layoutLabel }}</option>
       @endforeach
      </select>
     </label>
    </div>
    <p class="studio-note">Эти параметры сохраняют прежние настройки TV2 и применяются вместе с выбранной темой оформления.</p>
    @endif
    <h2>Сетка и карточки</h2>
    <div class="studio-controls">
     @foreach(['grid_columns'=>'Колонки разделов (0 — авто)','card_gap'=>'Интервал, px','card_padding'=>'Отступ карточки, px','card_radius'=>'Скругление, px','card_opacity'=>'Прозрачность, %','image_size'=>'Размер фото, %'] as $key=>$label)
      <label>{{ $label }}<input type="number" name="design[{{ $key }}]" data-design="{{ $key }}" value="{{ $d[$key] }}" min="{{ $key==='grid_columns'?0:($key==='card_opacity'?20:0) }}" max="{{ $key==='grid_columns'?4:($key==='card_opacity'?100:($key==='image_size'?45:40)) }}"></label>
     @endforeach
     <label>Строки
      <select id="dish-rows">
       <option value="0" @selected($dishRowsValue === 0)>Авто</option>
       @for($rows = 1; $rows <= 6; $rows++)
        <option value="{{ $rows }}" @selected($dishRowsValue === $rows)>{{ $rows }}</option>
       @endfor
      </select>
     </label>
     <label>Столбцы
      <select id="dish-columns">
       <option value="0" @selected($dishColumnsValue === 0)>Авто</option>
       @for($columns = 1; $columns <= 12; $columns++)
        <option value="{{ $columns }}" @selected($dishColumnsValue === $columns)>{{ $columns }}</option>
       @endfor
      </select>
     </label>
     <label class="studio-field-wide">Всего товаров на странице
      <output id="dish-total-count" class="studio-note" aria-live="polite">{{ $dishTotalValue > 0 ? $dishTotalValue : 'Авто' }}</output>
     </label>
     <input type="hidden" name="design[dish_columns]" data-design="dish_columns" value="{{ $dishColumnsValue }}">
     <input type="hidden" name="design[dish_rows]" data-design="dish_rows" value="{{ $dishRowsValue }}">
    </div>
    <p class="studio-note">Укажите количество строк и столбцов. Общее количество товаров рассчитывается автоматически. В режиме «Авто» сетка подбирается по оформлению экрана; остальные товары автоматически переходят на следующие страницы.</p>
    <h2 style="margin-top:16px">Типографика</h2>
    <div class="studio-controls">
     <label>Шрифт<select name="design[font_family]" data-design="font_family">@foreach(['inter'=>'Inter','arial'=>'Arial','georgia'=>'Georgia','verdana'=>'Verdana'] as $k=>$v)<option value="{{ $k }}" @selected($d['font_family']===$k)>{{ $v }}</option>@endforeach</select></label>
     @foreach(['title_size'=>'Заголовок','section_size'=>'Раздел','item_size'=>'Блюдо','description_size'=>'Описание','weight_size'=>'Вес','price_size'=>'Цена','font_weight'=>'Жирность','line_height'=>'Интервал строк'] as $key=>$label)
      <label>{{ $label }}<input type="number" name="design[{{ $key }}]" data-design="{{ $key }}" value="{{ $d[$key] }}" step="{{ $key==='line_height'?'.1':'1' }}"></label>
     @endforeach
    </div>
    <h2 style="margin-top:16px">Цвета</h2>
    <div class="studio-controls">
     @foreach(['background_color'=>'Фон','title_color'=>'Заголовок','section_color'=>'Разделы','item_color'=>'Блюда','description_color'=>'Описание','weight_color'=>'Вес','price_color'=>'Цена','card_color'=>'Карточки'] as $key=>$label)
      <label>{{ $label }}<input type="color" name="design[{{ $key }}]" data-design="{{ $key }}" value="{{ $d[$key] }}"></label>
     @endforeach
    </div>
   </aside>
  </div>
 </form>
 <p class="studio-note" id="studio-status" aria-live="polite"></p>
</div>
<script>
(() => {
 const themes=@json($themes);
 const form=document.getElementById('studio-form'), canvas=document.getElementById('studio-canvas'), grid=document.getElementById('preview-grid');
 const fields=[...form.querySelectorAll('[data-design]')], themeInput=document.getElementById('studio-theme');
 const colorKeys=['background_color','title_color','section_color','item_color','description_color','weight_color','price_color','card_color'];
 function update(){
  const v=Object.fromEntries(fields.map(f=>[f.dataset.design,f.value]));
  canvas.style.setProperty('--bg',v.background_color);canvas.style.setProperty('--title',v.title_color);
  canvas.style.setProperty('--item',v.item_color);canvas.style.setProperty('--desc',v.description_color);
  canvas.style.setProperty('--price',v.price_color);canvas.style.setProperty('--card',v.card_color);
  canvas.style.setProperty('--gap',(v.card_gap||12)+'px');canvas.style.setProperty('--pad',(v.card_padding||10)+'px');
  canvas.style.setProperty('--radius',(v.card_radius||12)+'px');canvas.style.setProperty('--opacity',v.card_opacity||82);
  canvas.style.setProperty('--title-size',(v.title_size||72)+'px');
  const cols=Number(v.grid_columns)||2;grid.style.setProperty('--cols',cols);
  const dishCols=Math.max(1,Number(v.dish_columns)||3);
  const dishRows=Math.max(1,Number(v.dish_rows)||2);
  grid.style.gridTemplateColumns='repeat('+dishCols+',minmax(0,1fr))';
  grid.style.gridTemplateRows='repeat('+dishRows+',minmax(0,1fr))';
  grid.querySelectorAll('.studio-preview-card').forEach((card,index)=>{
   card.hidden=index>=dishCols*dishRows;
   card.querySelector('strong').style.color=v.item_color;
   card.querySelector('span').style.color=v.description_color;
   card.querySelector('small').style.color=v.price_color;
  });
  document.getElementById('preview-title').style.color=v.title_color;
  document.getElementById('preview-title').textContent=form.querySelector('[name="screen_name"]').value;
  const frame=document.getElementById('studio-live-frame');
  try {
   const doc=frame.contentDocument;
   if(doc && doc.documentElement){
    let liveStyle=doc.getElementById('studio-live-overrides');
    if(!liveStyle){liveStyle=doc.createElement('style');liveStyle.id='studio-live-overrides';doc.head.appendChild(liveStyle);}
    const family={inter:'Inter,Arial,sans-serif',arial:'Arial,Helvetica,sans-serif',georgia:'Georgia,serif',verdana:'Verdana,sans-serif'}[v.font_family]||'Arial,sans-serif';
    const px=(key,fallback)=>Math.max(0,Number(v[key]||fallback))+'px';
    const rules=[
     'body{font-family:'+family+'!important;background-color:'+v.background_color+'!important}',
     '.tv1-title,.tv2-screen-title,.tv3-header,.tv5-title,.tv6-title,.tv7-title,.tv8-title,.tv-number{color:'+v.title_color+'!important;font-family:'+family+'!important;font-size:'+px('title_size',52)+'!important;font-weight:'+v.font_weight+'!important;line-height:'+v.line_height+'!important}',
     '.tv1-section-title,.section-title,.tv-section-title,.tv5-section-title,.tv6-section-title,.tv7-section-title,.tv8-section-title{color:'+v.section_color+'!important;font-size:'+px('section_size',30)+'!important;font-family:'+family+'!important}',
     '.tv1-name,.item-name,.tv-item-name,.tv5-name,.tv6-name,.tv7-name,.tv8-name,.tv-shawarma-name,.tv5-option-label{color:'+v.item_color+'!important;font-size:'+px('item_size',27)+'!important;font-family:'+family+'!important}',
     '.tv1-description,.item-description,.tv-item-description,.tv-shawarma-description,.tv5-description,.tv6-description,.tv7-description,.tv8-description{color:'+v.description_color+'!important;font-size:'+px('description_size',18)+'!important}',
     '.tv1-weight,.item-weight,.item-inline-weight,.tv-item-weight,.tv-shawarma-weight,.tv6-weight,.tv7-weight,.tv8-weight,.tv5-option-weight{color:'+v.weight_color+'!important;font-size:'+px('weight_size',20)+'!important}',
     '.tv1-price,.item-price,.item-inline-price,.tv-item-price,.tv-shawarma-price,.tv5-option-price,.tv6-price,.tv7-price,.tv8-price{color:'+v.price_color+'!important;font-size:'+px('price_size',34)+'!important;font-weight:'+v.font_weight+'!important}',
     '.tv1-card,.menu-card,.tv-item,.tv-shawarma-row,.tv5-card,.tv6-card,.tv7-card,.tv8-card,.tv2-item{border-radius:'+px('card_radius',14)+'!important;padding:'+px('card_padding',12)+'!important;background:color-mix(in srgb,'+v.card_color+' '+Math.max(30,Math.min(100,Number(v.card_opacity||82)))+'%,transparent)!important}',
     '.tv1-columns,.menu-columns,.tv-sections,.tv5-grid,.tv6-grid,.tv7-grid,.tv8-grid{gap:'+px('card_gap',12)+'!important}'
    ];
    const gridColumns=Number(v.grid_columns||0);
    if(gridColumns>0)rules.push('.tv1-columns,.menu-columns,.tv-sections,.tv5-grid,.tv6-grid,.tv7-grid,.tv8-grid{grid-template-columns:repeat('+gridColumns+',minmax(0,1fr))!important}');
    const dishColumns=Number(v.dish_columns||0);
    const dishRows=Number(v.dish_rows||0);
    const dishGridSelector={1:'.tv1-grid',2:'.section-items.tv-layout-grid',3:'.section-items',4:'.tv-items',5:'.tv5-grid',6:'.tv6-grid',7:'.tv7-grid',8:'.tv8-grid'}[{{ (int) $screen }}];
    if(dishGridSelector && (dishColumns>0 || dishRows>0)){
     const gridRules=['display:grid!important','align-content:stretch!important','grid-auto-rows:minmax(0,1fr)!important'];
     if(dishColumns>0)gridRules.push('grid-template-columns:repeat('+dishColumns+',minmax(0,1fr))!important');
     if(dishRows>0 || dishColumns>0)gridRules.push('grid-template-rows:repeat('+(dishRows||3)+',minmax(0,1fr))!important');
     rules.push(dishGridSelector+'{'+gridRules.join(';')+'}');
    }
    liveStyle.textContent=rules.join('\n');
   }
  } catch(error) {}
  document.querySelectorAll('.studio-theme').forEach(b=>b.classList.toggle('active',b.dataset.theme===themeInput.value));
 }
 const dishRowsSelect=document.getElementById('dish-rows');
 const dishColumnsSelect=document.getElementById('dish-columns');
 const dishColumnsField=form.querySelector('[name="design[dish_columns]"]');
 const dishRowsField=form.querySelector('[name="design[dish_rows]"]');
 const dishTotalOutput=document.getElementById('dish-total-count');
 const syncDishGrid=changed=>{
  let rows=Number(dishRowsSelect.value);
  let columns=Number(dishColumnsSelect.value);
  if(changed && rows>0 && columns===0 && changed==='rows') columns=3;
  if(changed && columns>0 && rows===0 && changed==='columns') rows=2;
  if(rows===0 || columns===0){rows=0;columns=0;}
  dishRowsSelect.value=String(rows);
  dishColumnsSelect.value=String(columns);
  dishRowsField.value=String(rows);
  dishColumnsField.value=String(columns);
  dishTotalOutput.textContent=rows>0 && columns>0 ? String(rows*columns) : 'Авто';
  update();
 };
 dishRowsSelect.addEventListener('change',()=>syncDishGrid('rows'));
 dishColumnsSelect.addEventListener('change',()=>syncDishGrid('columns'));
 syncDishGrid();
 fields.forEach(f=>f.addEventListener('input',update));
 document.getElementById('studio-live-frame').addEventListener('load',update);
 form.querySelector('[name="screen_name"]').addEventListener('input',update);
 document.querySelectorAll('.studio-theme').forEach(btn=>btn.addEventListener('click',()=>{
  themeInput.value=btn.dataset.theme;
  Object.entries(themes[btn.dataset.theme].colors).forEach(([key,value])=>{const f=fields.find(x=>x.dataset.design===key);if(f)f.value=value;});
  update();
 }));
 document.getElementById('studio-export').addEventListener('click',()=>{
  const data={format:'daodes-tv-theme',version:1,theme:themeInput.value,design:Object.fromEntries(fields.map(f=>[f.dataset.design,f.value]))};
  const blob=new Blob([JSON.stringify(data,null,2)],{type:'application/json'}),url=URL.createObjectURL(blob),a=document.createElement('a');
  a.href=url;a.download='daodes-tv-theme-'+themeInput.value+'.json';a.click();URL.revokeObjectURL(url);
 });
 document.getElementById('studio-import-trigger').addEventListener('click',()=>document.getElementById('studio-import-file').click());
 document.getElementById('studio-import-file').addEventListener('change',async e=>{
  const file=e.target.files[0];if(!file)return;
  try{const data=JSON.parse(await file.text());if(data.format!=='daodes-tv-theme'||!data.design)throw new Error('Неверный формат темы');
   if(data.theme&&themes[data.theme])themeInput.value=data.theme;
   Object.entries(data.design).forEach(([key,value])=>{const f=fields.find(x=>x.dataset.design===key);if(f&&typeof value==='string'&&f.type==='color'&&/^#[0-9a-f]{6}$/i.test(value))f.value=value;else if(f&&f.type!=='color')f.value=value;});
   update();document.getElementById('studio-status').textContent='Тема импортирована. Нажмите «Сохранить экран».';
  }catch(err){document.getElementById('studio-status').textContent='Ошибка импорта: '+err.message;}
  e.target.value='';
 });
 update();
})();
</script>
@endsection
