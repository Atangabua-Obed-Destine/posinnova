{{-- PosInnova: the deposits held on the orders chosen for this invoice (figures kept by pos.js, pi_so_deposits) --}}
<div id="pi_deposit_box" class="hide" style="background:#ecfdf5;border:1px solid #a7f3d0;border-radius:10px;padding:10px 14px;margin-bottom:12px;color:#065f46;font-size:14.5px;"
    data-text="@lang('shopkit.dep_box')" data-left="@lang('shopkit.dep_box_left')">
    <i class="fas fa-hand-holding-usd" aria-hidden="true"></i> <span class="pi-dep-text"></span> <strong class="pi-dep-left"></strong>
</div>
@if (! empty($from_order))
    {{-- opened with "Make the invoice": the customer and the order are already chosen --}}
    <script>
        window.PI_FROM_ORDER = @json($from_order);
    </script>
@endif
