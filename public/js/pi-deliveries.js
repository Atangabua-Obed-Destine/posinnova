/* PosInnova: "Deliveries to make" on the home page: on my way, delivered (home/partials/deliveries_card). */
(function () {
    'use strict';
    var card = document.getElementById('home_deliveries');
    if (!card) return;

    function part(row, name) { return row.querySelector('[data-part=' + name + ']'); }

    function say(ok, msg) {
        if (window.toastr) toastr[ok ? 'success' : 'error'](msg);
    }

    // one less on a counter ("3", "2 late"); at nothing it goes away
    function less(el) {
        if (!el) return;
        var n = parseInt(el.textContent, 10) - 1;
        if (n > 0) el.textContent = el.textContent.replace(/\d+/, n); else el.remove();
    }

    function save(row, data, then) {
        var buttons = row.querySelectorAll('button');
        buttons.forEach(function (b) { b.disabled = true; });
        var body = new URLSearchParams(data);
        body.append('_method', 'PUT');
        fetch(card.dataset.url + '/' + row.dataset.id, {
            method: 'POST', credentials: 'same-origin', body: body,
            headers: {'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}
        }).then(function (r) { return r.ok ? r.json() : null; }).catch(function () { return null; }).then(function (r) {
            buttons.forEach(function (b) { b.disabled = false; });
            if (r && Number(r.success) === 1) then(); else say(false, (r && r.msg) || card.dataset.fail);
        });
    }

    card.addEventListener('click', function (e) {
        var b = e.target.closest('[data-do]');
        if (!b) return;
        var row = b.closest('.dv-row'), what = b.dataset.do;
        if (what === 'ask' || what === 'back') {
            part(row, 'ask').hidden = what === 'back';
            part(row, 'buttons').hidden = what === 'ask';
            part(row, 'buttons').style.display = what === 'ask' ? 'none' : '';
            if (what === 'ask') row.querySelector('input').focus();
        } else if (what === 'way') {
            save(row, {shipping_status: 'shipped'}, function () {
                row.querySelector('.dv-tag.way').hidden = false;
                b.remove();
                say(true, card.dataset.way);
            });
        } else if (what === 'done') {
            save(row, {shipping_status: 'delivered', delivered_to: row.querySelector('input').value.trim()}, function () {
                less(card.querySelector('.dv-n:not(.late)'));
                if (row.classList.contains('late')) less(card.querySelector('.dv-n.late'));
                row.remove();
                say(true, card.dataset.done);
                if (!card.querySelector('.dv-row')) location.reload();
            });
        }
    });
})();
