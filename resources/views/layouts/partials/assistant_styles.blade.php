{{-- PosInnova: the look shared by "Add a product", "Record a purchase" and "Receive a payment" in the activity bubble (included once by activity_widget). --}}
<style>
    .pi-pa-open { display: flex; align-items: center; gap: 8px; margin: 6px 12px 2px; padding: 9px 12px; border-radius: 12px; border: 1px solid #99f6e4;
        background: #f0fdfa; color: #115e59; font-weight: 700; font-size: 13.5px; cursor: pointer; text-align: left; width: calc(100% - 24px); }
    .pi-pa-open i.fa-chevron-right { margin-left: auto; font-size: 11px; }
    .pi-act-panel.pi-ai-on .pi-pa-open { display: none !important; }
    .pi-pa-open + .pi-pa-open { margin-top: 4px; }
    .pi-pa-view { display: flex; flex-direction: column; min-height: 0; flex: 1; }
    .pi-pa-view[hidden] { display: none !important; }
    .pi-act-panel.pi-pa-on .pi-act-list, .pi-act-panel.pi-pa-on .pi-act-rep, .pi-act-panel.pi-pa-on .pi-act-foot,
    .pi-act-panel.pi-pa-on .pi-ai-open, .pi-act-panel.pi-pa-on .pi-pa-open, .pi-act-panel.pi-pa-on .pi-ai-view,
    .pi-act-panel.pi-pb-on .pi-act-list, .pi-act-panel.pi-pb-on .pi-act-rep, .pi-act-panel.pi-pb-on .pi-act-foot,
    .pi-act-panel.pi-pb-on .pi-ai-open, .pi-act-panel.pi-pb-on .pi-pa-open, .pi-act-panel.pi-pb-on .pi-ai-view,
    .pi-act-panel.pi-rp-on .pi-act-list, .pi-act-panel.pi-rp-on .pi-act-rep, .pi-act-panel.pi-rp-on .pi-act-foot,
    .pi-act-panel.pi-rp-on .pi-ai-open, .pi-act-panel.pi-rp-on .pi-pa-open, .pi-act-panel.pi-rp-on .pi-ai-view { display: none !important; }
    .pi-act-panel.pi-pa-on, .pi-act-panel.pi-pb-on, .pi-act-panel.pi-rp-on { width: 420px; height: min(86vh, 760px); max-height: 86vh; }
    /* any helper open (pi-flow-on, set by each one with its own pi-xx-on): the activity list, the chat and the tiles hidden */
    .pi-act-panel.pi-flow-on .pi-act-list, .pi-act-panel.pi-flow-on .pi-act-rep, .pi-act-panel.pi-flow-on .pi-act-foot,
    .pi-act-panel.pi-flow-on .pi-ai-open, .pi-act-panel.pi-flow-on .pi-pa-open, .pi-act-panel.pi-flow-on .pi-ai-view,
    .pi-act-panel.pi-flow-on .pi-qa, .pi-act-panel.pi-ai-on .pi-qa,
    .pi-act-panel.pi-flow-on .pi-qa-tog, .pi-act-panel.pi-ai-on .pi-qa-tog { display: none !important; }
    /* the bar that folds / unfolds the tiles (folded by default) */
    .pi-qa[hidden] { display: none !important; }
    .pi-qa-tog { display: flex; align-items: center; gap: 8px; margin: 6px 12px 2px; padding: 8px 12px; width: calc(100% - 24px); min-height: 40px;
        border-radius: 12px; border: 1px solid #99f6e4; background: #f0fdfa; color: #115e59; font-weight: 700; font-size: 13px; cursor: pointer; text-align: left; }
    .pi-qa-tog .pi-qa-chev { margin-left: auto; font-size: 11px; transition: transform .15s; }
    .pi-qa-tog[aria-expanded="true"] .pi-qa-chev { transform: rotate(180deg); }
    .pi-act-panel.pi-flow-on { width: 420px; height: min(86vh, 760px); max-height: 86vh; }
    /* the helpers' buttons as tiles, two per row */
    .pi-qa { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; margin: 6px 12px 2px; }
    .pi-qa .pi-pa-open { width: auto; margin: 0; padding: 8px 10px; min-height: 46px; font-size: 12.5px; line-height: 1.25; }
    .pi-qa .pi-pa-open i:first-child { width: 18px; text-align: center; flex: none; }
    .pi-qa .pi-pa-open i.fa-chevron-right { display: none; }
    .pi-pa-top { padding: 2px 14px 8px; }
    .pi-pa-bar { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
    .pi-pa-back0 { border: 0; background: transparent; color: #0f766e; font-weight: 700; font-size: 12.5px; cursor: pointer; padding: 6px 2px; min-height: 32px; }
    .pi-pa-stepname { font-size: 12px; color: #475467; text-align: right; }
    .pi-pa-prog { display: flex; gap: 4px; margin-top: 6px; }
    .pi-pa-prog i { flex: 1; height: 4px; border-radius: 2px; background: #d0d5dd; }
    .pi-pa-prog i.on { background: #0f766e; }
    .pi-pa-body { flex: 1; overflow-y: auto; padding: 4px 14px 12px; -webkit-overflow-scrolling: touch; display: flex; flex-direction: column; gap: 10px; }
    .pi-pa-bot { align-self: flex-start; max-width: 94%; background: #f2f4f7; color: #101828; border-radius: 4px 14px 14px 14px; padding: 9px 12px; font-size: 13.5px; line-height: 1.45; }
    .pi-pa-bot.ans { background: #eef4ff; }
    .pi-pa-card { background: #fff; border: 1px solid #e4e7ec; border-radius: 12px; padding: 12px; display: flex; flex-direction: column; gap: 10px; }
    .pi-pa-f { display: flex; flex-direction: column; gap: 4px; }
    .pi-pa-f > label, .pi-pa-lbl { font-size: 12px; font-weight: 700; color: #344054; margin: 0; }
    .pi-pa-in, .pi-pa-sel, .pi-pa-ta { width: 100%; box-sizing: border-box; min-height: 44px; border: 1px solid #d0d5dd; border-radius: 10px; padding: 8px 11px; font-size: 15px; color: #101828; background: #fff; }
    .pi-pa-ta { min-height: 110px; resize: vertical; font-size: 14px; line-height: 1.4; }
    .pi-pa-in:focus, .pi-pa-sel:focus, .pi-pa-ta:focus { outline: 2px solid #0f766e; outline-offset: 0; border-color: #0f766e; }
    .pi-pa-in.bad { border-color: #d92d20; }
    .pi-pa-row { display: flex; gap: 8px; align-items: flex-end; }
    .pi-pa-row > * { flex: 1; min-width: 0; }
    .pi-pa-row > .pi-pa-narrow { flex: 0 0 38%; }
    .pi-pa-chips { display: flex; flex-wrap: wrap; gap: 8px; }
    .pi-pa-chip { min-height: 44px; padding: 6px 14px; border-radius: 22px; border: 1px solid #d0d5dd; background: #fff; color: #101828; font-size: 13.5px; cursor: pointer; }
    .pi-pa-chip[aria-pressed="true"] { background: #0f766e; border-color: #0f766e; color: #fff; }
    .pi-pa-why { display: flex; gap: 8px; background: #f0fdfa; border: 1px solid #99f6e4; border-radius: 10px; padding: 9px 11px; font-size: 12.5px; line-height: 1.45; color: #134e4a; }
    .pi-pa-why i { margin-top: 2px; color: #0f766e; }
    .pi-pa-warn { background: #fffaeb; border: 1px solid #fedf89; border-radius: 10px; padding: 9px 11px; font-size: 13px; line-height: 1.45; color: #7a2e0e; }
    .pi-pa-warn ul, .pi-pa-err ul { margin: 4px 0 0; padding-left: 18px; }
    .pi-pa-err { background: #fef3f2; border: 1px solid #fecdca; border-radius: 10px; padding: 9px 11px; font-size: 13px; line-height: 1.45; color: #912018; }
    .pi-pa-err button { border: 0; background: transparent; color: #912018; text-decoration: underline; font-weight: 700; cursor: pointer; padding: 0 4px; }
    .pi-pa-ok { font-size: 13px; color: #067647; font-weight: 600; }
    .pi-pa-found { display: flex; flex-direction: column; gap: 6px; }
    .pi-pa-found b { font-size: 12px; color: #475467; }
    .pi-pa-hit { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 8px 10px; border: 1px solid #fedf89; background: #fffcf5; border-radius: 10px; font-size: 13px; }
    .pi-pa-hit small { display: block; color: #475467; font-size: 12px; }
    .pi-pa-hit a { font-weight: 700; white-space: nowrap; color: #0f766e !important; }
    .pi-pa-pack { border: 1px dashed #d0d5dd; border-radius: 10px; padding: 8px; display: flex; flex-direction: column; gap: 6px; }
    .pi-pa-x { border: 0; background: transparent; color: #b42318; font-size: 12.5px; font-weight: 600; cursor: pointer; align-self: flex-end; padding: 4px; min-height: 32px; }
    .pi-pa-link { border: 0; background: transparent; color: #0f766e; font-weight: 700; font-size: 13.5px; cursor: pointer; padding: 6px 0; min-height: 40px; text-align: left; }
    .pi-pa-check { display: flex; gap: 10px; align-items: flex-start; font-size: 14px; line-height: 1.4; padding: 4px 2px; }
    .pi-pa-check input { width: 22px; height: 22px; margin: 0; flex: none; }
    .pi-pa-sec { background: #fff; border: 1px solid #e4e7ec; border-radius: 12px; padding: 10px 12px; }
    .pi-pa-sec h4 { display: flex; justify-content: space-between; align-items: center; margin: 0 0 4px; font-size: 11.5px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: #344054; }
    .pi-pa-sec h4 button { border: 0; background: transparent; color: #0f766e; font-size: 12.5px; font-weight: 700; text-transform: none; letter-spacing: 0; cursor: pointer; min-height: 32px; }
    .pi-pa-kv { display: flex; justify-content: space-between; gap: 12px; font-size: 13.5px; padding: 3px 0; }
    .pi-pa-kv span { color: #475467; }
    .pi-pa-kv b { text-align: right; }
    .pi-pa-till { background: #f0fdfa; border: 1px solid #99f6e4; border-radius: 12px; padding: 10px 12px; font-size: 13px; line-height: 1.5; color: #134e4a; }
    .pi-pa-nav { display: flex; justify-content: space-between; gap: 8px; padding: 10px 14px; border-top: 1px solid #e4e7ec; }
    .pi-pa-nav[hidden] { display: none; }
    .pi-pa-btn { min-height: 46px; padding: 8px 18px; border-radius: 12px; border: 1px solid #d0d5dd; background: #fff; color: #101828; font-size: 14.5px; font-weight: 700; cursor: pointer; }
    .pi-pa-btn.go { background: #0f766e; border-color: #0f766e; color: #fff; }
    .pi-pa-btn.go:disabled { background: #d0d5dd; border-color: #d0d5dd; color: #475467; cursor: not-allowed; }
    .pi-pa-btn.wide { width: 100%; }
    .pi-pa-ask { display: flex; gap: 6px; padding: 0 14px 10px; }
    .pi-pa-ask[hidden] { display: none; }
    .pi-pa-ask input { flex: 1; min-height: 42px; border: 1px solid #d0d5dd; border-radius: 21px; padding: 0 14px; font-size: 14px; }
    .pi-pa-ask button { min-height: 42px; border: 0; border-radius: 21px; background: #0f766e; color: #fff; padding: 0 14px; font-weight: 700; font-size: 13px; }
    .pi-pa-done { text-align: center; padding: 18px 6px 6px; }
    .pi-pa-done i.fa-check { width: 56px; height: 56px; border-radius: 50%; background: #dcfae6; color: #067647; display: inline-flex; align-items: center; justify-content: center; font-size: 24px; }
    .pi-pa-done h4 { margin: 10px 0 2px; font-size: 18px; font-weight: 800; }
    .pi-pa-done p { margin: 0; color: #475467; font-size: 13.5px; }
    .pi-pa-go { display: flex; align-items: center; min-height: 46px; padding: 0 14px; border-radius: 12px; border: 1px solid #d0d5dd; color: #101828 !important; text-decoration: none !important;
        font-size: 14px; font-weight: 600; background: #fff; cursor: pointer; width: 100%; text-align: left; }
    .pi-pa-photo { display: flex; align-items: center; gap: 10px; }
    .pi-pa-photo img { width: 56px; height: 56px; object-fit: cover; border-radius: 10px; border: 1px solid #e4e7ec; }
    .pi-pa-scan { position: relative; border-radius: 12px; overflow: hidden; background: #000; }
    .pi-pa-scan video { width: 100%; display: block; max-height: 240px; object-fit: cover; }
    .pi-pa-scan p { position: absolute; left: 0; right: 0; bottom: 0; margin: 0; padding: 6px 10px; background: rgba(0, 0, 0, .55); color: #fff; font-size: 12.5px; }
    .pi-pa-dots { display: inline-flex; gap: 4px; } .pi-pa-dots i { width: 6px; height: 6px; border-radius: 50%; background: #98a2b3; animation: piAiDot 1s infinite; }
    .pi-pa-dots i:nth-child(2) { animation-delay: .15s; } .pi-pa-dots i:nth-child(3) { animation-delay: .3s; }
    details.pi-pa-more summary { cursor: pointer; font-size: 13px; font-weight: 700; color: #0f766e; min-height: 36px; display: flex; align-items: center; }
    .pi-pa-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
    /* "Record a purchase" (purchase_assistant) */
    .pi-pb-res { display: flex; flex-direction: column; gap: 6px; }
    .pi-pb-row { display: flex; justify-content: space-between; align-items: center; gap: 8px; width: 100%; min-height: 46px; padding: 8px 11px; border: 1px solid #e4e7ec;
        border-radius: 10px; background: #fff; font-size: 14px; color: #101828; cursor: pointer; text-align: left; }
    .pi-pb-row:hover, .pi-pb-row:focus { border-color: #0f766e; outline: none; }
    .pi-pb-row small { display: block; color: #475467; font-size: 12px; font-weight: 400; }
    .pi-pb-row .pi-pb-owed { color: #b54708; font-size: 12px; white-space: nowrap; }
    .pi-pb-row.add { border-style: dashed; color: #0f766e; font-weight: 700; }
    .pi-pb-chosen { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; }
    .pi-pb-chosen b { font-size: 15px; }
    .pi-pb-chosen small { display: block; color: #475467; font-size: 12.5px; }
    .pi-pb-line { background: #fff; border: 1px solid #e4e7ec; border-radius: 12px; padding: 10px; display: flex; flex-direction: column; gap: 8px; }
    .pi-pb-line.flash { animation: piPbFlash 1.2s ease-out; }
    @keyframes piPbFlash { 0% { background: #ccfbf1; } 100% { background: #fff; } }
    .pi-pb-lhead { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; }
    .pi-pb-lhead b { font-size: 14px; line-height: 1.3; }
    .pi-pb-lhead small { display: block; color: #475467; font-size: 12px; }
    .pi-pb-lsum { font-size: 12.5px; color: #475467; text-align: right; }
    .pi-pa-in.pi-pb-auto { background: #f2f4f7; color: #475467; }
    .pi-pb-total { position: sticky; top: 0; z-index: 1; display: flex; justify-content: space-between; align-items: center; background: #f0fdfa; border: 1px solid #99f6e4;
        border-radius: 10px; padding: 8px 12px; font-size: 14px; color: #134e4a; }
    .pi-pb-total b { font-size: 16px; }
    .pi-pb-big { text-align: center; padding: 6px 0 2px; }
    .pi-pb-big span { display: block; font-size: 12px; color: #475467; }
    .pi-pb-big b { font-size: 24px; color: #101828; }
    .pi-pb-earn { font-size: 12.5px; color: #067647; font-weight: 600; }
    .pi-pb-earn.loss { color: #b42318; }
    .pi-pb-miss { display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap; padding: 8px 10px; border: 1px dashed #fedf89; background: #fffcf5;
        border-radius: 10px; font-size: 13px; }
    .pi-pb-miss .pi-pa-link { min-height: 32px; padding: 2px 4px; font-size: 12.5px; }
    .pi-pb-kv3 { padding: 4px 0; border-bottom: 1px dashed #eaecf0; }
    .pi-pb-kv3:last-child { border-bottom: 0; }
    .pi-pb-kv3 small { display: block; color: #475467; font-size: 12px; }
    .pi-pb-line-sum { background: #f0fdfa; border: 1px solid #99f6e4; border-radius: 12px; padding: 10px 12px; font-size: 13.5px; line-height: 1.5; color: #134e4a; }
    /* the finders' result lists ("Find an invoice", "Find a product") */
    .pi-fi-kinds { gap: 6px; }
    .pi-fi-kinds .pi-pa-chip { min-height: 36px; padding: 4px 12px; font-size: 13px; }
    .pi-fi-head { font-size: 12px; font-weight: 700; color: #475467; text-transform: uppercase; letter-spacing: .03em; margin: 2px 2px -4px; }
    .pi-fi-res { display: flex; flex-direction: column; gap: 6px; }
    .pi-fi-row { display: flex; align-items: center; gap: 10px; width: 100%; text-align: left; background: #fff; border: 1px solid #e4e7ec; border-radius: 12px;
        padding: 10px 12px; cursor: pointer; color: #101828; min-height: 56px; }
    .pi-fi-row:hover, .pi-fi-row:focus { border-color: #0f766e; background: #f0fdfa; outline: none; }
    .pi-fi-main { flex: 1; min-width: 0; }
    .pi-fi-top { display: flex; align-items: baseline; gap: 6px; flex-wrap: wrap; }
    .pi-fi-no { font-weight: 800; font-size: 14.5px; }
    .pi-fi-who { font-size: 13px; color: #344054; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .pi-fi-sub { font-size: 12px; color: #667085; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .pi-fi-side { text-align: right; flex: none; }
    .pi-fi-amt { font-weight: 800; font-size: 13.5px; white-space: nowrap; }
    .pi-fi-tag { display: inline-block; font-size: 11px; font-weight: 700; border-radius: 999px; padding: 1px 8px; margin-top: 3px; white-space: nowrap; }
    .pi-fi-tag.paid { background: #ecfdf3; color: #067647; }
    .pi-fi-tag.due { background: #fef3f2; color: #b42318; }
    .pi-fi-tag.part { background: #fffaeb; color: #b54708; }
    .pi-fi-tag.st { background: #f2f4f7; color: #344054; }
    .pi-fi-none { font-size: 13px; color: #475467; padding: 6px 2px; }
    .pi-fi-why { font-size: 12px; color: #344054; background: #fffbeb; border-radius: 6px; padding: 2px 6px; margin-top: 3px; white-space: normal; line-height: 1.35; }
    .pi-fi-why i { color: #b54708; }
    .pi-fi-amt.hit { background: #fef08a; border-radius: 4px; padding: 0 4px; }
    .pi-fi-item { background: #fff; border: 1px solid #e4e7ec; border-radius: 12px; }
    .pi-fi-item:focus-within, .pi-fi-item:hover { border-color: #0f766e; }
    .pi-fi-line { display: flex; align-items: stretch; }
    .pi-fi-item .pi-fi-row { border: 0; border-radius: 12px 0 0 12px; flex: 1; min-width: 0; background: transparent; }
    .pi-fi-item .pi-fi-row:hover, .pi-fi-item .pi-fi-row:focus { background: #f0fdfa; }
    .pi-fi-actbtn { flex: none; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px; width: 62px; border: 0;
        border-left: 1px solid #e4e7ec; background: #f9fafb; color: #0f766e; font-size: 11px; font-weight: 700; border-radius: 0 12px 12px 0; cursor: pointer; }
    .pi-fi-actbtn[aria-expanded="true"] { background: #0f766e; color: #fff; }
    .pi-fi-acts { list-style: none; margin: 0; padding: 4px 0; border-top: 1px solid #e4e7ec; }
    .pi-fi-acts li a { display: flex; align-items: center; gap: 10px; padding: 10px 14px; min-height: 42px; color: #101828 !important; font-size: 13.5px; text-decoration: none !important; }
    .pi-fi-acts li a:hover, .pi-fi-acts li a:focus { background: #f0fdfa; }
    .pi-fi-acts li a i { width: 18px; text-align: center; color: #475467; }
    .pi-fi-acts li.divider { height: 1px; margin: 4px 0; background: #e4e7ec; }
    .pi-fp-img { flex: none; width: 40px; height: 40px; border-radius: 8px; background: #f2f4f7 center/cover no-repeat; display: flex; align-items: center; justify-content: center; color: #98a2b3; }
    .pi-fp-locs { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 4px; }
    .pi-fp-loc { font-size: 11.5px; color: #344054; background: #f2f4f7; border-radius: 6px; padding: 1px 6px; white-space: nowrap; }
    .pi-fp-loc.zero { color: #b42318; background: #fef3f2; }
    .pi-fi-tag.exp { background: #fef3f2; color: #b42318; }
    .pi-fi-tag.soon { background: #fffaeb; color: #b54708; }
    .pi-fi-tag.off { background: #f2f4f7; color: #475467; }
    .pi-fi-acts li.pi-fp-mine a { color: #0f766e !important; font-weight: 700; }
    .pi-fi-acts li.pi-fp-mine a i { color: #0f766e; }
    .pi-fp-ren { border-top: 1px solid #e4e7ec; padding: 10px 12px 12px; display: flex; flex-direction: column; gap: 8px; }
    .pi-fp-ren label { font-size: 12.5px; font-weight: 700; color: #344054; margin: 0; }
    .pi-fp-ren-btns { display: flex; gap: 8px; justify-content: flex-end; }
    .pi-fp-ren-btns .pi-pa-btn { min-height: 42px; }
    @media (max-width: 767px) {
        .pi-act-panel.pi-pa-on, .pi-act-panel.pi-pb-on, .pi-act-panel.pi-rp-on, .pi-act-panel.pi-flow-on { width: 100%; height: 92vh; max-height: 92vh; }
    }
</style>
