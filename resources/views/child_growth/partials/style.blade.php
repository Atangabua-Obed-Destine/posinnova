{{-- PosInnova child growth: the look added to the labour ward's (lb-*) --}}
<style>
    .gr-h { font-size: 18px; font-weight: 700; margin-top: 22px; }
    .gr-plan { display: inline-block; margin-left: 6px; padding: 2px 9px; border-radius: 6px; font-size: 12px; font-weight: 700; background: #eff8ff; color: #175cd3; vertical-align: 3px; }
    .gr-plan.otp, .gr-plan.admit { background: #fef3f2; color: #b42318; } .gr-plan.tsfp { background: #fffaeb; color: #b54708; }
    .gr-z { display: inline-block; padding: 2px 8px; border-radius: 6px; font-weight: 700; font-size: 13px; background: #ecfdf3; color: #067647; margin: 2px 4px 2px 0; }
    .gr-z.warn { background: #fffaeb; color: #b54708; } .gr-z.danger { background: #fef3f2; color: #b42318; } .gr-z.none { background: #f2f4f7; color: #475467; }
    .gr-tape { display: inline-block; padding: 2px 10px; border-radius: 999px; font-weight: 700; font-size: 13px; color: #fff; }
    .gr-tape.red { background: #d92d20; } .gr-tape.yellow { background: #fdb022; color: #101828; } .gr-tape.green { background: #12b76a; }
    .gr-chart { margin-bottom: 14px; } .gr-chart-t { font-weight: 700; margin: 0 0 6px; }
    .gr-tabs { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
    .gr-tabs button { min-height: 38px; border-radius: 999px; border: 1px solid #d0d5dd; background: #fff; padding: 0 14px; font-weight: 600; }
    .gr-tabs button.on { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
    .gr-sup { display: flex; flex-wrap: wrap; gap: 8px 18px; margin: 6px 0; }
    .gr-sup span.due { color: #b54708; font-weight: 700; }
    .lb-tick { font-weight: 600; display: flex; align-items: center; gap: 10px; min-height: 40px; margin: 0; } .lb-tick input { width: 22px; height: 22px; margin: 0; flex: none; }
    .gr-live { border: 2px solid #1d4ed8; border-radius: 10px; padding: 8px 12px; margin: 8px 0; background: #f5f8ff; display: none; }
    .gr-live b { font-size: 16px; }
    /* long choices wrap as a rounded box, not a tall pill */
    .lb-chips .lb-chip span { line-height: 1.3; padding-top: 10px; padding-bottom: 10px; white-space: normal; }
    .lb-chips .lb-chip { max-width: 100%; }
    @media (max-width: 600px) { .lb-chips .lb-chip span { border-radius: 14px; } }
</style>
