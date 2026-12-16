<style>
    .so-tabs { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 14px; }
    .so-tabs .btn { min-height: 40px; display: inline-flex; align-items: center; gap: 6px; }
    .so-tabs .so-new { margin-left: auto; }
    .so-count { background: #b42318; color: #fff; border-radius: 10px; padding: 1px 8px; font-size: 12px; font-weight: 700; }
    .so-figs { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 8px; margin-bottom: 12px; }
    .so-figs > div { background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 10px; padding: 9px 12px; }
    .so-figs small { display: block; color: #6b7280; font-weight: 600; } .so-figs b { font-size: 18px; }
    .so-red { color: #b42318; } .so-green { color: #15803d; } .so-mute { color: #6b7280; }
    .so-banner { border-radius: 10px; padding: 12px 14px; margin-bottom: 12px; font-size: 15px; }
    .so-asked { background: #fff7ed; border: 1px solid #fed7aa; color: #7c2d12; }
    .so-approved { background: #e6f4ea; border: 1px solid #b7dfc3; color: #14532d; }
    .so-refused, .so-cancelled { background: #f3f4f6; border: 1px solid #e5e7eb; color: #374151; }
    .so-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
    .so-chip { display: inline-flex; align-items: center; gap: 7px; min-height: 40px; padding: 6px 12px; border: 1px solid #d1d5db; border-radius: 20px; background: #fff; cursor: pointer; font-weight: 600; margin: 0; }
    .so-chip input[type=checkbox] { width: 18px; height: 18px; margin: 0; }
    .so-chip:has(input:checked) { border-color: #0e7490; background: #ecfeff; }
    .so-part { border: 1px solid #e5e7eb; border-radius: 10px; padding: 12px 14px; margin-bottom: 10px; }
    .so-part h4 { margin: 0 0 2px; font-size: 15px; font-weight: 700; } .so-part h4 label { margin: 0; }
    .so-check { display: flex; align-items: center; gap: 9px; min-height: 40px; font-weight: 700; margin: 0; cursor: pointer; }
    .so-check input[type=checkbox] { width: 20px; height: 20px; margin: 0; flex: none; }
    .so-quick { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; } .so-quick .btn { min-height: 34px; min-width: 56px; }
    .so-sum { background: #ecfeff; border: 1px solid #a5f3fc; border-radius: 10px; padding: 10px 14px; margin-bottom: 10px; font-size: 15px; } .so-sum b { font-size: 20px; }
    .so-acts { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; } .so-acts .btn { min-height: 42px; display: inline-flex; align-items: center; gap: 7px; }
    .so-dl { display: grid; grid-template-columns: minmax(120px, auto) 1fr; gap: 5px 14px; margin: 0; }
    .so-dl dt { color: #6b7280; font-weight: 600; } .so-dl dd { margin: 0; word-break: break-word; }
    .so-table td, .so-table th { vertical-align: middle !important; }
    #so_plan_fields .row { display: flex; flex-wrap: wrap; align-items: flex-end; }
    @media (max-width: 600px) {
        .so-tabs .so-new { margin-left: 0; width: 100%; justify-content: center; }
        .so-acts > .btn, .so-acts > form, .so-acts > form .btn { flex: 1 1 100%; width: 100%; justify-content: center; }
        .so-dl { grid-template-columns: 1fr; gap: 0; } .so-dl dd { margin-bottom: 8px; }
    }
</style>
