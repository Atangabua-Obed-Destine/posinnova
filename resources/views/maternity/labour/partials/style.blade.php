{{-- PosInnova labour ward: the shared look (chips, cards, the partograph) --}}
<style>
    .lb-chips { display: flex; flex-wrap: wrap; gap: 8px; }
    .lb-chip { margin: 0; cursor: pointer; font-weight: normal; }
    .lb-chip input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .lb-chip span { display: inline-block; min-height: 42px; line-height: 40px; padding: 0 14px; border-radius: 999px; border: 1px solid #d0d5dd; background: #fff; font-weight: 600; color: #344054; }
    .lb-chip input:checked + span { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
    .lb-chip.bad input:checked + span { background: #b42318; border-color: #b42318; }
    .lb-chip input:focus-visible + span { outline: 3px solid rgba(29, 78, 216, .35); }
    .lb-sec { border: 1px solid #e4e7ec; border-radius: 10px; padding: 12px 14px 4px; margin-bottom: 12px; background: #fff; }
    .lb-sec > h4 { margin: 0 0 10px; font-size: 16px; font-weight: 700; color: #101828; }
    .lb-sec .form-group > label { display: block; font-weight: 600; }
    .lb-last { color: #667085; font-size: 12px; font-weight: normal; margin-left: 6px; }
    .lb-num { max-width: 150px; font-size: 18px; height: 44px; }
    .lb-bp { display: flex; align-items: center; gap: 6px; } .lb-bp input { max-width: 100px; }
    .lb-card { border: 1px solid #e4e7ec; border-left: 6px solid #12b76a; border-radius: 10px; padding: 12px 14px; margin-bottom: 12px; background: #fff; }
    .lb-card.warn { border-left-color: #f79009; } .lb-card.danger { border-left-color: #d92d20; background: #fffbfa; }
    .lb-card h3 { margin: 0 0 4px; font-size: 18px; font-weight: 700; } .lb-card h3 a { color: #101828; }
    .lb-meta { color: #475467; margin: 2px 0; }
    .lb-signs { margin: 6px 0; padding: 0; list-style: none; }
    .lb-signs li { margin: 2px 0; font-weight: 600; } .lb-signs li.danger { color: #b42318; } .lb-signs li.warn { color: #b54708; }
    .lb-due { display: inline-block; padding: 3px 10px; border-radius: 999px; font-weight: 700; font-size: 13px; margin: 2px 4px 2px 0; background: #ecfdf3; color: #067647; }
    .lb-due.now { background: #fffaeb; color: #b54708; } .lb-due.late { background: #fef3f2; color: #b42318; }
    .lb-place { display: inline-block; padding: 2px 9px; border-radius: 6px; font-size: 12px; font-weight: 700; background: #f2f4f7; color: #344054; }
    .lb-place.alert { background: #fffaeb; color: #b54708; } .lb-place.action { background: #fef3f2; color: #b42318; } .lb-place.full { background: #eff8ff; color: #175cd3; } .lb-place.ok { background: #ecfdf3; color: #067647; }
    .lb-btns { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
    .lb-btns .btn { min-height: 42px; line-height: 28px; font-weight: 600; }
    .lb-graph { overflow-x: auto; -webkit-overflow-scrolling: touch; border: 1px solid #e4e7ec; border-radius: 8px; background: #fff; }
    .lb-graph svg { display: block; min-width: 760px; width: 100%; height: auto; font-family: Arial, sans-serif; }
    .lb-save { position: sticky; bottom: 0; background: rgba(255, 255, 255, .96); padding: 10px 0; border-top: 1px solid #e4e7ec; z-index: 5; }
    .lb-save .btn { min-height: 46px; font-size: 16px; font-weight: 700; padding-left: 26px; padding-right: 26px; }
    tr.lb-struck td:not(.why) { text-decoration: line-through; color: #98a2b3; }
    .lb-bad { color: #b42318; font-weight: 700; }
    @media (max-width: 767px) {
        .lb-card h3 { font-size: 17px; }
        .lb-btns .btn { flex: 1 1 auto; }
        .lb-tbl td, .lb-tbl th { font-size: 13px; }
        /* what was found wraps on a phone instead of running off the screen */
        .table-responsive > .lb-tbl > tbody > tr > td:not(:first-child) { white-space: normal; min-width: 150px; }
    }
</style>
