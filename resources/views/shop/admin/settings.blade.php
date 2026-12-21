@extends('layouts.app')
@section('title', __('shop.settings_title'))

@section('content')
@include('shop.admin.partials.styles')
<section class="content sp" id="sp_settings">
    <div class="sp-head">
        <div><h1><i class="fas fa-store" style="color:#0e7490;"></i> {{ __('shop.settings_title') }}</h1><p>{{ __('shop.settings_lead') }}</p></div>
        <div class="sp-acts"><a href="{{ url('online-shop/orders') }}" class="sp-btn sm"><i class="fas fa-shopping-basket"></i> {{ __('shop.orders_title') }}</a></div>
    </div>
    <div class="sp-note blue">{{ __('shop.how_it_works') }}</div>

    @foreach ($locations as $loc)
        @php
            $s = $shops[$loc->id] ?? null;
            $fp = $s ? (array) ($s->fapshi ?: []) : [];
            $types = $pay_types[$loc->id] ?? [];
            $method = $s && $s->pay_method ? $s->pay_method : ($guess[$loc->id] ?? null);
        @endphp
        <form method="POST" action="{{ url('online-shop/settings/'.$loc->id) }}" class="sp-card" id="shop{{ $loc->id }}" autocomplete="off">
            @csrf
            <h2>{{ $loc->name }}
                @if ($s && $s->is_active)<span class="sp-pill ready" style="margin-left:6px;">{{ $s->paused ? __('shop.state_paused') : __('shop.state_on') }}</span>
                @else<span class="sp-pill" style="margin-left:6px;">{{ __('shop.state_off') }}</span>@endif
            </h2>

            <label class="sp-check"><input type="checkbox" name="is_active" value="1" {{ $s && $s->is_active ? 'checked' : '' }} id="sp_on_{{ $loc->id }}"> <span><b>{{ __('shop.f_active') }}</b><br><span class="sp-small">{{ __('shop.f_active_hint') }}</span></span></label>
            <label class="sp-check"><input type="checkbox" name="paused" value="1" {{ $s && $s->paused ? 'checked' : '' }} id="sp_pause_{{ $loc->id }}"> <span><b>{{ __('shop.f_paused') }}</b><br><span class="sp-small">{{ __('shop.f_paused_hint') }}</span></span></label>

            @if ($s)
                <div style="display:flex;gap:16px;flex-wrap:wrap;align-items:center;margin:12px 0;">
                    <img class="sp-qr" alt="{{ __('shop.qr_alt') }}" src="data:image/png;base64,{{ DNS2D::getBarcodePNG($s->link(), 'QRCODE', 5, 5) }}">
                    <div style="flex:1;min-width:240px;">
                        <div class="sp-link" id="sp_link_{{ $loc->id }}"><span>{{ $s->link() }}</span></div>
                        <div class="sp-acts" style="margin-top:8px;">
                            <button type="button" class="sp-btn sm sp-copy" data-link="{{ $s->link() }}"><i class="fas fa-copy"></i> {{ __('shop.copy_link') }}</button>
                            <a href="{{ $s->link() }}" target="_blank" rel="noopener" class="sp-btn sm"><i class="fas fa-external-link-alt"></i> {{ __('shop.open_shop') }}</a>
                            <a href="https://wa.me/?text={{ rawurlencode(__('shop.share_text', ['shop' => session('business.name'), 'link' => $s->link()])) }}" target="_blank" rel="noopener" class="sp-btn sm"><i class="fab fa-whatsapp" style="color:#067647;"></i> {{ __('shop.share_wa') }}</a>
                            <a href="{{ url('online-shop/poster/'.$loc->id) }}" target="_blank" class="sp-btn sm pri" id="sp_poster_{{ $loc->id }}"><i class="fas fa-print"></i> {{ __('shop.print_poster') }}</a>
                        </div>
                        @if (isset($counts[$s->id]))<p class="sp-small" style="margin-top:6px;" id="sp_count_{{ $loc->id }}">{{ trans_choice('shop.n_products', $counts[$s->id], ['n' => $counts[$s->id]]) }}</p>@endif
                    </div>
                </div>
            @endif

            <div class="sp-row">
                <div class="sp-field">
                    <label for="sp_slug_{{ $loc->id }}">{{ __('shop.f_slug') }}</label>
                    <div class="input-group"><span class="input-group-addon">{{ url('shop') }}/</span>
                        <input id="sp_slug_{{ $loc->id }}" name="slug" class="form-control" value="{{ $s ? $s->slug : \App\Utils\Shop::freeSlug($loc->business_id, $loc) }}" pattern="[a-z0-9-]{3,50}" maxlength="50" required></div>
                    <div class="sp-small">{{ __('shop.f_slug_hint') }}</div>
                </div>
                @if ($eride)
                    <div class="sp-field">
                        <label for="sp_cat_{{ $loc->id }}">{{ __('shop.f_catalogue') }}</label>
                        <select id="sp_cat_{{ $loc->id }}" name="catalogue" class="form-control">
                            <option value="all" {{ ! $s || $s->catalogue === 'all' ? 'selected' : '' }}>{{ __('shop.cat_all') }}</option>
                            <option value="chosen" {{ $s && $s->catalogue === 'chosen' ? 'selected' : '' }}>{{ __('shop.cat_chosen') }}</option>
                        </select>
                        <div class="sp-small">{{ __('shop.f_catalogue_hint') }} <a href="{{ url('eride/products') }}">{{ __('shop.products_page') }}</a></div>
                    </div>
                @else
                    <input type="hidden" name="catalogue" value="all">
                    <div class="sp-field"><label>{{ __('shop.f_catalogue') }}</label><div class="sp-small">{{ __('shop.cat_all_hint') }} <a href="#sp_hidden">{{ __('shop.hidden_title') }}</a></div></div>
                @endif
            </div>
            <div class="sp-row">
                <div class="sp-field">
                    <label for="sp_pick_{{ $loc->id }}">{{ __('shop.f_pickup') }}</label>
                    <input id="sp_pick_{{ $loc->id }}" name="pickup_note" class="form-control" maxlength="300" value="{{ $s->pickup_note ?? '' }}" placeholder="{{ __('shop.f_pickup_ph') }}">
                </div>
                <div class="sp-field">
                    <label for="sp_phone_{{ $loc->id }}">{{ __('shop.f_phone') }}</label>
                    <input id="sp_phone_{{ $loc->id }}" name="phone" class="form-control" maxlength="30" value="{{ $s ? $s->phone : $loc->mobile }}" inputmode="tel">
                    <div class="sp-small">{{ __('shop.f_phone_hint') }}</div>
                </div>
            </div>
            <div class="sp-field">
                <label for="sp_wel_{{ $loc->id }}">{{ __('shop.f_welcome') }}</label>
                <input id="sp_wel_{{ $loc->id }}" name="welcome" class="form-control" maxlength="300" value="{{ $s->welcome ?? '' }}" placeholder="{{ __('shop.f_welcome_ph') }}">
            </div>
            <div class="sp-row">
                <label class="sp-check"><input type="checkbox" name="show_low" value="1" {{ ! $s || $s->show_low ? 'checked' : '' }}> <span>{{ __('shop.f_show_low') }}</span></label>
                <div class="sp-field">
                    <label for="sp_max_{{ $loc->id }}">{{ __('shop.f_max_open') }}</label>
                    <input id="sp_max_{{ $loc->id }}" name="max_open" type="number" min="1" max="20" class="form-control" style="max-width:120px;" value="{{ $s->max_open ?? 3 }}">
                </div>
            </div>

            <h2 style="margin-top:14px;"><i class="fas fa-mobile-alt" style="color:#f79009;"></i> {{ __('shop.pay_title') }}</h2>
            <p class="sp-small" style="margin-top:-6px;">{{ __('shop.pay_lead') }}</p>
            <label class="sp-check"><input type="checkbox" name="pay_online" value="1" {{ $s && $s->pay_online ? 'checked' : '' }} id="sp_payon_{{ $loc->id }}"> <span><b>{{ __('shop.f_pay_online') }}</b><br><span class="sp-small">{{ __('shop.f_pay_online_hint') }}</span></span></label>
            <div class="sp-row">
                <div class="sp-field">
                    <label for="sp_fu_{{ $loc->id }}">{{ __('shop.f_fapshi_user') }}</label>
                    <input id="sp_fu_{{ $loc->id }}" name="fapshi_user" class="form-control" autocomplete="off" value="{{ $fp['api_user'] ?? '' }}">
                </div>
                <div class="sp-field">
                    <label for="sp_fk_{{ $loc->id }}">{{ __('shop.f_fapshi_key') }}</label>
                    <input id="sp_fk_{{ $loc->id }}" name="fapshi_key" type="password" class="form-control" autocomplete="new-password" placeholder="{{ ! empty($fp['api_key']) ? __('shop.f_key_kept') : '' }}">
                </div>
            </div>
            @if ($s && ! empty($fp))
                <p id="sp_fp_state_{{ $loc->id }}">
                    @if ($s->fapshi_ok_at)<span class="sp-pill ready">✓ {{ __('shop.fp_tested', ['env' => __('shop.fp_env_'.\App\Utils\ShopPay::environment($s)), 'date' => $s->fapshi_ok_at->format('d/m/Y')]) }}</span>
                    @else<span class="sp-pill cancelled">{{ __('shop.fp_not_tested') }}</span>@endif
                    <button type="submit" formaction="{{ url('online-shop/settings/'.$loc->id.'/test') }}" formnovalidate class="sp-btn sm">{{ __('shop.fp_test') }}</button>
                    <label class="sp-check" style="display:inline-flex;margin-left:8px;"><input type="checkbox" name="fapshi_forget" value="1"> <span>{{ __('shop.fp_forget') }}</span></label>
                </p>
                <div class="sp-field">
                    <label>{{ __('shop.fp_webhook') }}</label>
                    <div class="sp-link"><span>{{ url('webhook/fapshi-shop/'.$s->fapshi_code) }}</span></div>
                    <div class="sp-small">{{ __('shop.fp_webhook_hint') }}</div>
                </div>
            @endif
            <div class="sp-field">
                <label for="sp_pm_{{ $loc->id }}">{{ __('shop.f_pay_method') }}</label>
                <select id="sp_pm_{{ $loc->id }}" name="pay_method" class="form-control" style="max-width:320px;">
                    <option value="">—</option>
                    @foreach ($types as $k => $label)<option value="{{ $k }}" {{ $method === $k ? 'selected' : '' }}>{{ $label }}</option>@endforeach
                </select>
                <div class="sp-small">{{ __('shop.f_pay_method_hint') }}</div>
            </div>

            <button type="submit" class="sp-btn pri big" id="sp_save_{{ $loc->id }}"><i class="fas fa-save"></i> {{ __('shop.save') }}</button>
        </form>
    @endforeach

    <div class="sp-card" id="sp_hidden">
        <h2><i class="fas fa-eye-slash" style="color:#b42318;"></i> {{ __('shop.hidden_title') }}</h2>
        <p class="sp-small" style="margin-top:-6px;">{{ __('shop.hidden_lead') }}</p>
        <form method="POST" action="{{ url('online-shop/hidden/categories') }}" id="sp_hide_cats">
            @csrf
            <label style="font-weight:600;">{{ __('shop.hidden_cats') }}</label>
            <div style="display:flex;flex-wrap:wrap;gap:4px 16px;margin:6px 0 10px;">
                @forelse ($cats as $c)
                    <label class="sp-check" style="margin:2px 0;"><input type="checkbox" name="categories[]" value="{{ $c->id }}" {{ in_array((int) $c->id, $blocked, true) ? 'checked' : '' }}> <span>{{ $c->name }}</span></label>
                @empty
                    <span class="sp-small">{{ __('shop.no_categories') }}</span>
                @endforelse
            </div>
            @if ($cats->isNotEmpty())<button class="sp-btn sm" id="sp_hide_cats_btn">{{ __('shop.save') }}</button>@endif
        </form>
        <hr>
        <label for="sp_hide_find" style="font-weight:600;">{{ __('shop.hidden_products') }}</label>
        <div style="position:relative;max-width:420px;">
            <input id="sp_hide_find" class="form-control" placeholder="{{ __('shop.hidden_find') }}" autocomplete="off">
            <div id="sp_hide_res" class="list-group" style="position:absolute;z-index:5;left:0;right:0;"></div>
        </div>
        <table class="sp-table" id="sp_never" style="margin-top:8px;max-width:620px;">
            @forelse ($never as $p)
                <tr data-p="{{ $p->id }}"><td>{{ $p->name }} @if ($p->sku)<span class="sp-small">({{ $p->sku }})</span>@endif</td>
                    <td class="r"><button type="button" class="sp-btn sm sp-unhide" data-p="{{ $p->id }}">{{ __('shop.show_again') }}</button></td></tr>
            @empty
                <tr class="sp-none"><td class="sp-small">{{ __('shop.no_hidden') }}</td></tr>
            @endforelse
        </table>
        @if ($eride)<p class="sp-small"><a href="{{ url('eride/products') }}">{{ __('shop.products_page') }}</a></p>@endif
    </div>
