@php
    $tvHeaderScreen = (int) ($tvHeaderScreen ?? 0);
@endphp

/* Общая геометрия шапки ТВ1–ТВ8. Индивидуальные темы и композиции экранов сохраняются. */
@if ($tvHeaderScreen === 1)
.tv1-header { display:flex; align-items:center; justify-content:space-between; gap:clamp(12px,2vw,32px); width:100%; min-width:0; min-height:clamp(88px,13vh,150px); margin-bottom:clamp(10px,1vw,18px); padding:0 clamp(8px,1vw,18px); border:0 !important; }
.tv1-logo { flex:0 1 auto; width:auto; height:90%; max-width:32%; max-height:clamp(70px,11vh,132px); object-fit:contain; object-position:left center; }
.tv1-heading { flex:1 1 0; min-width:0; margin-left:auto; text-align:right; }
.tv1-title { max-width:100%; margin:0; font-size:clamp(26px,3.2vw,58px); line-height:1.02; overflow-wrap:anywhere; }
@elseif ($tvHeaderScreen === 2)
.tv2-header { display:flex; align-items:center; justify-content:space-between; gap:clamp(12px,2vw,32px); width:100%; min-width:0; min-height:clamp(88px,13vh,150px); margin-bottom:clamp(10px,1vw,18px); padding:0 clamp(8px,1vw,18px); border:0 !important; }
.tv2-logo { flex:0 1 auto; width:auto; height:90%; max-width:32%; max-height:clamp(70px,11vh,132px); object-fit:contain; object-position:left center; }
.tv2-screen-title { flex:1 1 0; min-width:0; max-width:100%; margin:0 0 0 auto; font-size:clamp(26px,3.2vw,58px); line-height:1.02; overflow-wrap:anywhere; text-align:right; }
@elseif ($tvHeaderScreen === 3)
.tv3-header { display:flex; align-items:center; justify-content:space-between; gap:clamp(12px,2vw,32px); width:100%; min-width:0; min-height:clamp(88px,13vh,150px); margin-bottom:clamp(10px,1vw,18px); padding:0 clamp(8px,1vw,18px); border:0 !important; }
.tv3-logo { flex:0 1 auto; width:auto; height:90%; max-width:32%; max-height:clamp(70px,11vh,132px); object-fit:contain; object-position:left center; }
.tv3-heading { flex:1 1 0; min-width:0; margin-left:auto; text-align:right; }
.tv3-title { max-width:100%; margin:0; font-size:clamp(26px,3.2vw,58px); line-height:1.02; overflow-wrap:anywhere; }
@elseif ($tvHeaderScreen === 4)
.tv-screen--4 .tv-page { display:flex; flex-direction:column; height:100vh; min-height:600px; overflow:hidden; }
.tv4-header { display:flex; flex:0 0 auto; align-items:center; justify-content:space-between; gap:clamp(12px,2vw,32px); width:100%; min-width:0; min-height:clamp(88px,13vh,150px); margin:0 auto clamp(10px,1vw,18px); padding:0 clamp(8px,1vw,18px); max-width:1900px; border:0 !important; }
.tv4-logo { flex:0 1 auto; width:auto; height:90%; max-width:32%; max-height:clamp(70px,11vh,132px); object-fit:contain; object-position:left center; }
.tv4-heading { flex:1 1 0; min-width:0; margin-left:auto; text-align:right; }
.tv4-title { max-width:100%; margin:0; color:#f5d58a; font-size:clamp(26px,3.2vw,58px); line-height:1.02; font-weight:900; text-align:right; overflow-wrap:anywhere; text-shadow:0 2px 8px rgba(0,0,0,.35); }
.tv-screen--4 .tv-sections { flex:1 1 auto; min-height:0; align-content:stretch; }
@else
.tv{{$tvHeaderScreen}}-header { display:flex; align-items:center; justify-content:space-between; gap:clamp(12px,2vw,32px); width:100%; height:100%; min-width:0; min-height:0; margin:0; padding:0 clamp(8px,1vw,18px); border:0 !important; }
.tv{{$tvHeaderScreen}}-logo { flex:0 1 auto; width:auto; height:90%; max-width:32%; max-height:90%; object-fit:contain; object-position:left center; }
.tv{{$tvHeaderScreen}}-heading { flex:1 1 0; min-width:0; margin-left:auto; text-align:right; }
.tv{{$tvHeaderScreen}}-title { max-width:100%; margin:0; font-size:clamp(26px,3.2vw,58px); line-height:1.02; overflow-wrap:anywhere; }
@endif

@media (max-width:760px) {
    .tv1-header,.tv2-header,.tv3-header,.tv4-header,.tv5-header,.tv6-header,.tv7-header,.tv8-header {
        min-height:clamp(76px,12vh,96px);
        gap:8px;
    }
    .tv1-logo,.tv2-logo,.tv3-logo,.tv4-logo,.tv5-logo,.tv6-logo,.tv7-logo,.tv8-logo {
        max-width:30%;
        max-height:85%;
    }
    .tv1-title,.tv2-screen-title,.tv3-title,.tv4-title,.tv5-title,.tv6-title,.tv7-title,.tv8-title {
        font-size:clamp(20px,5vw,36px);
    }
}
