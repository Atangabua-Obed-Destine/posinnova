<style>
    .sh-lead{max-width:760px;margin:6px 0 0}
    .content.sh{max-width:1080px;margin-left:0;margin-right:auto}
    .sh-bar{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:12px}
    .sh-bar .form-control{width:auto;min-width:220px;max-width:100%}
    .sh-card{background:#fff;border:1px solid #e3e6ea;border-radius:12px;padding:16px 18px;margin-bottom:14px}
    .sh-card h3{margin:0 0 4px;font-size:17px;font-weight:700}
    .sh-card p{margin:0 0 4px;color:#5b6472;max-width:680px}
    .sh-card small{display:block;color:#5b6472;font-size:12.5px;font-weight:400}
    .sh-wait,.sh-all{display:flex;gap:12px;align-items:center;font-size:15px}
    .sh-wait>i,.sh-all>i{font-size:26px}
    .sh-card[hidden]{display:none}
    .sh-said{background:#fff8e6;border-color:#f0d9a0;color:#6b4700;font-weight:600}
    .sh-good,.sh-said.sh-good{background:#ecfdf3;border-color:#abefc6;color:#05603a}
    .sh-card.sh-good small{color:#05603a}
    .sh-sure{border-color:#9cc2f5;box-shadow:0 0 0 1px #9cc2f5}
    .sh-head{display:flex;flex-wrap:wrap;gap:10px 18px;justify-content:space-between;align-items:center;margin-bottom:8px}
    .sh-head>div{flex:1 1 320px}
    .sh-when{margin:0 0 10px}
    .sh-row{display:flex;flex-wrap:wrap;gap:8px 18px;align-items:center;border-top:1px solid #eef0f3;padding:10px 0}
    .sh-name{flex:1 1 260px;min-width:0;overflow-wrap:anywhere}
    .sh-figs{flex:0 1 auto;display:flex;flex-wrap:wrap;gap:2px 14px;align-items:baseline}
    .sh-sure .sh-figs{display:block;text-align:right}
    .sh-count{display:flex;gap:8px;align-items:center;margin:0}
    .sh-count label{margin:0;font-weight:600;white-space:nowrap}
    .sh-count .form-control{width:90px}
    .sh-row-done .sh-figs{color:#05603a}
    .sh-card .sh-more{padding-top:8px}
    .sh-kept summary{cursor:pointer;font-weight:600;display:list-item}
    .sh-kept summary+p{margin-top:8px}
    @media (max-width:767px){
        .sh-bar>*{flex:1 1 100%}
        .sh-head .btn{width:100%;white-space:normal}
        .sh-name,.sh-figs,.sh-count{flex-basis:100%}
        .sh-sure .sh-figs{text-align:left}
        .sh-count .form-control{flex:1 1 0;width:0;min-width:0;height:44px;font-size:16px}
        .sh-count .btn{flex:0 0 auto;height:44px;min-width:100px}
    }
</style>
