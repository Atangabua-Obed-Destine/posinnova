@include('theatre.partials.style')
<style>
    .ox-card h3 a:hover { text-decoration: underline; } .ox-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin: 10px 0 4px; } .ox-3 > div { background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 10px; padding: 8px 12px; min-width: 0; }
    .ox-3 small { display: block; color: #4b5563; font-weight: 600; } .ox-3 b { display: block; font-size: 18px; } .ox-3 span { color: #4b5563; font-size: 13px; overflow-wrap: anywhere; }
    .ox-al { display: flex; gap: 8px; align-items: baseline; border-radius: 9px; padding: 9px 12px; margin-top: 8px; font-weight: 600; } .ox-al.r { background: #fef3f2; border: 1px solid #fecdca; color: #912018; } .ox-al.a { background: #fffaeb; border: 1px solid #fedf89; color: #7a2e0e; }
    .ox-tip { color: #155e75; font-weight: 600; } .ox-acts { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; } .ox-acts .btn { min-height: 44px; display: inline-flex; align-items: center; gap: 7px; white-space: normal; }
    .ox-src label { display: flex; gap: 10px; align-items: center; justify-content: space-between; border: 1px solid #d1d5db; border-radius: 10px; padding: 9px 12px; margin: 6px 0 0; cursor: pointer; font-weight: 400; min-height: 48px; } .ox-src label b { display: block; } .ox-src label small { color: #4b5563; } .ox-src label .t { text-align: right; flex: none; max-width: 46%; } .ox-src label .t.bad { color: #b42318; font-weight: 700; }
    .ox-src input { position: absolute; opacity: 0; width: 1px; height: 1px; } .ox-src label:has(input:checked) { border-color: #0e7490; background: #ecfeff; box-shadow: inset 0 0 0 1px #0e7490; } .ox-src label:has(input:focus-visible) { outline: 2px solid #0e7490; outline-offset: 2px; }
    .ox-src .g { font-weight: 700; margin-top: 12px; color: #374151; } .ox-src details summary { cursor: pointer; color: #0e7490; font-weight: 600; padding: 10px 0 2px; }
    .ox-num { display: flex; align-items: center; gap: 8px; } .ox-num input { max-width: 120px; font-size: 18px; font-weight: 700; } .ox-row { display: flex; flex-wrap: wrap; gap: 0 16px; } .ox-row > .form-group { flex: 1 1 130px; }
    .ox-tbl { width: 100%; } .ox-tbl td, .ox-tbl th { padding: 9px 8px; border-bottom: 1px solid #eef2f6; vertical-align: middle; text-align: left; } .ox-tbl .btn { min-height: 40px; } .ox-tbl td.a { text-align: right; }
    @media (max-width: 600px) {
        .ox-3 { grid-template-columns: 1fr; } .ox-3 > div { display: grid; grid-template-columns: 1fr auto; gap: 0 10px; align-items: baseline; } .ox-3 > div span { grid-column: 1 / -1; } .ox-acts .btn { flex: 1 1 46%; justify-content: center; }
        .ox-tbl thead { display: none; } .ox-tbl tr { display: block; border: 1px solid #e5e7eb; border-radius: 10px; margin-bottom: 8px; padding: 6px; } .ox-tbl td { display: block; border: 0; padding: 4px 6px; } .ox-tbl td.a { text-align: left; } .ox-tbl td .btn { margin-top: 4px; }
    }
    .ox-win .ox-who { margin-bottom: 12px; } .ox-win .ox-goal { margin: 6px 0 14px; } .ox-win .help-block { margin-bottom: 12px; }
    @media (max-width: 600px) { .ox-card h3 { position: relative; padding-right: 46px; min-height: 38px; } .ox-card h3 .go { position: absolute; right: 0; top: 0; width: auto; } .ox-card h3 .go .btn { width: auto; flex: none; } }
</style>
