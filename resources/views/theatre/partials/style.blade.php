@include('medicine_chart.partials.style')
<style>
    .th-page { max-width: 1180px; padding-bottom: 110px; }
    .th-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 14px 16px; margin-bottom: 12px; } .th-card.now { border: 2px solid #0e7490; } .th-card.warn { border-color: #fecdca; background: #fffbfa; }
    .th-card h3 { margin: 0; font-size: 16.5px; font-weight: 700; display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; } .th-card h3 .go { margin-left: auto; display: flex; gap: 6px; flex-wrap: wrap; } .th-card h3 .btn { min-height: 40px; font-weight: 600; } .th-card p { margin: 6px 0 0; }
    .th-dot { flex: none; width: 30px; height: 30px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: #e2e8f0; color: #334155; font-size: 14px; font-weight: 700; }
    .th-dot.ok { background: #15803d; color: #fff; } .th-dot.on { background: #0e7490; color: #fff; } .th-dot.bad { background: #b42318; color: #fff; }
    .th-later { color: #64748b; } .th-sub { color: #4b5563; font-weight: 400; font-size: 13.5px; }
    .th-big { font-size: 21px; font-weight: 700; color: #111827; } .th-op { font-size: 18px; font-weight: 700; }
    .th-tag { display: inline-flex; align-items: center; gap: 5px; border-radius: 7px; padding: 3px 9px; font-size: 13px; font-weight: 700; background: #f1f5f9; color: #334155; border: 1px solid #e2e8f0; }
    .th-tag.emergency, .th-tag.r { background: #b42318; border-color: #b42318; color: #fff; } .th-tag.urgent { background: #fffaeb; color: #93370d; border-color: #fedf89; } .th-tag.side { background: #1e3a8a; border-color: #1e3a8a; color: #fff; } .th-tag.ok { background: #ecfdf3; color: #14532d; border-color: #abefc6; } .th-tag.run { background: #0e7490; border-color: #0e7490; color: #fff; }
    .th-warn { background: #fef3f2; border: 1px solid #fecdca; color: #912018; border-radius: 10px; padding: 10px 14px; margin-bottom: 12px; font-weight: 600; } .th-warn ul { margin: 0; padding-left: 18px; }
    .th-ans { margin: 8px 0 0; padding: 0; list-style: none; } .th-ans li { display: flex; gap: 8px; padding: 5px 0; border-top: 1px solid #eef2f6; } .th-ans li span:first-child { flex: 1 1 auto; } .th-ans b { white-space: nowrap; } .th-ans b.bad { color: #b42318; }
    .th-card details > summary { cursor: pointer; color: #0e7490; font-weight: 600; padding: 8px 0 2px; }
    .th-q { border: 1px solid #e5e7eb; border-radius: 10px; padding: 11px 12px; margin-bottom: 9px; } .th-q .q { font-weight: 700; font-size: 15px; } .th-q.miss { border-color: #b42318; } .th-q .mc-ch { margin-top: 8px; } .th-q input[type=text] { margin-top: 8px; }
    .th-win .err, .th-form .err { color: #b42318; font-weight: 600; margin-top: 5px; } .th-win .err:empty, .th-form .err:empty { display: none; }
    .th-win .modal-footer .btn { min-height: 44px; min-width: 110px; } .th-askbox { background: #fffaeb; border: 1px solid #fedf89; border-radius: 10px; padding: 12px; margin: 10px 0; color: #7a2e0e; } .th-askbox ul { margin: 0 0 6px; padding-left: 18px; font-weight: 700; }
    .th-facts dt { color: #4b5563; font-weight: 600; font-size: 13px; margin-top: 9px; } .th-facts dd { margin: 0; font-size: 15px; overflow-wrap: anywhere; } .th-facts dt:first-child { margin-top: 0; }
    .th-row { display: flex; gap: 14px; align-items: flex-start; background: #fff; border: 1px solid #e5e7eb; border-left: 5px solid #cbd5e1; border-radius: 12px; padding: 12px 14px; margin-bottom: 10px; color: #111827; } .th-row:hover, .th-row:focus { color: #111827; box-shadow: 0 0 0 2px #a5f3fc; text-decoration: none; }
    .th-row.emergency { border-left-color: #b42318; } .th-row.run { border-left-color: #0e7490; } .th-row.ok { border-left-color: #15803d; } .th-row.off { opacity: .75; }
    .th-row .h { flex: none; width: 62px; font-size: 19px; font-weight: 700; } .th-row .m { flex: 1 1 auto; min-width: 0; } .th-row .m > div { margin-top: 2px; } .th-row .x { flex: none; text-align: right; max-width: 38%; }
    .th-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 12px; } .th-bar .btn { min-height: 42px; display: inline-flex; align-items: center; gap: 7px; } .th-bar .push { margin-left: auto; }
    .th-win .row .form-group { margin-bottom: 10px; } .th-form .form-control, .th-win .form-control { min-height: 42px; } .th-tbl { width: 100%; } .th-tbl td, .th-tbl th { padding: 6px 8px; border-bottom: 1px solid #eef2f6; text-align: left; vertical-align: top; }
    @media (max-width: 600px) { .th-row { flex-wrap: wrap; gap: 4px 10px; } .th-row .m { flex-basis: calc(100% - 80px); } .th-row .x { max-width: 100%; text-align: left; padding-left: 72px; } .th-card h3 .go { margin-left: 0; width: 100%; } .th-card h3 .go .btn { flex: 1 1 auto; } .th-bar .push { margin-left: 0; } .th-win .modal-footer { display: flex; gap: 8px; } .th-win .modal-footer .btn { flex: 1 1 50%; min-width: 0; white-space: normal; } }
</style>
