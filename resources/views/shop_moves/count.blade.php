<div class="sm-qty" data-max="{{ $max }}">
    <button type="button" class="sm-st" data-d="-1" aria-label="{{ __('shopmoves.less') }}">−</button><input type="text" inputmode="decimal" class="sm-n" value="{{ $value }}" aria-label="{{ $says }}" {{ (float) $max > 0 ? '' : 'disabled' }}><button type="button" class="sm-st" data-d="1" aria-label="{{ __('shopmoves.more') }}">+</button><span class="sm-of">{{ __('shopmoves.of_n', ['n' => $of]) }}</span>
</div>
