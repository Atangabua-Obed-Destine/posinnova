/* PosInnova: an inventory count in progress at a branch (App\Utils\InventoryCountPause; layouts/partials/count_notice).
 *  - On the till (and the sale form, which share pos.js): when a product is added, a product being counted is warned
 *    about ("tell the counter"); a paused one is held: remove it, or a manager allows it for a few minutes (their own
 *    right, or their username and password typed here). The server refuses the sale anyway when nobody allowed it.
 *  - The notice's "Allow a paused product" for managers, on any page (dispensary, transfers, ...).
 */
(function () {
    'use strict';
    var C = window.PI_COUNT;
    if (! C || ! window.jQuery) return;
    var $ = window.jQuery;
    var cache = {};   // location -> {at, data}

    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }

    function watch(loc) {
        var c = cache[loc];
        if (c && Date.now() - c.at < 45000) return $.Deferred().resolve(c.data).promise();
        return $.getJSON(C.watch, { location_id: loc }).then(function (d) {
            cache[loc] = { at: Date.now(), data: d };
            return d;
        });
    }

    function has(list, v) { return (list || []).indexOf(parseInt(v, 10)) > -1; }

    function token() { return $('meta[name="csrf-token"]').attr('content') || ''; }

    function allow(loc, vid, user, pass) {
        return $.ajax({ url: C.allow, type: 'POST', dataType: 'json',
            data: { _token: token(), location_id: loc, variation_id: vid, username: user || '', password: pass || '' } });
    }

    // ---------------------------------------------------------------- a small modal of our own
    function modal(title, bodyHtml, buttons) {
        $('#pi_cw_modal').remove();
        var foot = buttons.map(function (b, i) {
            return '<button type="button" class="btn ' + b.cls + '" data-i="' + i + '">' + esc(b.label) + '</button>';
        }).join(' ');
        var $m = $('<div class="modal fade" id="pi_cw_modal" tabindex="-1" role="dialog"><div class="modal-dialog modal-sm" role="document"><div class="modal-content">'
            + '<div class="modal-header"><h4 class="modal-title"><i class="fa fa-pause-circle text-warning"></i> ' + esc(title) + '</h4></div>'
            + '<div class="modal-body">' + bodyHtml + '<div class="pi-cw-err text-danger" style="margin-top:6px;"></div></div>'
            + '<div class="modal-footer">' + foot + '</div></div></div></div>');
        $m.on('click', '.modal-footer .btn', function () { buttons[$(this).data('i')].click($m, $(this)); });
        $('body').append($m);
        $m.modal({ backdrop: 'static', keyboard: false });
        return $m;
    }

    function managerFields() {
        return C.can_allow ? '' : '<div class="form-group" style="margin-top:8px;"><input type="text" class="form-control pi-cw-user" autocomplete="off" placeholder="' + esc(C.t.manager_user) + '"></div>'
            + '<div class="form-group"><input type="password" class="form-control pi-cw-pass" autocomplete="new-password" placeholder="' + esc(C.t.manager_pass) + '"></div>';
    }

    // ---------------------------------------------------------------- the till
    function lastRow(vid) {
        var $r = $('table#pos_table tbody tr.product_row').filter(function () {
            return String($(this).find('.row_variation_id').val()) === String(vid);
        });
        return $r.last();
    }

    function onAdded(vid, loc) {
        watch(loc).then(function (d) {
            if (! has(d.counting, vid)) return;
            var $row = lastRow(vid);
            var name = ($row.data('pi-name') || '').toString();
            if (! has(d.paused, vid) || has(d.allowed, vid)) {
                if (window.toastr) toastr.warning(C.t.counting.replace(':product', name));
                return;
            }
            var $m = modal(C.t.paused_title, '<p><strong>' + esc(name) + '</strong></p><p>' + esc(C.t.paused_text) + '</p>' + managerFields(), [
                { label: C.t.remove, cls: 'btn-default pi-cw-remove', click: function ($m) {
                    $m.modal('hide');
                    var $r = lastRow(vid);
                    if ($r.length) $r.find('i.pos_remove_row').trigger('click');
                } },
                { label: C.t.allow, cls: 'btn-warning pi-cw-allow', click: function ($m, $b) {
                    $b.prop('disabled', true);
                    allow(loc, vid, $m.find('.pi-cw-user').val(), $m.find('.pi-cw-pass').val()).done(function (r) {
                        if (r.success) {
                            delete cache[loc];
                            $m.modal('hide');
                            if (window.toastr) toastr.success(r.msg);
                        } else {
                            $m.find('.pi-cw-err').text(r.msg || C.t.error);
                            $b.prop('disabled', false);
                        }
                    }).fail(function (x) {
                        $m.find('.pi-cw-err').text((x.responseJSON && x.responseJSON.msg) || C.t.error);
                        $b.prop('disabled', false);
                    });
                } }
            ]);
            setTimeout(function () { $m.find('.pi-cw-user').trigger('focus'); }, 400);
        });
    }

    $(document).ajaxSuccess(function (e, xhr, settings) {
        var m = /\/sells\/pos\/get_product_row\/(\d+)\/(\d+)/.exec((settings && settings.url) || '');
        if (! m) return;
        var loc = parseInt(m[2], 10);
        if ((C.locations || []).indexOf(loc) === -1) return;
        var res = xhr && xhr.responseJSON;
        if (res && res.success === false) return;
        setTimeout(function () { onAdded(parseInt(m[1], 10), loc); }, 50);   // once the row is in the table
    });

    // ---------------------------------------------------------------- the notice: a manager allows a paused product
    $(document).on('click', '#pi_count_notice .pi-cn-allow', function () {
        var loc = $(this).data('loc');
        var $m = modal(C.t.allow_title, '<p>' + esc(C.t.allow_pick) + '</p><select class="form-control pi-cw-pick" style="width:100%;"></select>', [
            { label: C.t.close, cls: 'btn-default', click: function ($m) { $m.modal('hide'); } },
            { label: C.t.allow, cls: 'btn-warning', click: function ($m, $b) {
                var vid = $m.find('.pi-cw-pick').val();
                if (! vid) return;
                $b.prop('disabled', true);
                allow(loc, vid).done(function (r) {
                    if (r.success) { delete cache[loc]; $m.modal('hide'); if (window.toastr) toastr.success(r.msg); }
                    else { $m.find('.pi-cw-err').text(r.msg || C.t.error); $b.prop('disabled', false); }
                }).fail(function (x) {
                    $m.find('.pi-cw-err').text((x.responseJSON && x.responseJSON.msg) || C.t.error);
                    $b.prop('disabled', false);
                });
            } }
        ]);
        var $s = $m.find('.pi-cw-pick');
        if ($.fn.select2) {
            $s.select2({ dropdownParent: $m, minimumInputLength: 0, ajax: { url: C.paused, dataType: 'json', delay: 250,
                data: function (p) { return { location_id: loc, q: p.term || '' }; }, processResults: function (d) { return d; } } });
        } else {
            $.getJSON(C.paused, { location_id: loc }).done(function (d) {
                $s.html((d.results || []).map(function (o) { return '<option value="' + o.id + '">' + esc(o.text) + '</option>'; }).join(''));
            });
        }
    });

    window.piCountWatch = { watch: watch, onAdded: onAdded };
})();
