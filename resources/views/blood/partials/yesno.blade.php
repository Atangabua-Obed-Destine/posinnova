{{-- one question: $name, $f (its error), $q, $help, $yes and $no (words), $good (the answer that is fine: yes | no), $extra [value => words] --}}
<div class="th-q" data-f="{{ $f }}"><div class="q">{{ $q }}</div>@if (! empty($help))<div class="mc-mute">{{ $help }}</div>@endif
    <div class="mc-ch">
        <label class="{{ $good === 'yes' ? 'g' : 'b' }}"><input type="radio" name="{{ $name }}" value="yes">{{ $yes ?? __('messages.yes') }}</label>
        @foreach ($extra ?? [] as $v => $words)<label><input type="radio" name="{{ $name }}" value="{{ $v }}">{{ $words }}</label>@endforeach
        <label class="{{ $good === 'no' ? 'g' : 'b' }}"><input type="radio" name="{{ $name }}" value="no">{{ $no ?? __('messages.no') }}</label>
    </div><div class="err" role="alert"></div></div>
