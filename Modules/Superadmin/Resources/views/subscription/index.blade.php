@extends('layouts.app')
@section('title', __('subpay.mine_title'))

{{-- PosInnova: how the business stands (plan, days left), unfinished payments, the plans, and what was paid --}}
@section('content')
<section class="content">
    @include('superadmin::layouts.partials.currency')
    @include('subscription_pay.partials.css')
    @php $sp = \App\Utils\SubscriptionPay::class; @endphp
    <div class="sp-wrap">
        @if (session('sp_new'))
            <ol class="sp-steps"><li class="done"><i>&#10003;</i>@lang('subpay.step_1')</li><li class="now"><i>2</i>@lang('subpay.step_2')</li><li><i>3</i>@lang('subpay.step_3')</li></ol>
            <div class="sp-note good" id="sp_new">{{ session('sp_new_msg') ?: __('subpay.reg_choose') }}</div>
        @endif

        {{-- where the business stands --}}
        <div class="sp-card" id="sp_now">
            <div class="sp-now">
                <div>
                    @if ($active)
                        @php $left = (int) \Carbon::today()->diffInDays($active->end_date, false); $trial = \App\Utils\PlanLevel::onTrial($active); @endphp
                        <div class="sp-muted">@lang($trial ? 'plans.trial_now' : 'subpay.yours')</div>
                        <h2>{{ $active->package_details['name'] ?? optional($active->package)->name }}</h2>
                        <div class="sp-muted">@lang('subpay.until', ['date' => $sp::date($active->end_date)])
                            <span class="sp-chip {{ $left <= 3 ? 'bad' : ($left <= 10 ? 'warn' : '') }}">{{ trans_choice('subpay.days_left', $left, ['n' => $left]) }}</span>@if ($trial && $nexts->isEmpty())<br>@lang('plans.trial_s')@endif</div>
                    @elseif ($standing['ended'])
                        <h2>{{ __('subpay.bub_ended') }}</h2>
                        <div class="sp-muted"><span class="sp-chip bad">@lang('subpay.ended_on', ['date' => $sp::date($standing['end'])])</span> @lang('subpay.ended_s')</div>
                    @else
                        <h2>@lang('subpay.none_yet')</h2>
                        <div class="sp-muted">@lang('subpay.none_yet_s')</div>
                    @endif
                </div>
                @if ($renew)
                    <a class="sp-btn" id="sp_renew" href="{{ action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'pay'], [$renew->id]) }}"><i class="fas fa-sync-alt" aria-hidden="true"></i> @lang(\App\Utils\PlanLevel::onTrial($active) ? 'subpay.choose' : 'subpay.renew')</a>
                @endif
            </div>
            @foreach ($nexts as $next)
                <div class="sp-note good sp-now">
                    <span>@lang('subpay.next_from', ['plan' => $next->package_details['name'] ?? '', 'from' => $sp::date($next->start_date), 'to' => $sp::date($next->end_date)])</span>
                    <a href="{{ route('force-active', $next->id) }}" class="force_activate_now"><b>@lang('subpay.start_now')</b></a>
                </div>
            @endforeach
            @foreach ($waiting as $row)
                <div class="sp-note warn">@lang('subpay.waiting_ok', ['plan' => $row->package_details['name'] ?? ''])</div>
            @endforeach
            @foreach ($open_payments as $p)
                <div class="sp-note warn">@lang('subpay.open_pay', ['amount' => $sp::money($p->amount), 'plan' => optional($p->package)->name]) <a href="{{ $sp::pageUrl($p) }}"><b>@lang('subpay.open_see')</b></a></div>
            @endforeach
        </div>

        {{-- the plans --}}
        <div style="padding:6px 0 16px;">
            <h2 style="font-size:18px;font-weight:700;margin:0 0 18px;">@lang('subpay.plans_title')</h2>
            <div class="sp-grid" id="sp_plans">
                @forelse ($packages as $package)
                    @include('subscription_pay.partials.plan', [
                        'href' => action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'pay'], [$package->id]),
                        'label' => (float) $package->price > 0 ? ($active && $active->package_id == $package->id && ! \App\Utils\PlanLevel::onTrial($active) ? __('subpay.renew') : __('subpay.choose')) : __('subpay.start_free'),
                        'current' => $active && $active->package_id == $package->id,
                    ])
                @empty
                    @if (! $plus_card)<div class="sp-card">@lang('subpay.plans_none')</div>@endif
                @endforelse
                @if ($plus_card)@include('subscription_pay.partials.plus')@endif
            </div>
        </div>

        <div class="sp-card">
            <h2>@lang('subpay.history')</h2>
            <div class="table-responsive">
                <table class="table table-hover" id="all_subscriptions_table" style="width:100%;">
                    <thead>
                        <tr>
                            <th>@lang('superadmin::lang.package_name')</th>
                            <th>@lang('superadmin::lang.start_date')</th>
                            <th>@lang('superadmin::lang.end_date')</th>
                            <th>@lang('superadmin::lang.price')</th>
                            <th>@lang('superadmin::lang.paid_via')</th>
                            <th>@lang('superadmin::lang.payment_transaction_id')</th>
                            <th>@lang('sale.status')</th>
                            <th>@lang('lang_v1.created_at')</th>
                            <th>@lang('messages.action')</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</section>
@endsection

@section('javascript')
    <script type="text/javascript">
        $(document).ready(function() {
            $('#all_subscriptions_table').DataTable({
                processing: true,
                serverSide: true,
                fixedHeader: false,
                dom: 'rtp',
                aaSorting: [[7, 'desc']],
                ajax: '{{ action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'allSubscriptions']) }}',
                columns: [
                    { data: 'package_name', name: 'P.name' },
                    { data: 'start_date', name: 'start_date' },
                    { data: 'end_date', name: 'end_date' },
                    { data: 'package_price', name: 'package_price' },
                    { data: 'paid_via', name: 'paid_via' },
                    { data: 'payment_transaction_id', name: 'payment_transaction_id' },
                    { data: 'status', name: 'status' },
                    { data: 'created_at', name: 'created_at' },
                    { data: 'action', name: 'action', searchable: false, orderable: false },
                ],
                fnDrawCallback: function() {
                    __currency_convert_recursively($('#all_subscriptions_table'), true);
                }
            });
            $(document).on('click', '.force_activate_now', function(e) {
                e.preventDefault();
                var href = $(this).attr('href');
                swal({
                    title: @json(__('subpay.start_now_ask')),
                    icon: 'warning',
                    buttons: true,
                    dangerMode: true,
                }).then(function(go) {
                    if (!go) { return; }
                    $.ajax({
                        method: 'GET',
                        url: href,
                        dataType: 'json',
                        success: function(result) {
                            if (result.success == true) {
                                toastr.success(result.msg);
                                location.reload();
                            } else {
                                toastr.error(result.msg);
                            }
                        }
                    });
                });
            });
        });
    </script>
@endsection
