<style>
    .rg-card { border: 1px solid #eaecf0; border-radius: 12px; padding: 14px 16px; background: #fff; margin-bottom: 12px; }
    .rg-card-head { display: flex; gap: 12px; align-items: flex-start; justify-content: space-between; }
    .rg-card-name { font-size: 15.5px; font-weight: 700; color: #101828; }
    .rg-card-q { color: #475467; font-size: 13.5px; margin-top: 2px; }
    .rg-card-q-panel { font-size: 14.5px; color: #344054; font-weight: 600; }
    .rg-open { white-space: nowrap; font-weight: 700; font-size: 13px; border: 1px solid #d0d5dd; border-radius: 8px; padding: 5px 10px; color: #1d4ed8; background: #fff; }
    .rg-open:hover { background: #eff4ff; text-decoration: none; }
    .rg-chips { display: flex; flex-wrap: wrap; gap: 6px; margin: 8px 0 4px; }
    .rg-chip { background: #f2f4f7; color: #344054; border-radius: 999px; padding: 2px 10px; font-size: 12px; }
    .rg-chip i { color: #667085; margin-right: 3px; }
    .rg-details summary { cursor: pointer; font-weight: 700; color: #1d4ed8; font-size: 13px; margin-top: 4px; list-style: revert; }
    .rg-sub { font-weight: 700; font-size: 12.5px; color: #101828; margin: 10px 0 3px; text-transform: uppercase; letter-spacing: .03em; }
    .rg-sub-warn { color: #b54708; } .rg-sub-act { color: #067647; }
    .rg-list { margin: 0 0 4px; padding-left: 20px; font-size: 13.5px; color: #1d2939; line-height: 1.5; }
    .rg-list li { margin-bottom: 3px; display: list-item; }
    ol.rg-list { list-style: decimal outside; } ul.rg-list { list-style: disc outside; }
    .rg-tip { background: #fffaeb; border: 1px solid #fedf89; color: #7a2e0e; border-radius: 10px; padding: 8px 10px; font-size: 13px; margin-top: 8px; }
    .rg-related { font-size: 12.5px; color: #475467; margin-top: 8px; }
    .rg-related a { font-weight: 600; }
    /* the "How to use this report" panel */
    #rg_help_btn { display: inline-flex; align-items: center; gap: 6px; margin-left: 10px; vertical-align: middle; font-size: 13px; font-weight: 700;
        border: 1px solid #c7d7fe; background: #eef4ff; color: #3538cd; border-radius: 999px; padding: 4px 12px; cursor: pointer; }
    #rg_help_btn:hover { background: #e0eaff; }
    #rg_help_btn.rg-floating { position: fixed; left: 16px; bottom: 56px; z-index: 1030; box-shadow: 0 4px 14px rgba(16,24,40,.15); margin: 0; }
    #rg_panel_back { position: fixed; inset: 0; background: rgba(16,24,40,.35); z-index: 1060; display: none; }
    #rg_panel { position: fixed; top: 0; right: 0; bottom: 0; width: 440px; max-width: 100%; background: #f9fafb; z-index: 1061; box-shadow: -8px 0 30px rgba(16,24,40,.18);
        transform: translateX(105%); transition: transform .22s ease; display: flex; flex-direction: column; }
    #rg_panel.open { transform: none; }
    #rg_panel_back.open { display: block; }
    #rg_panel .rg-panel-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 14px 16px; border-bottom: 1px solid #eaecf0; background: #fff; }
    #rg_panel .rg-panel-title { font-weight: 700; font-size: 16px; color: #101828; }
    #rg_panel .rg-panel-body { overflow-y: auto; padding: 14px 16px; flex: 1; }
    #rg_panel .rg-panel-foot { padding: 12px 16px; border-top: 1px solid #eaecf0; background: #fff; }
    #rg_panel .rg-card { border: 0; padding: 0; background: transparent; }
    #rg_panel_close { border: 0; background: #f2f4f7; border-radius: 8px; width: 34px; height: 34px; font-size: 18px; color: #344054; }
    @media print { #rg_help_btn, #rg_panel, #rg_panel_back { display: none !important; } }
</style>
