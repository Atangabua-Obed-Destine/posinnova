@once
<style>
    .fl-box { border: 1px solid #e5e7eb; border-radius: 10px; background: #fff; padding: 10px 14px; margin-bottom: 12px; }
    .fl-box.order { border-left: 5px solid #0e7490; } .fl-box.none { border-left: 5px solid #cbd5e1; }
    .fl-al { border-radius: 8px; padding: 8px 12px; margin-bottom: 8px; font-weight: 600; display: flex; gap: 8px; align-items: baseline; }
    .fl-al.r { background: #fef3f2; color: #b42318; border: 1px solid #fecdca; } .fl-al.a { background: #fffaeb; color: #93370d; border: 1px solid #fedf89; }
    .fl-figs { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 8px; margin-bottom: 12px; }
    .fl-figs > div { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 8px 12px; } .fl-figs small { display: block; color: #4b5563; font-weight: 600; } .fl-figs b { font-size: 22px; } .fl-figs i { color: #4b5563; font-size: 12.5px; font-style: normal; display: block; }
    .fl-figs .pos b { color: #1d4ed8; } .fl-figs .neg b { color: #93370d; } .fl-figs .bad { border-color: #fecdca; background: #fef3f2; } .fl-figs .bad b { color: #b42318; }
    .fl-quick { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; } .fl-quick .btn { min-height: 44px; font-weight: 600; display: inline-flex; align-items: center; gap: 7px; }
    .fl-drip { border: 1px solid #a5f3fc; background: #f0fdff; border-radius: 10px; padding: 10px 14px; margin-bottom: 10px; }
    .fl-drip.soon { border-color: #fedf89; background: #fffcf0; } .fl-drip.over { border-color: #fecdca; background: #fff8f7; } .fl-drip.paused { border-color: #d1d5db; background: #f8fafc; }
    .fl-dt { display: flex; flex-wrap: wrap; gap: 4px 10px; align-items: baseline; } .fl-dt strong { font-size: 16px; }
    .fl-rate { display: flex; flex-wrap: wrap; gap: 4px 16px; align-items: baseline; margin-top: 6px; } .fl-rate .big { font-size: 26px; font-weight: 800; color: #0e7490; line-height: 1; } .fl-rate .big small { font-size: 13px; font-weight: 600; color: #155e75; }
    .fl-bar { height: 10px; background: #e5e7eb; border-radius: 6px; overflow: hidden; margin: 8px 0 4px; } .fl-bar > span { display: block; height: 100%; background: #0e7490; }
    .fl-drip.soon .fl-bar > span { background: #b54708; } .fl-drip.over .fl-bar > span { background: #b42318; } .fl-drip.paused .fl-bar > span { background: #94a3b8; }
    .fl-tools { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; } .fl-tools .btn, .fl-quick .btn { min-height: 44px !important; height: auto !important; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
    .fl-st { display: inline-block; border-radius: 6px; padding: 1px 8px; font-size: 12.5px; font-weight: 700; }
    .fl-st.soon { background: #fef0c7; color: #93370d; } .fl-st.over { background: #fee4e2; color: #b42318; } .fl-st.paused { background: #e5e7eb; color: #374151; } .fl-st.running { background: #cffafe; color: #155e75; }
    table.fl-t td, table.fl-t th { vertical-align: middle !important; } table.fl-t .in { color: #1d4ed8; font-weight: 600; } table.fl-t .out { color: #93370d; font-weight: 600; } tr.fl-void td { color: #6b7280; } tr.fl-void td.x { text-decoration: line-through; }
    .fl-mute { color: #4b5563; } .fl-calc { background: #ecfeff; border: 1px solid #a5f3fc; border-radius: 8px; padding: 8px 12px; margin-top: 8px; color: #155e75; font-weight: 600; min-height: 38px; }
    .fl-calc b { font-size: 20px; color: #0e7490; }
    .fl-win .modal-footer .btn { min-height: 44px; min-width: 110px; } .fl-win .form-group > label, .fl-win .fl-l { font-weight: 700; display: block; margin-bottom: 4px; }
    .fl-win .mc-ch { margin-top: 0; } .fl-win .fl-err { color: #b42318; font-weight: 600; } .fl-amt { display: flex; gap: 8px; align-items: center; } .fl-amt input { max-width: 140px; font-size: 18px; height: 44px; }
    .fl-pick { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; } .fl-pick button { border: 1px solid #d1d5db; background: #fff; border-radius: 18px; padding: 6px 12px; min-height: 36px; font-weight: 600; }
    .fl-pick button:hover, .fl-pick button:focus { border-color: #0e7490; outline: none; box-shadow: 0 0 0 1px #0e7490; }
    #fl_round { max-width: 1120px; padding-bottom: 110px; }
    .fl-p { background: #fff; border: 1px solid #e5e7eb; border-left: 5px solid #0e7490; border-radius: 10px; padding: 12px 14px; margin-bottom: 12px; } .fl-p.warn { border-left-color: #b42318; }
    @media (max-width: 600px) {
        .fl-quick .btn { flex: 1 1 45%; justify-content: center; } .fl-tools .btn { flex: 1 1 45%; }
        .fl-win .modal-footer { display: flex; gap: 8px; } .fl-win .modal-footer .btn { flex: 1 1 50%; min-width: 0; white-space: normal; }
    }
    @media print { .fl-quick, .fl-tools { display: none; } }
</style>
@endonce
