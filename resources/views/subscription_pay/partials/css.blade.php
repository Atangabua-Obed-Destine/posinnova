{{-- PosInnova: the look of the plan, payment and receipt pages --}}
<style>
    .sp-wrap { max-width: 1040px; margin: 0 auto; color: #101828; font-size: 15px; line-height: 1.5; }
    .sp-narrow { max-width: 620px; }
    .sp-card { background: #fff; border: 1px solid #e4e7ec; border-radius: 16px; padding: 18px; margin-bottom: 14px; }
    .sp-card h2 { margin: 0 0 10px; font-size: 18px; font-weight: 700; color: #101828; }
    .sp-muted { color: #475467; font-size: 14px; }
    .sp-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 14px; }
    .sp-plan { position: relative; display: flex; flex-direction: column; background: #fff; border: 1.5px solid #d0d5dd; border-radius: 16px; padding: 20px 18px 18px; text-align: left; }
    .sp-plan[hidden] { display: none; }
    .sp-plan.sp-pop { border-color: #0f766e; }
    .sp-plan.sp-cur { border-color: #175cd3; background: #f5faff; }
    .sp-tag { position: absolute; top: -11px; left: 16px; background: #0f766e; color: #fff !important; font-size: 12px; font-weight: 700; padding: 2px 10px; border-radius: 999px; }
    .sp-tag-cur { background: #175cd3; }
    .sp-plan h3 { margin: 0; font-size: 18px; font-weight: 700; color: #101828; }
    .sp-desc { margin: 4px 0 0; color: #475467; font-size: 14px; }
    .sp-price { margin: 12px 0; }
    .sp-price b { font-size: 26px; font-weight: 800; color: #101828; white-space: nowrap; }
    .sp-price span { color: #475467; font-size: 14px; white-space: nowrap; }
    .sp-price small { display: block; color: #475467; font-size: 13px; }
    .sp-plan ul { list-style: none; margin: 0 0 16px; padding: 0; flex: 1; }
    .sp-plan li { padding: 3px 0 3px 24px; position: relative; font-size: 14.5px; color: #344054; }
    .sp-plan li::before { content: '\2713'; position: absolute; left: 2px; color: #067647; font-weight: 700; }
    .sp-plan li.sp-more::before { content: ''; }
    .sp-more summary { cursor: pointer; color: #175cd3; font-weight: 600; }
    .sp-btn { display: flex; align-items: center; justify-content: center; gap: 8px; width: 100%; min-height: 48px; padding: 10px 16px; border: 0; border-radius: 12px; background: #0f766e; color: #fff !important; font-size: 16px; font-weight: 700; text-decoration: none !important; cursor: pointer; text-align: center; }
    .sp-btn:hover, .sp-btn:focus { background: #115e59; color: #fff !important; }
    .sp-btn:focus-visible { outline: 3px solid #f59e0b; outline-offset: 2px; }
    .sp-btn[disabled] { opacity: .65; cursor: wait; }
    .sp-btn.alt { background: #fff; color: #344054 !important; border: 1px solid #d0d5dd; }
    .sp-btn.alt:hover { background: #f9fafb; }
    .sp-tabs { display: inline-flex; gap: 4px; background: #e4e7ec; border-radius: 12px; padding: 4px; margin: 0 0 16px; }
    .sp-tabs button { border: 0; background: transparent; min-height: 40px; padding: 6px 16px; border-radius: 9px; font-weight: 600; font-size: 14.5px; color: #344054; cursor: pointer; white-space: nowrap; }
    .sp-tabs button.on { background: #fff; color: #101828; box-shadow: 0 1px 2px rgba(16, 24, 40, .15); }
    .sp-steps { display: flex; gap: 6px; list-style: none; margin: 0 0 16px; padding: 0; justify-content: center; flex-wrap: wrap; }
    .sp-steps li { display: flex; align-items: center; gap: 6px; font-size: 14px; color: #475467; font-weight: 600; }
    .sp-steps li + li::before { content: ''; width: 22px; height: 2px; background: #d0d5dd; margin-right: 2px; }
    .sp-steps i { width: 24px; height: 24px; border-radius: 50%; background: #e4e7ec; color: #344054; font-style: normal; font-size: 13px; display: inline-flex; align-items: center; justify-content: center; }
    .sp-steps .done i { background: #067647; color: #fff; } .sp-steps .now i { background: #101828; color: #fff; } .sp-steps .now { color: #101828; }
    .sp-sum { width: 100%; border-collapse: collapse; }
    .sp-sum td { padding: 7px 0; vertical-align: top; border-bottom: 1px solid #f2f4f7; } .sp-sum td:first-child { color: #475467; padding-right: 12px; }
    .sp-sum td:last-child { text-align: right; font-weight: 600; } .sp-sum td small { display: block; color: #475467; font-weight: 400; font-size: 13px; }
    .sp-sum tr.tot td { border-bottom: 0; padding-top: 12px; font-size: 20px; font-weight: 800; color: #101828; } .sp-sum tr.tot td:last-child { white-space: nowrap; }
    .sp-mm { display: flex; gap: 8px; margin-bottom: 10px; } .sp-mm span { padding: 5px 12px; border-radius: 8px; font-weight: 800; font-size: 13.5px; }
    .sp-mm .mtn { background: #ffcc00; color: #101828; } .sp-mm .om { background: #111; color: #ff9d47; }
    .sp-note { background: #f9fafb; border: 1px solid #e4e7ec; border-radius: 12px; padding: 10px 12px; font-size: 14px; color: #344054; margin: 10px 0; }
    .sp-note.warn { background: #fffaeb; border-color: #fedf89; color: #7a2e0e; } .sp-note.bad { background: #fef3f2; border-color: #fecdca; color: #912018; } .sp-note.good { background: #ecfdf3; border-color: #abefc6; color: #05603a; }
    .sp-now { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; justify-content: space-between; }
    .sp-now h2 { margin: 0; font-size: 21px; } .sp-now .sp-btn { width: auto; min-width: 170px; }
    .sp-chip { display: inline-block; border-radius: 999px; padding: 2px 10px; font-size: 13px; font-weight: 700; background: #ecfdf3; color: #05603a; } .sp-chip.warn { background: #fffaeb; color: #93370d; } .sp-chip.bad { background: #fef3f2; color: #912018; } .sp-chip.grey { background: #f2f4f7; color: #344054; }
    .sp-result { text-align: center; } .sp-result .ic { width: 68px; height: 68px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 30px; margin: 4px auto 12px; background: #ecfdf3; color: #067647; }
    .sp-result .ic.bad { background: #fef3f2; color: #b42318; } .sp-result .ic.wait { background: #eff8ff; color: #175cd3; }
    .sp-result h1 { margin: 0 0 6px; font-size: 23px; font-weight: 800; color: #101828; } .sp-result p { margin: 0 0 10px; }
    .sp-acts { display: flex; flex-direction: column; gap: 10px; margin-top: 16px; }
    .sp-spin { animation: spSpin 1.2s linear infinite; } @keyframes spSpin { to { transform: rotate(360deg); } }
    @media (prefers-reduced-motion: reduce) { .sp-spin { animation: none; } }
    .sp-row { display: flex; gap: 8px; } .sp-row .form-control { min-height: 44px; } .sp-row .sp-btn { width: auto; min-height: 44px; font-size: 15px; }
    details.sp-fold > summary { cursor: pointer; font-weight: 600; color: #175cd3; min-height: 32px; }
    .sp-table { width: 100%; border-collapse: collapse; font-size: 14px; } .sp-table th { text-align: left; color: #475467; font-weight: 600; padding: 8px 10px 8px 0; border-bottom: 1px solid #e4e7ec; } .sp-table td { padding: 10px 10px 10px 0; border-bottom: 1px solid #f2f4f7; vertical-align: top; }
    @media (max-width: 600px) {
        .sp-card { padding: 15px; } .sp-sum tr.tot td { font-size: 17px; } .sp-now .sp-btn { width: 100%; }
        .sp-table thead { display: none; } .sp-table tr { display: block; border-bottom: 1px solid #e4e7ec; padding: 8px 0; } .sp-table td { display: flex; justify-content: space-between; gap: 12px; border: 0; padding: 4px 0; text-align: right; } .sp-table td::before { content: attr(data-l); color: #475467; text-align: left; }
    }
</style>
