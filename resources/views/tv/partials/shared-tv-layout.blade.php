<style>
/* Shared TV design contract: consistent brand header, category labels and dish cards.
   Individual screens keep their own menu logic, colors and category-specific details. */
.tv1-header,.tv2-header,.tv3-header,.tv5-header,.tv6-header,.tv7-header,.tv8-header,.tv-heading {
    display:flex !important;
    align-items:center !important;
    justify-content:space-between !important;
    gap:clamp(12px,2vw,36px) !important;
    padding-inline:clamp(8px,1vw,18px) !important;
    border-bottom:0 !important;
}
.tv-heading {
    width:100%;
    max-width:1900px;
    margin:0 auto clamp(8px,1vh,16px) !important;
    padding:0 clamp(8px,1vw,18px) !important;
    border:0 !important;
    border-radius:0 !important;
    background:transparent !important;
    box-shadow:none !important;
}
.tv-brand { display:none !important; }
.tv1-header,.tv2-header,.tv3-header,.tv-heading {
    flex:0 0 clamp(82px,15vh,150px) !important;
    min-height:clamp(82px,15vh,150px) !important;
    max-height:150px;
    margin-bottom:clamp(8px,1vh,16px) !important;
}
.tv5-header,.tv6-header,.tv7-header,.tv8-header {
    grid-column:1 / -1 !important;
    grid-row:1 !important;
    width:100%;
    height:100% !important;
    min-height:0 !important;
    max-height:none;
    margin:0 !important;
}
.tv-logo,.tv1-logo,.tv2-logo,.tv3-logo,.tv5-logo,.tv6-logo,.tv7-logo,.tv8-logo {
    display:block;
    flex:0 1 auto;
    width:clamp(125px,18vw,280px) !important;
    max-width:34% !important;
    height:auto !important;
    max-height:12vh !important;
    object-fit:contain !important;
    object-position:left center !important;
}
.tv1-heading,.tv2-heading,.tv3-heading,.tv5-heading,.tv6-heading,.tv7-heading,.tv8-heading {
    min-width:0;
    margin-left:auto;
    text-align:right;
}
.tv-number,.tv1-title,.tv2-screen-title,.tv3-title,.tv5-title,.tv6-title,.tv7-title,.tv8-title {
    margin:0 !important;
    color:#8d6038 !important;
    padding:0 !important;
    border:0 !important;
    border-radius:0 !important;
    background:transparent !important;
    font-size:clamp(27px,3.1vw,58px) !important;
    font-weight:950 !important;
    line-height:1.04 !important;
    letter-spacing:-.025em !important;
    text-align:right !important;
    overflow-wrap:anywhere;
    text-shadow:0 2px 5px rgba(42,27,9,.16) !important;
}

/* TV5–TV8 share one predictable 16:9 section/card grid.
   A single category gets two card columns; two categories get one column each. */
