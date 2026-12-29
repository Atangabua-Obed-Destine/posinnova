{{-- PosInnova: goods between two shops, made for the phone first --}}
<style>
.sm { max-width: 980px; }
.sm [hidden], .sm-veil[hidden], .sm-veil [hidden] { display: none !important; }
.sm-head { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; margin-bottom: 12px; }
.sm-ttl { flex: 1 1 320px; }
.sm-ttl h1 { font-size: 22px; font-weight: 700; color: #101828; margin: 0 0 4px; }
.sm-ttl h1 i { color: #0e7490; }
.sm-ttl p { margin: 0; color: #667085; }
.sm-acts { display: flex; gap: 8px; flex: 0 1 auto; }
.sm-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; border: 1px solid #d0d5dd; background: #fff; color: #344054; border-radius: 10px; padding: 10px 16px; min-height: 44px; font-size: 15px; font-weight: 600; cursor: pointer; }
.sm-btn:hover { background: #f9fafb; }
.sm-btn.pri { background: #0e7490; border-color: #0e7490; color: #fff; }
.sm-btn.pri:hover { background: #155e75; }
.sm-btn.ok { background: #067647; border-color: #067647; color: #fff; }
.sm-btn.ok:hover { background: #05603a; }
.sm-btn.bad { color: #b42318; border-color: #fda29b; }
.sm-btn.sm { min-height: 40px; padding: 7px 12px; font-size: 14px; max-width: none; }
.sm-btn.big { width: 100%; min-height: 50px; font-size: 16px; }
.sm-btn[disabled] { opacity: .5; cursor: not-allowed; }
.sm-btn:focus-visible, .sm-st:focus-visible, .sm-x:focus-visible, .sm-hit:focus-visible, .sm-chip:focus-visible { outline: 3px solid #a5f3fc; outline-offset: 1px; }
.sm-net { font-size: 13px; color: #667085; display: flex; gap: 7px; align-items: flex-start; }
.sm-net i { margin-top: 3px; }
.sm-net.ok i { color: #067647; }
.sm-net.off { color: #93370d; }
.sm-asof { font-size: 13px; color: #667085; display: flex; flex-wrap: wrap; gap: 2px 14px; margin: 2px 0 6px; }
.sm-note, .sm-msg { border-radius: 10px; padding: 11px 13px; margin-bottom: 12px; border: 1px solid #abefc6; background: #ecfdf3; color: #05603a; }
.sm-note.amber { background: #fffaeb; color: #93370d; border-color: #fedf89; }
.sm-msg.bad { background: #fef3f2; color: #912018; border-color: #fecdca; }
.sm-h { font-size: 16px; font-weight: 700; color: #101828; margin: 18px 0 8px; }
.sm-count { display: inline-block; min-width: 22px; padding: 1px 7px; border-radius: 999px; background: #0e7490; color: #fff; font-size: 12.5px; text-align: center; }
.sm-cards { display: grid; gap: 10px; }
.sm-card { background: #fff; border: 1px solid #eaecf0; border-left: 4px solid #98a2b3; border-radius: 12px; padding: 13px 14px; scroll-margin-top: 80px; }
.sm-card.receive { border-left-color: #0e7490; }
.sm-card.asked { border-left-color: #dc6803; }
.sm-card.flash, .sm-row.flash { box-shadow: 0 0 0 3px #a5f3fc; }
.sm-top { display: flex; flex-wrap: wrap; gap: 6px 10px; align-items: center; justify-content: space-between; font-size: 15.5px; color: #101828; }
.sm-by { font-size: 12.5px; color: #667085; margin-top: 2px; overflow-wrap: anywhere; }
.sm-said { margin-top: 6px; padding: 7px 10px; background: #f9fafb; border-radius: 8px; color: #344054; font-size: 14px; }
.sm-sync { margin-top: 6px; font-size: 13px; color: #93370d; }
.sm-sync.bad { color: #b42318; font-weight: 600; }
.sm-sync.wait { color: #667085; }
.sm-no { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 8px; font-size: 14px; color: #475467; }
.sm-no b { font-size: 18px; letter-spacing: 1px; color: #101828; background: #f2f4f7; border-radius: 8px; padding: 3px 10px; font-variant-numeric: tabular-nums; }
.sm-no a.sm-btn { text-decoration: none; }
.sm-early { display: flex; flex-wrap: wrap; gap: 8px 14px; align-items: center; margin-top: 18px; padding: 12px 14px; border: 1px dashed #d0d5dd; border-radius: 12px; color: #475467; font-size: 14px; }
.sm-early span { flex: 1 1 260px; }
.sm-tip { font-size: 13px; color: #667085; margin: 5px 0 0; }
#sm_code { font-size: 20px; letter-spacing: 2px; font-weight: 700; text-transform: uppercase; }
.sm-pill.early { background: #fffaeb; color: #93370d; }
.sm-lines { list-style: none; margin: 9px 0 0; padding: 0; }
.sm-lines li { display: flex; gap: 9px; padding: 4px 0; font-size: 15px; color: #344054; }
.sm-lines li b { min-width: 26px; text-align: right; color: #101828; }
.sm-lines em { font-style: normal; font-size: 13px; color: #067647; margin-left: 7px; white-space: nowrap; }
.sm-lines em.none, .sm-nm small.none { color: #b42318; }
.sm-do { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 11px; }
.sm-panel { margin-top: 12px; padding-top: 12px; border-top: 1px dashed #d0d5dd; }
.sm-panel p { color: #475467; margin: 0 0 8px; }
.sm-line { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 9px 0; border-bottom: 1px solid #f2f4f7; }
.sm-nm { flex: 1 1 190px; font-weight: 600; color: #101828; min-width: 0; }
.sm-nm small { display: block; font-weight: 400; color: #667085; font-size: 12.5px; }
.sm-qty { display: flex; align-items: center; gap: 5px; }
.sm-st { width: 44px; height: 44px; border: 1px solid #d0d5dd; background: #f9fafb; border-radius: 10px; font-size: 20px; line-height: 1; color: #344054; }
.sm-n { width: 62px; height: 44px; border: 1px solid #d0d5dd; border-radius: 10px; text-align: center; font-size: 17px; font-weight: 700; color: #101828; background: #fff; }
.sm-n.less { border-color: #f79009; background: #fffaeb; }
.sm-of { font-size: 13px; color: #667085; margin-left: 3px; white-space: nowrap; }
.sm-warn, .sm-new { flex: 1 1 100%; font-size: 13.5px; font-weight: 400; color: #93370d; background: #fffaeb; border-radius: 8px; padding: 8px 10px; margin: 0; }
label.sm-warn { display: flex; gap: 9px; align-items: flex-start; cursor: pointer; }
label.sm-warn input { width: 20px; height: 20px; flex: none; margin: 0; }
.sm-new { color: #155e75; background: #ecfeff; }
.sm-new label { display: inline-flex; align-items: center; gap: 7px; margin: 5px 0 0; font-weight: 600; }
.sm-new .sm-in { width: 130px; margin: 0; }
.sm-new .sm-mq { width: 100%; margin: 6px 0 0; }
.sm-match .sm-btn { margin-top: 7px; }
.sm-mt { font-weight: 600; margin-top: 5px; color: #067647; }
.sm-lab { display: block; font-size: 13.5px; font-weight: 600; color: #344054; margin: 12px 0 0; }
.sm-in { display: block; width: 100%; border: 1px solid #d0d5dd; border-radius: 10px; padding: 9px 12px; min-height: 44px; font-size: 16px; font-weight: 400; background: #fff; color: #101828; margin-top: 5px; }
.sm-in:focus, .sm-n:focus { outline: none; border-color: #0e7490; box-shadow: 0 0 0 3px #cffafe; }
.sm-err { margin-top: 9px; background: #fef3f2; color: #912018; border-radius: 8px; padding: 9px 11px; font-size: 14px; }
.sm-pill { display: inline-block; border-radius: 999px; padding: 2px 10px; font-size: 12px; font-weight: 600; background: #f2f4f7; color: #475467; white-space: nowrap; }
.sm-pill.sent { background: #ecfeff; color: #155e75; }
.sm-pill.asked { background: #fffaeb; color: #93370d; }
.sm-pill.received { background: #ecfdf3; color: #067647; }
.sm-pill.refused, .sm-pill.short { background: #fef3f2; color: #b42318; }
.sm-empty { background: #fff; border: 1px dashed #d0d5dd; border-radius: 12px; padding: 20px; text-align: center; color: #667085; margin-top: 10px; }
.sm-empty i { color: #17b26a; }
.sm-hist { background: #fff; border: 1px solid #eaecf0; border-radius: 12px; }
.sm-row { display: flex; gap: 11px; padding: 11px 14px; border-bottom: 1px solid #f2f4f7; align-items: flex-start; scroll-margin-top: 80px; }
.sm-row:last-child { border-bottom: 0; }
.sm-row > i { color: #98a2b3; margin-top: 4px; }
.sm-row.news { background: #fffbfa; }
.sm-rb { flex: 1; min-width: 0; color: #101828; }
.sm-what { font-size: 14px; color: #475467; margin-top: 2px; }
.sm-what span:not(:last-child)::after { content: " · "; }
.sm-advs { display: grid; gap: 8px; }
.sm-adv { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; background: #fffcf5; border: 1px solid #fedf89; border-radius: 12px; padding: 11px 13px; }
.sm-adv i { color: #dc6803; }
.sm-adv span { flex: 1 1 230px; color: #344054; }
.sm-veil { position: fixed; inset: 0; background: rgba(16, 24, 40, .55); z-index: 1060; display: flex; align-items: center; justify-content: center; padding: 16px; }
.sm-sheet { background: #fff; border-radius: 16px; width: 100%; max-width: 600px; max-height: 100%; display: flex; flex-direction: column; overflow: hidden; }
.sm-sheet-top { display: flex; align-items: center; gap: 8px; padding: 13px 8px 11px 18px; border-bottom: 1px solid #eaecf0; }
.sm-sheet-top h2 { flex: 1; font-size: 18px; font-weight: 700; margin: 0; color: #101828; }
.sm-x { width: 44px; height: 44px; border: 0; background: none; font-size: 18px; color: #667085; }
.sm-sheet-body { padding: 4px 18px 16px; overflow-y: auto; -webkit-overflow-scrolling: touch; flex: 1 1 auto; }
.sm-sheet-foot { padding: 11px 18px calc(11px + env(safe-area-inset-bottom)); border-top: 1px solid #eaecf0; }
.sm-sheet-foot .sm-err { margin: 0 0 9px; }
.sm-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 5px; }
.sm-chip { border: 1px solid #d0d5dd; background: #fff; border-radius: 999px; padding: 8px 15px; min-height: 44px; font-weight: 600; color: #344054; }
.sm-chip.on { background: #ecfeff; border-color: #0e7490; color: #155e75; }
.sm-search { position: relative; margin-top: 12px; }
.sm-search i { position: absolute; left: 13px; top: 15px; color: #98a2b3; z-index: 1; }
.sm-search .sm-in { padding-left: 37px; margin: 0; }
.sm-found { border: 1px solid #eaecf0; border-radius: 10px; margin-top: 7px; max-height: 236px; overflow-y: auto; }
.sm-found:empty { display: none; }
.sm-hit { display: flex; width: 100%; gap: 9px; align-items: center; text-align: left; border: 0; border-bottom: 1px solid #f2f4f7; background: #fff; padding: 9px 12px; min-height: 48px; color: #101828; }
.sm-hit:last-child { border-bottom: 0; }
.sm-hit:hover { background: #f0fdff; }
.sm-hit > span { flex: 1; min-width: 0; font-weight: 600; }
.sm-hit small { display: block; font-weight: 400; color: #667085; font-size: 12.5px; }
.sm-hit i { color: #0e7490; }
.sm-hit.on i { color: #067647; }
.sm-none { padding: 11px 13px; color: #667085; font-size: 14px; }
@media (max-width: 640px) {
    .sm-acts { width: 100%; }
    .sm-acts .sm-btn { flex: 1; min-height: 50px; padding: 10px 8px; }
    .sm-card .sm-do .sm-btn { flex: 1 1 auto; }
    .sm-veil { padding: 0; align-items: flex-end; }
    .sm-sheet { border-radius: 16px 16px 0 0; height: 94%; height: 94dvh; }
    .sm-adv .sm-btn { width: 100%; }
}
</style>
