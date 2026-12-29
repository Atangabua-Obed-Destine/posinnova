{{-- PosInnova: the movements between shops as they stand (ShopMoveController::lists); replaced whole after each news --}}
@php
    $here = $lists['here'];
    $q = fn ($n) => \App\EdutrustPay\Trade\Doc::qty($n);
    $sections = ['receive' => 'to_receive', 'early' => 'early_t', 'asked' => 'asked_of_us', 'way' => 'on_the_way', 'waiting' => 'we_asked', 'late' => 'late_t'];
    $heads = ['early' => 'from_shop', 'receive' => 'from_shop', 'asked' => 'shop_asks', 'way' => 'to_shop', 'waiting' => 'asked_shop', 'late' => 'from_shop'];
    $open = $lists['early']->count() + $lists['receive']->count() + $lists['asked']->count() + $lists['way']->count() + $lists['waiting']->count() + $lists['late']->count();
@endphp
@if (! $open)
    <div class="sm-empty" id="sm_empty"><i class="fas fa-check-circle"></i> {{ __('shopmoves.nothing_open') }}</div>
@endif
@foreach ($sections as $key => $word)
    @if ($lists[$key]->count())
        <h2 class="sm-h">{{ __('shopmoves.'.$word) }} <span class="sm-count">{{ $lists[$key]->count() }}</span></h2>
        <div class="sm-cards" data-list="{{ $key }}">
        @foreach ($lists[$key] as $m)
            <div class="sm-card {{ $key }}" id="sm_m{{ $m->id }}" data-id="{{ $m->id }}" data-state="{{ $m->state }}">
                <div class="sm-top">
                    <b>{{ __('shopmoves.'.($m->origin === 'owner' && in_array($key, ['asked', 'waiting'], true) ? 'owner_'.$key : $heads[$key]), ['shop' => $m->sister_name]) }}</b>
                    <span class="sm-pill {{ $key === 'early' ? 'early' : $m->state }}">{{ __('shopmoves.state_'.($key === 'early' ? 'early' : $m->state)) }}</span>
                </div>
                @include('shop_moves.said')
                @if ($key === 'way' || in_array($key, ['receive', 'late', 'early'], true))
                    <div class="sm-no">{{ __('shopmoves.note_word') }} <b>{{ $m->number() }}</b>
                        @if ($key === 'way')
                            <a class="sm-btn sm" href="{{ url('shop-moves/'.$m->id.'/note') }}" target="_blank" rel="noopener" data-no-wait><i class="fas fa-print"></i> {{ __('shopmoves.note_open') }}</a>
                            <a class="sm-btn sm" href="https://wa.me/?text={{ rawurlencode(\App\Http\Controllers\ShopMoveController::noteText($m)) }}" target="_blank" rel="noopener" data-no-wait><i class="fab fa-whatsapp" style="color:#067647;"></i> WhatsApp</a>
                        @endif
                    </div>
                @endif
                <ul class="sm-lines">
                    @foreach ($key === 'early' ? $m->earlyLines() : $m->lines as $l)
                        @php $h = $here[strtolower($l['sku'])] ?? null; @endphp
                        <li><b>{{ $q($l['qty']) }}</b> <span>{{ $l['name'] }}
                        @if ($key === 'asked')
                            <em class="{{ $h && (float) $h['qty'] > 0 ? '' : 'none' }}">{{ ! $h ? __('shopmoves.not_known_here') : ((float) $h['qty'] > 0 ? __('shopmoves.you_have', ['n' => $h['qty']]) : __('shopmoves.you_have_none')) }}</em>
                        @endif
                        </span></li>
                    @endforeach
                </ul>

                @php $for = in_array($key, ['receive', 'late'], true) ? $m->forPlace() : null; @endphp
                @if ($for && ! \App\Utils\BranchTransfers::mine(auth()->user(), $for))
                    <div class="sm-sync">{{ __('shopmoves.e_other_place', ['place' => $m->to_place['name'] ?? '']) }}</div>
                @elseif ($can['update'] && in_array($key, ['receive', 'late'], true))
                    @if ($m->to_place && ! $for && count($places) > 1)<div class="sm-sync bad">{{ __('shopmoves.place_gone', ['place' => $m->to_place['name'] ?? '']) }}</div>@endif
                    @if ($key === 'late')<div class="sm-sync">{{ __('shopmoves.late_help', ['shop' => $m->sister_name]) }}</div>@endif
                    <div class="sm-do"><button type="button" class="sm-btn {{ $key === 'late' ? 'sm' : 'ok' }}" data-open="receive"><i class="fas fa-box-open"></i> {{ __($key === 'late' ? 'shopmoves.late_arrived' : 'shopmoves.arrived') }}</button></div>
                    <div class="sm-panel" data-panel="receive" hidden>
                        <p>{{ __($m->early ? 'shopmoves.early_differs' : 'shopmoves.count_help') }}</p>
                        @include('shop_moves.place', ['label' => __('shopmoves.to_place')])
                        @foreach ($m->lines as $l)
                            @php
                                $open = ! empty($l['to_match']);
                                $h = $open ? null : ($here[strtolower($l['sku'])] ?? null);
                                $other = $h && ! \App\EdutrustPay\Trade\Moves::sameName($l['name'], $h['name']);
                            @endphp
                            <div class="sm-line" data-sku="{{ $l['sku'] }}">
                                <div class="sm-nm">{{ $l['name'] }}<small>{{ $l['sku'] }}</small></div>
                                @include('shop_moves.count', ['max' => $q($l['qty']), 'value' => $q($m->early && ! $open ? min((float) $l['qty'], (float) ($m->early[strtolower($l['sku'])] ?? 0)) : $l['qty']), 'of' => $q($l['qty']), 'says' => __('shopmoves.arrived_n').': '.$l['name']])
                                @if ($open)
                                    <div class="sm-new sm-match">
                                        <b>{{ __('shopmoves.match_ask') }}</b>
                                        <input type="hidden" class="sm-mv" value="">
                                        <div class="sm-mt" hidden><i class="fas fa-check-circle"></i> <span></span> <button type="button" class="sm-btn sm" data-mundo>{{ __('shopmoves.match_change') }}</button></div>
                                        <div class="sm-ms"><input type="search" class="sm-in sm-mq" autocomplete="off" placeholder="{{ __('shopmoves.search') }}" aria-label="{{ __('shopmoves.match_ask') }}"><div class="sm-found"></div>
                                            @if ($can['product'])<button type="button" class="sm-btn sm" data-mnew><i class="fas fa-star"></i> {{ __('shopmoves.match_new') }}</button>@endif</div>
                                        <label class="sm-mp" hidden>{{ __('shopmoves.price_here') }} <input type="text" inputmode="numeric" class="sm-in sm-price" value="{{ isset($l['price']) ? (float) $l['price'] : '' }}"></label>
                                    </div>
                                @elseif ($other)
                                    <label class="sm-warn"><input type="checkbox" class="sm-same"> <span>{{ __('shopmoves.other_name', ['sku' => $l['sku'], 'mine' => $h['name']]) }} <b>{{ __('shopmoves.same_item') }}</b></span></label>
                                @elseif (! $h && $can['product'])
                                    <div class="sm-new"><i class="fas fa-star"></i> {{ __('shopmoves.new_here') }} <label>{{ __('shopmoves.price_here') }} <input type="text" inputmode="numeric" class="sm-in sm-price" value="{{ isset($l['price']) ? (float) $l['price'] : '' }}"></label></div>
                                @elseif (! $h)
                                    <div class="sm-warn">{{ __('shopmoves.e_new_perm', ['item' => $l['name'], 'sku' => $l['sku']]) }}</div>
                                @endif
                                @if ($h && $h['off'])
                                    <div class="sm-warn">{{ __('shopmoves.was_hidden') }}</div>
                                @endif
                            </div>
                        @endforeach
                        <label class="sm-lab">{{ __('shopmoves.missing_note') }}<input type="text" class="sm-in sm-pnote" maxlength="300" autocomplete="off" placeholder="{{ __('shopmoves.missing_note_ph') }}"></label>
                        <div class="sm-err" role="alert" hidden></div>
                        <div class="sm-do"><button type="button" class="sm-btn ok" data-do="receive">{{ __('shopmoves.confirm_receive') }}</button><button type="button" class="sm-btn" data-shut>{{ __('shopmoves.close') }}</button></div>
                    </div>
                @elseif ($can['update'] && $key === 'asked')
                    <div class="sm-do"><button type="button" class="sm-btn pri" data-open="send"><i class="fas fa-arrow-up"></i> {{ __('shopmoves.send_them') }}</button><button type="button" class="sm-btn" data-open="refuse">{{ __('shopmoves.say_no') }}</button></div>
                    <div class="sm-panel" data-panel="send" hidden>
                        @include('shop_moves.place', ['label' => __('shopmoves.from_place')])
                        @foreach ($m->lines as $l)
                            @php
                                $h = $here[strtolower($l['sku'])] ?? null;
                                $have = $h ? max(0, (float) $h['qty']) : 0;
                            @endphp
                            <div class="sm-line" data-sku="{{ $l['sku'] }}">
                                <div class="sm-nm">{{ $l['name'] }}<small class="{{ $have > 0 ? '' : 'none' }}">{{ ! $h ? __('shopmoves.not_known_here') : ($have > 0 ? __('shopmoves.you_have', ['n' => $q($have)]) : __('shopmoves.you_have_none')) }}</small></div>
                                @include('shop_moves.count', ['max' => $q($have), 'value' => $q(min((float) $l['qty'], $have)), 'of' => $q($l['qty']), 'says' => __('shopmoves.send_n').': '.$l['name']])
                            </div>
                        @endforeach
                        <label class="sm-lab">{{ __('shopmoves.note') }}<input type="text" class="sm-in sm-pnote" maxlength="300" autocomplete="off" placeholder="{{ __('shopmoves.note_ph') }}"></label>
                        <div class="sm-err" role="alert" hidden></div>
                        <div class="sm-do"><button type="button" class="sm-btn pri" data-do="send">{{ __('shopmoves.do_send') }}</button><button type="button" class="sm-btn" data-shut>{{ __('shopmoves.close') }}</button></div>
                    </div>
                    <div class="sm-panel" data-panel="refuse" hidden>
                        <label class="sm-lab">{{ __('shopmoves.why_no') }}<input type="text" class="sm-in sm-pnote" maxlength="300" autocomplete="off" placeholder="{{ __('shopmoves.why_no_ph') }}"></label>
                        <div class="sm-err" role="alert" hidden></div>
                        <div class="sm-do"><button type="button" class="sm-btn bad" data-do="refuse">{{ __('shopmoves.confirm_no') }}</button><button type="button" class="sm-btn" data-shut>{{ __('shopmoves.close') }}</button></div>
                    </div>
                @elseif ($can['update'] && $key === 'early')
                    <div class="sm-do"><button type="button" class="sm-btn sm" data-open="forget"><i class="fas fa-undo"></i> {{ __('shopmoves.early_forget') }}</button></div>
                    <div class="sm-panel" data-panel="forget" hidden>
                        <p>{{ __('shopmoves.early_forget_sure') }}</p>
                        <div class="sm-err" role="alert" hidden></div>
                        <div class="sm-do"><button type="button" class="sm-btn bad" data-do="forget">{{ __('shopmoves.early_forget') }}</button><button type="button" class="sm-btn" data-shut>{{ __('shopmoves.close') }}</button></div>
                    </div>
                @elseif ($can['create'] && (($key === 'way' && $m->kind === 'send') || ($key === 'waiting' && $m->origin !== 'owner')))
                    @php $w = $key === 'way' ? 'take_back' : 'withdraw'; @endphp
                    <div class="sm-do"><button type="button" class="sm-btn sm" data-open="cancel"><i class="fas fa-undo"></i> {{ __('shopmoves.'.$w) }}</button></div>
                    <div class="sm-panel" data-panel="cancel" hidden>
                        <p>{{ __('shopmoves.'.$w.'_sure') }}</p>
                        <div class="sm-err" role="alert" hidden></div>
                        <div class="sm-do"><button type="button" class="sm-btn bad" data-do="cancel">{{ __('shopmoves.'.$w) }}</button><button type="button" class="sm-btn" data-shut>{{ __('shopmoves.close') }}</button></div>
                    </div>
                @endif
            </div>
        @endforeach
        </div>
    @endif
