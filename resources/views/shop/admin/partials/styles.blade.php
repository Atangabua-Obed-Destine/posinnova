<style>
.sp h1{font-size:22px;margin:0 0 4px;font-weight:700}
.sp-head{display:flex;flex-wrap:wrap;justify-content:space-between;gap:10px;align-items:flex-start;margin-bottom:12px}
.sp-head p{margin:0;color:#475467}
.sp-card{background:#fff;border:1px solid #eaecf0;border-radius:12px;padding:16px;margin-bottom:14px}
.sp-card h2{font-size:17px;margin:0 0 10px;font-weight:700}
.sp-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:40px;padding:0 14px;border-radius:9px;border:1px solid #d0d5dd;background:#fff;color:#344054;font-weight:600;cursor:pointer;text-decoration:none!important}
.sp-btn:hover{background:#f9fafb;color:#101828}
.sp-btn.pri{background:#0e7490;border-color:#0e7490;color:#fff}
.sp-btn.ok{background:#067647;border-color:#067647;color:#fff}
.sp-btn.warn{background:#fff;border-color:#fda29b;color:#b42318}
.sp-btn.big{min-height:48px;font-size:16px;padding:0 18px}
.sp-btn.sm{min-height:34px;padding:0 10px;font-size:13px}
.sp-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px}
.sp-tabs a .n{display:inline-block;min-width:22px;border-radius:999px;background:#f2f4f7;color:#344054;font-size:12px;padding:1px 6px;margin-left:4px}
.sp-tabs a.pri .n{background:rgba(255,255,255,.25);color:#fff}
.sp-tabs a .n.hot{background:#d92d20;color:#fff}
.sp-list{display:grid;gap:10px}
.sp-o{display:flex;gap:12px;align-items:center;flex-wrap:wrap;background:#fff;border:1px solid #eaecf0;border-radius:12px;padding:12px 14px;color:#101828;text-decoration:none!important}
.sp-o:hover{border-color:#0e7490}
.sp-o .num{font-size:24px;font-weight:900;color:#0e7490;min-width:64px}
.sp-o .who{flex:1;min-width:180px}
.sp-o .who b{font-size:15px}
.sp-o .who small{display:block;color:#475467}
.sp-o .amt{font-weight:800;font-size:16px;white-space:nowrap}
.sp-pill{display:inline-block;border-radius:999px;padding:2px 10px;font-size:12px;font-weight:700;background:#f2f4f7;color:#344054;white-space:nowrap}
.sp-pill.new{background:#e0f2fe;color:#075985}.sp-pill.accepted{background:#fef0c7;color:#93370d}.sp-pill.ready{background:#dcfae6;color:#067647}
.sp-pill.collected{background:#f2f4f7;color:#344054}.sp-pill.declined,.sp-pill.cancelled{background:#fee4e2;color:#b42318}
.sp-pill.paid{background:#dcfae6;color:#067647}.sp-pill.refund_due{background:#fee4e2;color:#b42318}
.sp-muted{color:#475467}
.sp-small{font-size:13px;color:#475467}
.sp-table{width:100%;border-collapse:collapse}
.sp-table th{font-size:12px;text-transform:uppercase;color:#475467;font-weight:600;padding:8px;border-bottom:1px solid #eaecf0;text-align:left}
.sp-table td{padding:10px 8px;border-bottom:1px solid #f2f4f7;vertical-align:middle}
.sp-table td.r,.sp-table th.r{text-align:right}
.sp-table tr.short td{background:#fffaeb}
.sp-table tr.zero td{background:#fef3f2}
.sp-qty{width:84px;height:40px;border:1px solid #d0d5dd;border-radius:8px;padding:0 8px;text-align:right;font-size:15px}
.sp-stock{font-size:12px;font-weight:600}
.sp-stock.ok{color:#067647}.sp-stock.low{color:#93370d}.sp-stock.out{color:#b42318}
.sp-note{border-radius:10px;padding:10px 12px;margin-bottom:12px}
.sp-note.blue{background:#eff8ff;border:1px solid #b2ddff}.sp-note.amber{background:#fffaeb;border:1px solid #fedf89}.sp-note.red{background:#fef3f2;border:1px solid #fecdca}.sp-note.green{background:#ecfdf3;border:1px solid #abefc6}
.sp-acts{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.sp-field{margin-bottom:12px}
.sp-field label{display:block;font-weight:600;margin-bottom:4px}
.sp-field .form-control{height:40px}
.sp-field textarea.form-control{height:auto}
.sp-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px}
.sp-check{display:flex;gap:8px;align-items:flex-start;margin:8px 0;font-weight:400!important}
.sp-check input{width:20px;height:20px;margin-top:1px;flex:none}
.sp-link{display:flex;gap:8px;align-items:center;flex-wrap:wrap;background:#f9fafb;border:1px solid #eaecf0;border-radius:10px;padding:10px 12px;font-family:monospace;word-break:break-all}
.sp-qr{width:140px;height:140px;border:1px solid #eaecf0;border-radius:10px;padding:6px;background:#fff}
.sp-tap{display:inline-flex;align-items:center;min-height:40px;padding:0 6px;margin:0 -6px}
.sp-big{font-size:40px;font-weight:900;color:#0e7490;line-height:1}
@media (max-width:600px){.sp-o .num{font-size:20px;min-width:52px}.sp-table th.hide-s,.sp-table td.hide-s{display:none}}
</style>