.tv5-section,.tv6-section,.tv7-section,.tv8-section {
    display:flex !important;
    flex-direction:column !important;
    min-width:0 !important;
    min-height:0 !important;
    margin:0 !important;
    overflow:hidden;
}
.tv5-section:only-of-type,.tv6-section:only-of-type,.tv7-section:only-of-type,.tv8-section:only-of-type {
    grid-column:1 / -1 !important;
    grid-row:2 / span 3 !important;
}
.tv5-section:not(:only-of-type),.tv6-section:not(:only-of-type),.tv7-section:not(:only-of-type),.tv8-section:not(:only-of-type) {
    grid-column:auto !important;
    grid-row:2 / span 3 !important;
}
.tv5-section-title,.tv6-section-title,.tv7-section-title,.tv8-section-title {
    display:flex !important;
    flex:0 0 auto;
    align-items:center;
    gap:12px;
    min-width:0;
    margin:0 0 clamp(6px,.65vw,12px) !important;
    padding:0 4px clamp(5px,.5vw,9px) !important;
    border-bottom:1px solid rgba(196,154,108,.42);
    color:#765236 !important;
    font-size:clamp(16px,1.35vw,25px) !important;
    font-weight:900 !important;
    line-height:1.1 !important;
    letter-spacing:.035em;
    text-transform:uppercase;
    text-shadow:none !important;
}
.tv5-grid,.tv6-grid,.tv7-grid,.tv8-grid {
    display:grid !important;
    flex:1 1 auto;
    min-width:0 !important;
    min-height:0 !important;
    grid-template-columns:repeat(2,minmax(0,1fr));
    grid-template-rows:repeat(3,minmax(0,1fr));
    grid-auto-rows:minmax(0,1fr);
    gap:clamp(7px,.8vw,14px) !important;
    overflow:hidden;
}
.tv5-section:not(:only-of-type) .tv5-grid,
.tv6-section:not(:only-of-type) .tv6-grid,
.tv7-section:not(:only-of-type) .tv7-grid,
.tv8-section:not(:only-of-type) .tv8-grid {
    grid-template-columns:minmax(0,1fr) !important;
}
.tv5-card,.tv6-card,.tv7-card,.tv8-card {
    width:100%;
    height:100% !important;
    min-width:0 !important;
    min-height:0 !important;
    grid-template-columns:minmax(82px,29%) minmax(0,1fr) minmax(96px,20%) !important;
    border-radius:clamp(10px,1vw,18px) !important;
}
.tv5-photo,.tv6-photo,.tv7-photo,.tv8-photo {
    width:auto !important;
    height:calc(100cqh - 10px) !important;
    max-width:calc(100% - 5px) !important;
    max-height:none !important;
    aspect-ratio:1 / 1;
    margin:0 0 0 5px !important;
    justify-self:start;
    align-self:center;
    overflow:hidden;
}
.tv5-photo img,.tv6-photo img,.tv7-photo img,.tv8-photo img {
    display:block;
    width:100%;
    height:100%;
    min-width:0;
    min-height:0;
    object-fit:cover;
}
.tv5-content,.tv6-content,.tv7-content,.tv8-content { display:contents !important; }
.tv5-content > div:first-child,.tv6-content > div:first-child,.tv7-content > div:first-child,.tv8-content > div:first-child {
    grid-column:2;
    grid-row:1;
    min-width:0;
    align-self:stretch;
    padding:clamp(7px,.8vw,14px) clamp(7px,.7vw,12px) !important;
}
.tv5-options,.tv6-variants,.tv7-variants,.tv8-variants {
    grid-column:3;
    grid-row:1;
    min-width:0;
    align-self:stretch;
    display:flex;
    flex-direction:column;
    justify-content:center;
    gap:clamp(3px,.35vw,6px);
    padding:clamp(5px,.55vw,10px) !important;
}
.tv5-name,.tv6-name,.tv7-name,.tv8-name {
    color:#38332d !important;
    font-size:clamp(13px,1.35vw,24px) !important;
    line-height:1.12 !important;
    overflow-wrap:anywhere;
}
.tv5-description,.tv6-description,.tv7-description,.tv8-description {
    color:#71695f !important;
    font-size:clamp(10px,.82vw,15px) !important;
    line-height:1.25 !important;
}
.tv5-option-variant,.tv6-meta,.tv7-meta,.tv8-meta {
    min-width:0;
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    gap:2px;
    margin:0 !important;
    padding:3px 2px !important;
    border:0 !important;
    border-radius:0 !important;
    background:transparent !important;
}
.tv5-option-weight,.tv6-weight,.tv7-weight,.tv8-weight {
    color:#71695f !important;
    font-size:clamp(10px,.78vw,14px) !important;
    line-height:1.15;
    white-space:normal;
    text-align:center;
}
.tv5-option-price,.tv6-price,.tv7-price,.tv8-price {
    color:#9b5e2e !important;
    font-size:clamp(15px,1.4vw,25px) !important;
    font-weight:950 !important;
    line-height:1.05;
    white-space:nowrap;
}
@media (max-width:620px) {
    .tv5-page,.tv6-page,.tv7-page,.tv8-page {
        height:auto !important;
        max-height:none !important;
        min-height:100vh;
        display:flex !important;
        flex-direction:column !important;
        overflow:visible !important;
    }
    .tv5-header,.tv6-header,.tv7-header,.tv8-header { min-height:82px !important; }
    .tv5-section,.tv6-section,.tv7-section,.tv8-section {
        display:flex !important;
        flex-direction:column !important;
        min-height:60vh !important;
        overflow:visible !important;
    }
    .tv5-section:only-of-type,.tv6-section:only-of-type,.tv7-section:only-of-type,.tv8-section:only-of-type,
    .tv5-section:not(:only-of-type),.tv6-section:not(:only-of-type),.tv7-section:not(:only-of-type),.tv8-section:not(:only-of-type) {
        grid-column:auto !important;
        grid-row:auto !important;
    }
    .tv5-grid,.tv6-grid,.tv7-grid,.tv8-grid {
        display:grid !important;
        grid-template-columns:minmax(0,1fr) !important;
        grid-template-rows:none !important;
        grid-auto-rows:minmax(150px,auto) !important;
        overflow:visible !important;
    }
    .tv5-card,.tv6-card,.tv7-card,.tv8-card { min-height:150px !important; }
    .tv5-photo,.tv6-photo,.tv7-photo,.tv8-photo {
        width:min(100%,150px) !important;
        height:auto !important;
        aspect-ratio:1 / 1;
        margin:5px !important;
    }
}
</style>