@endforeach

@if ($lists['done']->count())
    <h2 class="sm-h">{{ __('shopmoves.history') }}</h2>
    <div class="sm-hist">
        @foreach ($lists['done'] as $m)
            @php
                $miss = $m->missing();
                $news = ! $m->seen_at && (($m->direction === 'in' && $m->state === 'refused') || ($m->direction === 'out' && $miss > 0));
            @endphp
            <div class="sm-row {{ $news ? 'news' : '' }}" id="sm_m{{ $m->id }}" data-id="{{ $m->id }}">
                <i class="fas {{ $m->direction === 'in' ? 'fa-arrow-down' : 'fa-arrow-up' }}"></i>
                <div class="sm-rb">
                    <b>{{ __($m->direction === 'in' ? 'shopmoves.from_shop' : 'shopmoves.to_shop', ['shop' => $m->sister_name]) }}</b>
                    <span class="sm-pill {{ $m->state }}">{{ __('shopmoves.state_'.$m->state) }}</span>
                    @if ($miss > 0)
                        <span class="sm-pill short">{{ __('shopmoves.received_short', ['n' => $q($miss)]) }}</span>
                    @endif
                    <div class="sm-what">
                        @foreach ($m->lines as $l)
                            <span>{{ $m->state === 'received' && (float) ($l['received_qty'] ?? 0) < (float) $l['qty'] ? $l['name'].': '.__('shopmoves.line_received', ['got' => $q($l['received_qty'] ?? 0), 'sent' => $q($l['qty'])]) : $q($l['qty']).' × '.$l['name'] }}</span>
                        @endforeach
                    </div>
                    @include('shop_moves.said')
                </div>
                @if ($news)
                    <button type="button" class="sm-btn sm" data-do="seen">{{ __('shopmoves.bub_seen') }}</button>
                @endif
            </div>
        @endforeach
    </div>
@endif
