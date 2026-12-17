<style>
    .mc-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 12px; }
    .mc-bar .btn, .mc-bar select { min-height: 42px; } .mc-bar .btn { display: inline-flex; align-items: center; gap: 7px; }
    .mc-bar select { width: auto; min-width: 180px; max-width: 100%; } .mc-push { margin-left: auto; }
    .mc-figs { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 8px; margin-bottom: 12px; }
    .mc-figs > div { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 8px 12px; } .mc-figs small { display: block; color: #4b5563; font-weight: 600; } .mc-figs b { font-size: 22px; }
    .mc-red { color: #b42318; } .mc-green { color: #15803d; } .mc-amber { color: #93370d; } .mc-mute { color: #4b5563; }
    .mc-p { background: #fff; border: 1px solid #e5e7eb; border-left: 5px solid #0e7490; border-radius: 10px; padding: 12px 14px; margin-bottom: 12px; }
    .mc-p.late { border-left-color: #b42318; } .mc-p.quiet { border-left-color: #cbd5e1; }
    .mc-top { display: flex; flex-wrap: wrap; gap: 2px 10px; align-items: baseline; } .mc-top b.n { font-size: 17px; color: #111827; } .mc-top .go { margin-left: auto; }
    .mc-tag { display: inline-block; border-radius: 6px; padding: 2px 8px; font-size: 13px; font-weight: 600; margin: 4px 6px 0 0; }
    .mc-tag.r { background: #fef3f2; color: #b42318; border: 1px solid #fecdca; } .mc-tag.a { background: #fffaeb; color: #93370d; border: 1px solid #fedf89; }
    .mc-d { display: flex; gap: 12px; align-items: center; border-top: 1px solid #eef2f6; padding: 10px 0; margin-top: 8px; } .mc-d + .mc-d { margin-top: 0; }
    .mc-h { flex: none; width: 74px; text-align: center; border-radius: 8px; background: #ecfeff; color: #155e75; font-weight: 700; padding: 6px 4px; line-height: 1.25; } .mc-h small { display: block; font-weight: 600; font-size: 11.5px; }
    .mc-h.late { background: #fef3f2; color: #b42318; } .mc-h.grey { background: #f1f5f9; color: #334155; }
    .mc-w { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; } .mc-w strong { font-size: 15.5px; } .mc-w small { display: block; color: #4b5563; font-size: 13px; }
    .mc-act { flex: none; display: flex; gap: 6px; } .mc-act .btn { min-height: 44px; min-width: 84px; font-weight: 600; }
    .mc-all { margin-top: 10px; min-height: 44px; font-weight: 700; }
    .mc-danger { color: #b42318; font-size: 12.5px; font-weight: 700; }
    details.mc-more { margin-bottom: 12px; } details.mc-more > summary { cursor: pointer; font-weight: 600; padding: 10px 0; color: #0e7490; }
    #mc_round { max-width: 1120px; padding-bottom: 110px; } /* the floating bubble never hides a button for good */
    /* the chart of a stay */
    .mc-m { border: 1px solid #e5e7eb; border-radius: 10px; padding: 10px 14px; margin-bottom: 10px; background: #fff; } .mc-m.warn { border-color: #fedf89; background: #fffdf5; }
    .mc-mh { display: flex; flex-wrap: wrap; gap: 4px 10px; align-items: baseline; } .mc-mh strong { font-size: 16px; } .mc-mh .mc-tools { margin-left: auto; display: flex; gap: 6px; flex-wrap: wrap; } .mc-tools .btn { min-height: 34px; }
    .mc-s { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
    .mc-x { border: 1px solid #e5e7eb; border-radius: 8px; padding: 6px 10px; min-width: 92px; text-align: left; background: #f8fafc; color: #334155; line-height: 1.3; font-size: 13px; } .mc-x b { display: block; font-size: 15px; } .mc-x i { font-size: 14px !important; }
    button.mc-x { cursor: pointer; } button.mc-x:hover, button.mc-x:focus { box-shadow: 0 0 0 2px #0e7490; outline: none; }
    .mc-x.given { background: #ecfdf3; border-color: #abefc6; color: #14532d; } .mc-x.not_given { background: #fef3f2; border-color: #fecdca; color: #912018; }
    .mc-x.due { background: #0e7490; border-color: #0e7490; color: #fff; } .mc-x.late { background: #b42318; border-color: #b42318; color: #fff; } .mc-x.none { background: #fffaeb; border-color: #fedf89; color: #93370d; }
    .mc-hd { display: flex; align-items: center; gap: 8px; font-size: 16px; font-weight: 700; margin: 16px 0 8px; }
    tr.mc-void td { color: #6b7280; } tr.mc-void td.x { text-decoration: line-through; }
    /* the windows */
    .mc-win .modal-footer .btn { min-height: 44px; min-width: 110px; } .mc-who { background: #f8fafc; border-radius: 10px; padding: 10px 12px; margin-bottom: 10px; } .mc-who b { font-size: 17px; }
    .mc-i { border: 1px solid #e5e7eb; border-radius: 10px; padding: 12px; margin-bottom: 10px; } .mc-i .t { display: flex; flex-wrap: wrap; gap: 2px 10px; align-items: baseline; } .mc-i .t strong { font-size: 17px; } .mc-i .dose { font-size: 16px; font-weight: 700; color: #0e7490; }
    .mc-i .err { color: #b42318; font-weight: 600; margin-top: 8px; } .mc-i .askb { background: #fffaeb; border: 1px solid #fedf89; border-radius: 8px; padding: 10px; margin-top: 10px; color: #93370d; font-weight: 600; }
    .mc-ch { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; } .mc-ch label { margin: 0; font-weight: 600; cursor: pointer; border: 1px solid #d1d5db; border-radius: 22px; padding: 10px 16px; background: #fff; min-height: 44px; display: inline-flex; align-items: center; }
    .mc-ch input { position: absolute; opacity: 0; width: 1px; height: 1px; } .mc-ch label:has(input:checked) { border-color: #0e7490; background: #ecfeff; color: #155e75; box-shadow: inset 0 0 0 1px #0e7490; } .mc-ch label:has(input:focus-visible) { outline: 2px solid #0e7490; outline-offset: 2px; }
    .mc-ch label.g:has(input:checked) { background: #15803d; border-color: #15803d; color: #fff; } .mc-ch label.b:has(input:checked) { background: #b42318; border-color: #b42318; color: #fff; }
    .mc-hours { display: flex; flex-wrap: wrap; gap: 8px; } .mc-hours > span { display: inline-flex; } .mc-hours select { width: 92px; background: #fff; min-height: 42px; border: 1px solid #d1d5db; border-radius: 8px 0 0 8px; padding: 4px 8px; } .mc-hours button { border: 1px solid #d1d5db; border-left: 0; border-radius: 0 8px 8px 0; background: #f8fafc; min-width: 36px; }
    .mc-win .form-group > label { font-weight: 700; } .mc-win .alert { margin-bottom: 10px; }
    .mc-at { display: flex; align-items: center; gap: 6px; margin-top: 10px; } .mc-at select { width: auto; min-width: 74px; height: 44px; } .mc-x.off { color: #64748b; border-style: dashed; }
    @media (max-width: 600px) {
        .mc-d { flex-wrap: wrap; } .mc-w { flex-basis: calc(100% - 90px); } .mc-act { width: 100%; } .mc-act .btn { flex: 1 1 50%; } .mc-bar select { flex: 1 1 100%; } .mc-push { margin-left: 0; } .mc-all { width: 100%; white-space: normal; }
        .mc-win .modal-footer { display: flex; gap: 8px; } .mc-win .modal-footer .btn { flex: 1 1 50%; min-width: 0; white-space: normal; } .mc-mh .mc-tools { margin-left: 0; width: 100%; margin-top: 6px; }
    }
</style>
