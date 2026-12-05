@extends('layouts.app')
@section('title', __('oversight.title'))

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('oversight.title') <small>@lang('oversight.sub')</small></h1>
</section>
<section class="content">
    @component('components.widget', ['class' => 'box-solid'])
        @if($hospitals->isEmpty())
            <p class="text-muted" id="ov_none">@lang('oversight.none_granted')</p>
        @else
            <ul class="list-unstyled" id="ov_hospitals" style="font-size:16px">
                @foreach($hospitals as $h)
                    <li style="margin-bottom:8px"><a href="{{ url('oversight/'.$h->business_id) }}"><i class="fas fa-hospital"></i> {{ $h->business_name }}</a></li>
                @endforeach
            </ul>
        @endif
    @endcomponent
</section>
@endsection