</section>
@endsection

@section('javascript')
<script>
(function () {
    var TOKEN = @json(csrf_token()), URL_FIND = @json(url('online-shop/find-products')), URL_HIDE = @json(url('online-shop/hidden/product'));
    var LBL = @json(__('shop.show_again')), t;
    function hide(id, never, done) { $.post(URL_HIDE, { _token: TOKEN, product_id: id, never: never ? 1 : 0 }).done(done).fail(function () { toastr.error(@json(__('messages.something_went_wrong'))); }); }
    $('#sp_hide_find').on('input', function () {
        var q = $(this).val().trim();
        clearTimeout(t);
        if (q.length < 2) { $('#sp_hide_res').empty(); return; }
        t = setTimeout(function () {
            $.getJSON(URL_FIND, { q: q }).done(function (rows) {
                $('#sp_hide_res').html(rows.map(function (r) { return $('<button type="button" class="list-group-item sp-hide-pick">').attr('data-p', r.id).text(r.text)[0].outerHTML; }).join(''));
            });
        }, 250);
    });
    $(document).on('click', '.sp-hide-pick', function () {
        var id = $(this).data('p'), txt = $(this).text();
        hide(id, true, function () {
            $('#sp_never .sp-none').remove();
            if (!$('#sp_never tr[data-p="' + id + '"]').length) {
                $('#sp_never').append($('<tr>').attr('data-p', id).append($('<td>').text(txt), $('<td class="r">').append($('<button type="button" class="sp-btn sm sp-unhide">').attr('data-p', id).text(LBL))));
            }
            $('#sp_hide_res').empty(); $('#sp_hide_find').val('');
            toastr.success(@json(__('shop.ok_hidden')));
        });
    });
    $(document).on('click', '.sp-unhide', function () {
        var id = $(this).data('p'), $tr = $(this).closest('tr');
        hide(id, false, function () { $tr.remove(); });
    });
})();
$(document).on('click', '.sp-copy', function () {
    var t = $(this).data('link'), b = $(this);
    var done = function () { toastr.success(@json(__('shop.copied'))); };
    if (navigator.clipboard) { navigator.clipboard.writeText(t).then(done, function () { window.prompt('', t); }); } else { window.prompt('', t); }
});
</script>
@endsection
