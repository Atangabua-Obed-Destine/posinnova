{{-- PosInnova halls: the shared look (ht-, pr-) plus the calendar and the hall cards (hl-) --}}
@include('pressing.partials.styles')
<style>
.hl-st { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; white-space: nowrap; }
.hl-st-request { background: #fee4e2; color: #b42318; } .hl-st-quote { background: #f2f4f7; color: #475467; } .hl-st-held { background: #fef0c7; color: #93370d; }
.hl-st-confirmed { background: #e5f4e4; color: #067647; } .hl-st-done { background: #e7f1fb; color: #1849a9; } .hl-st-cancelled, .hl-st-closed { background: #eaecf0; color: #475467; }
.hl-cols { display: grid; grid-template-columns: minmax(0, 2.2fr) minmax(280px, 1fr); gap: 16px; align-items: start; }
.hl-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; }
.hl-bar h2 { margin: 0; font-size: 19px; text-transform: capitalize; }
.hl-nav { display: flex; gap: 6px; align-items: center; }
.hl-nav .ht-btn { min-width: 42px; }
.hl-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
.hl-chips .dot { width: 10px; height: 10px; border-radius: 50%; margin-right: 7px; flex: none; }
.hl-cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); border: 1px solid #eaecf0; border-radius: 12px; overflow: hidden; background: #eaecf0; gap: 1px; }
.hl-cal .wd { background: #f9fafb; font-size: 12px; font-weight: 700; color: #475467; padding: 8px; text-transform: capitalize; }
.hl-day { background: #fff; min-height: 104px; padding: 6px; display: flex; flex-direction: column; gap: 4px; position: relative; min-width: 0; }
.hl-day.off { background: #fcfcfd; } .hl-day.off .nb { color: #667085; font-weight: 500; }
.hl-day.today { box-shadow: inset 0 0 0 2px #1d4ed8; }
.hl-day .top { display: flex; justify-content: space-between; align-items: center; min-height: 26px; }
.hl-day .nb { font-size: 13px; font-weight: 700; color: #344054; padding-left: 2px; }
.hl-day .nb .w { display: none; }
.hl-add { width: 26px; height: 26px; border-radius: 7px; border: 1px solid #d0d5dd; color: #344054 !important; background: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 16px; font-weight: 700; text-decoration: none !important; opacity: 0; }
.hl-day:hover .hl-add, .hl-add:focus-visible { opacity: 1; }
.hl-ev { display: block; border-radius: 7px; padding: 4px 7px; font-size: 12px; line-height: 1.3; color: #fff !important; background: var(--c); border: 1px solid var(--c); text-decoration: none !important; min-width: 0; overflow-wrap: anywhere; }
.hl-ev strong { display: block; font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.hl-ev:hover { filter: brightness(1.12); }
.hl-ev.held { background: #fff; color: #101828 !important; border: 2px dashed var(--c); }
.hl-ev.closed { background: #475467; border-color: #475467; }
.hl-leg { display: flex; flex-wrap: wrap; gap: 16px; margin-top: 10px; font-size: 13px; color: #475467; }
.hl-leg i { display: inline-block; width: 16px; height: 12px; border-radius: 4px; margin-right: 6px; vertical-align: -1px; }
.hl-item { display: block; padding: 11px 0; border-bottom: 1px solid #f2f4f7; color: #101828 !important; text-decoration: none !important; }
.hl-item:last-child { border-bottom: 0; padding-bottom: 0; } .hl-item:first-child { padding-top: 0; }
.hl-item:hover strong { color: #1849a9; }
.hl-item .r1 { display: flex; justify-content: space-between; gap: 8px; align-items: center; }
.hl-item .r1 strong { overflow: hidden; text-overflow: ellipsis; }
.hl-item .r2 { color: #475467; font-size: 13px; margin-top: 2px; }
.hl-item .r3 { font-size: 13px; font-weight: 700; color: #b42318; margin-top: 2px; } .hl-item .r3.ok { color: #067647; }
.hl-seg { display: flex; flex-wrap: wrap; gap: 8px; }
.hl-seg label { margin: 0; position: relative; } .hl-seg input { position: absolute; opacity: 0; }
.hl-seg span { display: inline-flex; flex-direction: column; justify-content: center; min-height: 48px; padding: 5px 15px; border-radius: 10px; border: 1px solid #d0d5dd; background: #fff; font-weight: 700; font-size: 14px; cursor: pointer; color: #101828; }
.hl-seg span small { font-weight: 500; font-size: 12px; color: #475467; }
.hl-seg input:checked + span { background: #1d4ed8; border-color: #1d4ed8; color: #fff; } .hl-seg input:checked + span small { color: #dbeafe; }
.hl-seg input:focus-visible + span, .hl-pick input:focus-visible + .in { outline: 3px solid #84adff; outline-offset: 2px; }
.hl-pick { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 12px; }
.hl-pick label { margin: 0; position: relative; font-weight: 400; } .hl-pick input { position: absolute; opacity: 0; }
.hl-pick .in { display: flex; flex-direction: column; height: 100%; border-radius: 12px; border: 2px solid #1d2939; background: #1d2939; color: #fff; cursor: pointer; overflow: hidden; }
.hl-pick .bd { padding: 12px 14px; flex: 1; display: flex; flex-direction: column; gap: 3px; }
.hl-pick .nm { font-size: 17px; font-weight: 700; } .hl-pick .sb { font-size: 13px; color: #d0d5dd; } .hl-pick .pr { font-weight: 700; margin-top: 4px; }
.hl-pick .ft { padding: 8px 12px; font-size: 13px; font-weight: 700; background: #475467; color: #fff; }
.hl-pick .ft.yes { background: #32d583; color: #053321; } .hl-pick .ft.no { background: #fda29b; color: #55160c; }
.hl-pick input:checked + .in { box-shadow: 0 0 0 3px #fff, 0 0 0 6px #4f46e5; }
.hl-x { display: grid; grid-template-columns: minmax(0, 1fr) 110px 110px; gap: 10px; align-items: center; padding: 9px 0; border-bottom: 1px solid #f2f4f7; }
.hl-x:last-of-type { border-bottom: 0; } .hl-x .nm { font-weight: 600; } .hl-x .am { text-align: right; font-weight: 700; font-variant-numeric: tabular-nums; }
.hl-sum .ht-row strong { font-variant-numeric: tabular-nums; white-space: nowrap; }
.hl-sum .tot { font-size: 19px; font-weight: 700; border-top: 2px solid #101828; border-bottom: 0; padding-top: 11px; margin-top: 4px; }
.hl-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 14px 18px; margin: 0; }
.hl-facts dt { font-size: 12.5px; color: #667085; font-weight: 600; } .hl-facts dd { margin: 2px 0 0; font-weight: 600; overflow-wrap: anywhere; }
.hl-do > details { border: 1px solid #d0d5dd; border-radius: 10px; margin-bottom: 9px; background: #fff; }
.hl-do > details > summary { cursor: pointer; list-style: none; padding: 12px 14px; font-weight: 700; display: flex; justify-content: space-between; align-items: center; min-height: 46px; }
.hl-do > details > summary::-webkit-details-marker { display: none; } .hl-do > details > summary::after { content: '+'; font-size: 19px; color: #475467; } .hl-do > details[open] > summary::after { content: '–'; }
.hl-do > details > div { padding: 0 14px 14px; } .hl-do > details.main { border: 2px solid #1d4ed8; } .hl-do > details.main > summary { color: #1d4ed8; }
.hl-do > details.bad > summary { color: #b42318; }
.hl-hist { list-style: none; margin: 0; padding: 0; } .hl-hist li { padding: 8px 0; border-bottom: 1px solid #f2f4f7; } .hl-hist li:last-child { border-bottom: 0; } .hl-hist small { display: block; color: #667085; }
.hl-radio { display: flex; gap: 10px; align-items: flex-start; border: 1px solid #d0d5dd; border-radius: 10px; padding: 12px; margin: 0 0 9px; font-weight: 400; cursor: pointer; }
.hl-radio input[type=radio] { width: 20px; height: 20px; margin: 1px 0 0; flex: none; } .hl-radio:has(input[type=radio]:checked) { border: 2px solid #1d4ed8; padding: 11px; background: #f5f8ff; }
.hl-price td .ht-in { min-width: 104px; }
.hl-tl { display: flex; gap: 9px; align-items: center; min-height: 40px; font-weight: 600; margin: 0; } .hl-tl input { width: 20px; height: 20px; margin: 0; flex: none; }
@media (max-width: 991px) { .hl-cols { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 760px) {
    .hl-cal { grid-template-columns: minmax(0, 1fr); } .hl-cal .wd, .hl-day.off, .hl-day.none { display: none; }
    .hl-day.none.today { display: flex; } .hl-day { min-height: 0; padding: 10px; } .hl-day .nb { font-size: 14px; text-transform: capitalize; } .hl-day .nb .w { display: inline; }
    .hl-add { opacity: 1; width: 38px; height: 38px; } .hl-ev { font-size: 14px; padding: 9px 11px; } .hl-ev strong { white-space: normal; }
    .hl-x { grid-template-columns: minmax(0, 1fr) 90px; } .hl-x .am { grid-column: 1 / -1; text-align: left; }
    .hl-seg label { flex: 1 1 130px; } .hl-seg span { width: 100%; }
    .ht table.hl-stack thead { display: none; } .ht table.hl-stack, .ht table.hl-stack tbody, .ht table.hl-stack tr, .ht table.hl-stack td { display: block; width: 100%; }
    .ht table.hl-stack tr { border: 1px solid #eaecf0; border-radius: 10px; padding: 10px 12px; margin-bottom: 10px; } .ht table.hl-stack td { border: 0; padding: 4px 0; text-align: left; }
    .ht table.hl-stack td[data-l]::before { content: attr(data-l); display: block; font-size: 12px; color: #667085; font-weight: 600; } .ht table.hl-stack td.num { text-align: left; }
    .ht table.hl-price { min-width: 0; }
}
</style>
