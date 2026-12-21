{{-- PosInnova: price requests — shared look of the staff pages --}}
<style>
.rq { max-width: 1180px; }
.rq-head { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-start; margin-bottom: 14px; }
.rq-head h1 { font-size: 22px; margin: 0 0 4px; font-weight: 700; color: #101828; }
.rq-head p { margin: 0; color: #667085; }
.rq-head .rq-acts { margin-left: auto; display: flex; flex-wrap: wrap; gap: 8px; }
.rq-card { background: #fff; border: 1px solid #eaecf0; border-radius: 12px; padding: 16px; margin-bottom: 14px; scroll-margin-top: 70px; }
.rq-card > h3 { font-size: 16px; font-weight: 700; margin: 0 0 12px; color: #101828; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.rq-card > h3 .rq-n { width: 26px; height: 26px; border-radius: 50%; background: #eff8ff; color: #175cd3; display: inline-flex; align-items: center; justify-content: center; font-size: 13px; }
.rq-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
.rq-f label { display: block; font-weight: 600; font-size: 13px; color: #344054; margin-bottom: 4px; }
.rq-f .hint, .rq-hint { font-size: 12.5px; color: #667085; margin-top: 4px; }
.rq-in, .rq select.rq-in, .rq textarea.rq-in { width: 100%; border: 1px solid #d0d5dd; border-radius: 8px; padding: 9px 11px; font-size: 14px; background: #fff; min-height: 40px; }
.rq-in:focus { outline: none; border-color: #84adff; box-shadow: 0 0 0 3px #d1e0ff; }
.rq-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; border: 1px solid #d0d5dd; background: #fff; color: #344054; border-radius: 8px; padding: 9px 14px; font-weight: 600; font-size: 14px; cursor: pointer; min-height: 40px; text-decoration: none !important; white-space: nowrap; }
.rq-btn:hover { background: #f9fafb; color: #101828; }
.rq-btn.pri { background: #1570ef; border-color: #1570ef; color: #fff; }
.rq-btn.pri:hover { background: #175cd3; }
.rq-btn.ok { background: #079455; border-color: #079455; color: #fff; }
.rq-btn.wa { background: #16a34a; border-color: #16a34a; color: #fff; }
.rq-btn.bad { color: #b42318; border-color: #fda29b; }
.rq-btn.sm { padding: 6px 10px; min-height: 34px; font-size: 13px; }
.rq-btn[disabled] { opacity: .55; cursor: not-allowed; }
.rq-pill { display: inline-block; border-radius: 999px; padding: 2px 10px; font-size: 12px; font-weight: 600; background: #f2f4f7; color: #344054; white-space: nowrap; }
.rq-pill.draft { background: #f2f4f7; color: #475467; }
.rq-pill.waiting { background: #f4f3ff; color: #5925dc; }
.rq-pill.open { background: #ecfdf3; color: #067647; }
.rq-pill.closed { background: #fffaeb; color: #b54708; }
.rq-pill.ordered { background: #eff8ff; color: #175cd3; }
.rq-pill.cancelled { background: #fef3f2; color: #b42318; }
.rq-pill.answered { background: #ecfdf3; color: #067647; }
.rq-pill.opened { background: #eff8ff; color: #175cd3; }
.rq-pill.declined { background: #fef3f2; color: #b42318; }
.rq-pill.invited { background: #f2f4f7; color: #475467; }
.rq-pill.new { background: #fdf2fa; color: #c11574; }
.rq-pill.sub { background: #fffaeb; color: #b54708; }
.rq-note { border-radius: 10px; padding: 10px 12px; margin-bottom: 12px; background: #eff8ff; color: #1849a9; border: 1px solid #d1e9ff; }
.rq-note.amber { background: #fffaeb; color: #93370d; border-color: #fedf89; }
.rq-note.red { background: #fef3f2; color: #912018; border-color: #fecdca; }
.rq-note.green { background: #ecfdf3; color: #05603a; border-color: #abefc6; }
.rq-muted { color: #667085; }
.rq-small { font-size: 12.5px; }
.rq-table { width: 100%; border-collapse: separate; border-spacing: 0; }
.rq-table th { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: #475467; background: #f9fafb; padding: 8px 10px; border-bottom: 1px solid #eaecf0; text-align: left; }
.rq-table td { padding: 9px 10px; border-bottom: 1px solid #f2f4f7; vertical-align: top; }
.rq-table tr:last-child td { border-bottom: 0; }
.rq-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; border: 1px solid #eaecf0; border-radius: 10px; }
.rq-row { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 10px 0; border-bottom: 1px solid #f2f4f7; }
.rq-row:last-child { border-bottom: 0; }
.rq-x { border: 0; background: none; color: #98a2b3; font-size: 18px; width: 40px; height: 40px; border-radius: 8px; cursor: pointer; }
.rq-x:hover { background: #fef3f2; color: #b42318; }
.rq-search { position: relative; }
.rq-drop { position: absolute; z-index: 30; left: 0; right: 0; top: 100%; background: #fff; border: 1px solid #d0d5dd; border-radius: 8px; box-shadow: 0 8px 24px rgba(16,24,40,.12); max-height: 320px; overflow-y: auto; display: none; }
.rq-drop a { display: block; padding: 10px 12px; color: #101828; border-bottom: 1px solid #f2f4f7; text-decoration: none; }
.rq-drop a:hover, .rq-drop a.on { background: #eff8ff; }
.rq-drop .s { font-size: 12px; color: #667085; }
.rq-foot { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: flex-end; position: sticky; bottom: 0; background: rgba(255,255,255,.96); padding: 12px 0; border-top: 1px solid #eaecf0; z-index: 5; }
@media (max-width: 640px) {
    .rq-head .rq-acts { margin-left: 0; width: 100%; }
    .rq-head .rq-acts .rq-btn, .rq-foot .rq-btn { flex: 1; }
    .rq-card { padding: 12px; }
}
</style>
