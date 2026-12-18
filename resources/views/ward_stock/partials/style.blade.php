@once
<style>
    .ws-wrap { max-width: 1180px; padding-bottom: 110px; }
    .ws-tools { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
    .ws-tools .btn { min-height: 44px !important; height: auto !important; font-weight: 600; display: inline-flex; align-items: center; gap: 7px; white-space: normal; text-align: left; }
    .ws-tools .btn-main { background: #0e7490; border-color: #0e7490; color: #fff; }
    .ws-box { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 12px 14px; margin-bottom: 12px; }
    .ws-box.arrived { border-left: 5px solid #b54708; background: #fffcf5; } .ws-box.wait { border-left: 5px solid #0e7490; } .ws-box.loans { border-left: 5px solid #6941c6; }
    .ws-box h4 { margin: 0 0 6px; font-size: 16px; font-weight: 700; } .ws-box h4 small { font-weight: 500; color: #4b5563; }
    .ws-mute { color: #4b5563; } .ws-red { color: #b42318; } .ws-amber { color: #93370d; } .ws-green { color: #15803d; }
    .ws-st { display: inline-block; border-radius: 6px; padding: 1px 8px; font-size: 12.5px; font-weight: 700; margin: 1px 2px 1px 0; white-space: nowrap; }
    .ws-st.out { background: #fee4e2; color: #b42318; } .ws-st.low { background: #fef0c7; color: #93370d; } .ws-st.exp { background: #fee4e2; color: #b42318; }
    .ws-st.soon { background: #fef0c7; color: #93370d; } .ws-st.way { background: #cffafe; color: #155e75; } .ws-st.free { background: #e5e7eb; color: #374151; }
    .ws-st.urgent { background: #b42318; color: #fff; } .ws-st.sent { background: #cffafe; color: #155e75; } .ws-st.issued { background: #fef0c7; color: #93370d; }
    .ws-st.received { background: #dcfce7; color: #166534; } .ws-st.cancelled { background: #e5e7eb; color: #374151; }
    table.ws-t { width: 100%; background: #fff; } table.ws-t td, table.ws-t th { vertical-align: middle !important; }
    table.ws-t .num { text-align: right; white-space: nowrap; } table.ws-t .have { font-size: 17px; font-weight: 800; }
    table.ws-t tr.ws-void td { color: #6b7280; } table.ws-t tr.ws-void td.x { text-decoration: line-through; }
    table.ws-t .btn { min-height: 38px; }
    .ws-filter { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 8px; } .ws-filter input[type=search] { max-width: 320px; height: 42px; }
    .ws-filter label { margin: 0; font-weight: 600; display: inline-flex; gap: 6px; align-items: center; min-height: 42px; }
    .ws-win .modal-footer .btn { min-height: 44px; min-width: 110px; } .ws-win .form-group > label, .ws-win .ws-l { font-weight: 700; display: block; margin-bottom: 4px; }
    .ws-win .ws-err { color: #b42318; font-weight: 600; white-space: pre-line; } .ws-win .ws-ask { background: #fef3f2; border: 1px solid #fecdca; border-radius: 8px; padding: 10px 12px; margin-bottom: 10px; color: #b42318; font-weight: 600; }
    .ws-pts { display: flex; flex-direction: column; gap: 6px; max-height: 230px; overflow: auto; }
    .ws-pts label { margin: 0; border: 1px solid #d1d5db; border-radius: 10px; padding: 10px 12px; min-height: 44px; display: flex; gap: 10px; align-items: center; cursor: pointer; font-weight: 600; background: #fff; }
    .ws-pts label small { font-weight: 500; color: #4b5563; } .ws-pts input { width: 18px; height: 18px; flex: none; }
    .ws-pts label:has(input:checked) { border-color: #0e7490; background: #ecfeff; box-shadow: inset 0 0 0 1px #0e7490; }
    .ws-lines { display: flex; flex-direction: column; gap: 8px; margin-top: 8px; }
    .ws-line { border: 1px solid #e5e7eb; border-radius: 10px; padding: 8px 10px; display: grid; grid-template-columns: 1fr 90px 190px 40px; gap: 8px; align-items: center; background: #fafafa; }
    .ws-line .n { font-weight: 700; } .ws-line .n small { display: block; font-weight: 500; color: #4b5563; }
    .ws-line input, .ws-line select { height: 42px; } .ws-line .rm { height: 42px; width: 40px; padding: 0; }
    .ws-total { margin-top: 10px; font-weight: 700; font-size: 16px; color: #0e7490; }
    .ws-qty { max-width: 110px; height: 42px; font-size: 16px; }
    .ws-count td .ws-qty { max-width: 100px; } .ws-count .diff { font-weight: 800; } .ws-count .diff.neg { color: #b42318; } .ws-count .diff.pos { color: #1d4ed8; }
    .ws-chooser { display: flex; flex-wrap: wrap; gap: 10px; } .ws-chooser a { min-height: 54px; display: inline-flex; align-items: center; padding: 10px 18px; border: 1px solid #d1d5db; border-radius: 10px; background: #fff; font-weight: 700; font-size: 16px; }
    .ws-chooser a:hover, .ws-chooser a:focus { border-color: #0e7490; box-shadow: inset 0 0 0 1px #0e7490; text-decoration: none; }
    .ws-req { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 6px 12px; align-items: center; padding: 8px 0; border-top: 1px solid #f1f5f9; } .ws-req:first-of-type { border-top: 0; }
    .ws-req .btn { min-height: 40px; }
    .ws-figs { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 8px; margin-bottom: 12px; }
    .ws-figs > div { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 8px 12px; } .ws-figs small { display: block; color: #4b5563; font-weight: 600; } .ws-figs b { font-size: 22px; }
    .ws-figs .bad { border-color: #fecdca; background: #fef3f2; } .ws-figs .bad b { color: #b42318; } .ws-figs .warn { border-color: #fedf89; background: #fffcf0; } .ws-figs .warn b { color: #93370d; }
    @media (max-width: 700px) {
        .ws-tools .btn { flex: 1 1 45%; justify-content: center; }
        .ws-line { grid-template-columns: 1fr 80px 40px; } .ws-line .how { grid-column: 1 / -1; }
        table.ws-t.stack thead { display: none; } table.ws-t.stack tr { display: block; border-bottom: 1px solid #e5e7eb; padding: 8px 4px; }
        table.ws-t.stack td { display: flex; justify-content: space-between; gap: 10px; border: 0 !important; padding: 3px 6px !important; text-align: right; }
        table.ws-t.stack td::before { content: attr(data-l); font-weight: 600; color: #4b5563; text-align: left; } table.ws-t.stack td.nm { font-size: 15px; font-weight: 700; text-align: left; } table.ws-t.stack td.nm::before { content: none; }
        .ws-win .modal-footer { display: flex; gap: 8px; } .ws-win .modal-footer .btn { flex: 1 1 50%; min-width: 0; white-space: normal; }
    }
    @media print { .ws-tools, .ws-filter, .no-print, .ws-row-act { display: none !important; } }
</style>
@endonce
