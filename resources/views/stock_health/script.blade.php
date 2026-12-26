{{-- PosInnova: what both "Check the stock" pages share: a few products at a time, and what came of it in words. --}}
@php
    $kinds = ['done', 'counting', 'failed', 'stopped'];
    $one = array_combine($kinds, array_map(fn ($k) => __('stockbook.h_'.$k.'_1'), $kinds));
    $many = array_combine($kinds, array_map(fn ($k) => __('stockbook.h_'.$k.'_n'), $kinds));
@endphp
<script type="text/javascript">
    /* ':word' in a text becomes its value; the longest words first (':name' before ':n') */
    function shText(t, o) {
        $.each(Object.keys(o).sort(function (a, b) { return b.length - a.length; }), function (i, k) { t = t.split(':' + k).join('\u0001' + i + '\u0002'); });
        $.each(Object.keys(o).sort(function (a, b) { return b.length - a.length; }), function (i, k) { t = t.split('\u0001' + i + '\u0002').join(o[k]); });
        return t;
    }

    /* Sends the products to put right, a few at a time; step(n) after each lot. Ends with {done, counting, none, failed, stopped}. */
    function shFix(url, items, step) {
        var t = {done: 0, counting: 0, none: 0, failed: 0, stopped: 0}, all = items.slice(), end = $.Deferred();
        (function next(from, again) {
            if (from >= all.length) { end.resolve(t); return; }
            var lot = all.slice(from, from + {{ \App\Http\Controllers\StockHealthController::STEP }});
            $.ajax({url: url, method: 'POST', dataType: 'json', data: {items: lot, _token: $('meta[name="csrf-token"]').attr('content')}}).done(function (r) {
                $.each(['done', 'counting', 'none', 'failed'], function (i, k) { t[k] += r[k] || 0; });
                step(from + lot.length);
                next(from + lot.length, 0);
            }).fail(function () {
                if (again < 2) { window.setTimeout(function () { next(from, again + 1); }, 2000); } else { t.stopped = all.length - from; end.resolve(t); }
            });
        })(0, 0);

        return end.promise();
    }

    function shSay(t) {
        var one = @json($one), many = @json($many), out = [];
        $.each(@json($kinds), function (i, k) { if (t[k]) { out.push(shText(t[k] === 1 ? one[k] : many[k], {n: t[k]})); } });

        return out.length ? out.join(' ') : @json(__('stockbook.nothing'));
    }
</script>
