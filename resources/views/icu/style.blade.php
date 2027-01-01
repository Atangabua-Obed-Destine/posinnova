@include('acts.style')
<style>
    .ic-now { display: grid; grid-template-columns: repeat(auto-fill, minmax(104px, 1fr)); gap: 8px; } .ic-now div { border: 1px solid #e5e7eb; border-radius: 10px; padding: 8px 10px; background: #fff; } .ic-now b { display: block; font-size: 19px; line-height: 1.2; color: #111827; overflow-wrap: anywhere; } .ic-now span { font-size: 12.5px; color: #475569; }
    .ic-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; } table.ic { border-collapse: collapse; font-size: 12.5px; white-space: nowrap; } table.ic th, table.ic td { border: 1px solid #e5e7eb; padding: 4px 6px; text-align: center; } table.ic th:first-child { position: sticky; left: 0; background: #f8fafc; text-align: left; font-weight: 600; z-index: 1; } table.ic tr.h th { background: #ecfeff; color: #155e75; }
    .ic-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0 12px; } @media (max-width: 560px) { .ic-3 { grid-template-columns: 1fr 1fr; } }
    .ic-bad { margin: 0; padding-left: 20px; color: #b42318; font-weight: 600; } .ic-bad li { padding: 2px 0; }
</style>
