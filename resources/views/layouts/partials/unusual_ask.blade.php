{{--
    PosInnova (safety checks, step 2): the server found something that looks unusual (App\Utils\Unusual::ask) and
    sent the user back here with ?unusual=<code>. The dialog lists the warnings; once "I have checked" is ticked
    (and, for a serious one, a reason typed) the same form is sent again with the acknowledgement, the fields typed
    put back first. Nothing was recorded before that.
--}}
@php($unusual = \App\Utils\Unusual::pending(request()->query('unusual')))
@if(is_array($unusual) && ! empty($unusual['warnings']))
<script>
(function () {
    var u = @json($unusual);
    function refill(form) {
        Object.keys(u.input || {}).forEach(function (name) {
            var el = form.elements[name];
            if (!el || el.length > 1 && !el.tagName) { return; } // radio groups and lists are left as they are
            if (el.type === 'checkbox') { el.checked = u.input[name] !== '' && u.input[name] !== '0'; return; }
            if (el.tagName === 'SELECT' && u.input[name] !== '' && !el.querySelector('option[value="' + CSS.escape(u.input[name]) + '"]')) {
                el.appendChild(new Option(u.input[name], u.input[name], true, true)); // an option loaded by search
            }
            if (el.type !== 'file') { el.value = u.input[name]; }
        });
    }
    function go() {
        var form = document.querySelector(u.form);
        if (!form || !window.PosConfirm) { return; }
        refill(form);
        PosConfirm.ask({
            kind: 'unusual',
            title: u.title || @json(__('lang_v1.unusual_title')),
            intro: u.intro || @json(__('lang_v1.unusual_intro')),
            warnings: u.warnings,
            reason: u.serious ? { label: @json(__('lang_v1.unusual_reason')), placeholder: @json(__('lang_v1.unusual_reason_ph')) } : null,
            check: @json(__('lang_v1.unusual_check')),
            yes: @json(__('lang_v1.unusual_yes'))
        }, function (reason) {
            var set = function (name, value) {
                var el = form.querySelector('input[type=hidden][name="' + name + '"]');
                if (!el) { el = document.createElement('input'); el.type = 'hidden'; el.name = name; form.appendChild(el); }
                el.value = value;
            };
            Object.keys(u.fields || {}).forEach(function (k) { set(k, u.fields[k]); });
            set('unusual_ack', u.token);
            set('unusual_reason', reason || '');
            form.setAttribute('data-record-confirmed', '1');
            window.onbeforeunload = null; // the page's "leave without saving?" question: this is the saving
            HTMLFormElement.prototype.submit.call(form);
        });
    }
    if (document.readyState === 'complete') { go(); } else { window.addEventListener('load', go); }
})();
</script>
@endif
