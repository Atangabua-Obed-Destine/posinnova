@extends('layouts.app')
@section('title', __('oversight.accounts_title'))

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('oversight.accounts_title') <small>@lang('oversight.accounts_sub')</small></h1>
</section>
<section class="content">
    @component('components.widget', ['class' => 'box-solid', 'title' => __('oversight.account_new')])
        <form method="POST" action="{{ url('superadmin/oversight-accounts') }}" class="row" id="ov_account_new" autocomplete="off">
            @csrf
            <div class="col-sm-3 form-group"><label>@lang('oversight.a_first') *</label><input type="text" class="form-control" name="first_name" required minlength="2" maxlength="100" value="{{ old('first_name') }}"></div>
            <div class="col-sm-3 form-group"><label>@lang('oversight.a_last')</label><input type="text" class="form-control" name="last_name" maxlength="100" value="{{ old('last_name') }}"></div>
            <div class="col-sm-3 form-group"><label>@lang('oversight.a_username') *</label><input type="text" class="form-control" name="username" required pattern="[A-Za-z0-9._-]{4,40}" value="{{ old('username') }}"></div>
            <div class="col-sm-3 form-group"><label>@lang('oversight.a_email')</label><input type="email" class="form-control" name="email" maxlength="150" value="{{ old('email') }}"></div>
            <div class="col-sm-3 form-group"><label>@lang('oversight.a_password') *</label><input type="password" class="form-control" name="password" required minlength="8" autocomplete="new-password"></div>
            <div class="col-sm-2 form-group"><label>@lang('oversight.a_language')</label><select class="form-control" name="language"><option value="en">English</option><option value="fr" @selected(old('language') === 'fr')>Français</option></select></div>
            <div class="col-sm-12"><button type="submit" class="btn btn-primary">@lang('oversight.account_new')</button>
                <p class="help-block">@lang('oversight.account_help')</p></div>
        </form>
    @endcomponent
    @component('components.widget', ['class' => 'box-solid'])
        <table class="table" id="ov_accounts">
            <thead><tr><th>@lang('oversight.a_first')</th><th>@lang('oversight.a_username')</th><th>@lang('oversight.a_hospitals')</th><th></th></tr></thead>
            <tbody>
            @forelse($users as $u)
                <tr class="{{ $u->status === 'active' ? '' : 'text-muted' }}">
                    <td>{{ trim($u->first_name.' '.$u->last_name) }}</td><td>{{ $u->username }}</td>
                    <td>{{ collect($grants[$u->id] ?? [])->pluck('name')->implode(', ') ?: '—' }}</td>
                    <td><form method="POST" action="{{ url('superadmin/oversight-accounts/'.$u->id.'/toggle') }}">@csrf
                        <button class="btn btn-xs btn-default">{{ $u->status === 'active' ? __('oversight.a_disable') : __('oversight.a_enable') }}</button></form></td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-muted">@lang('oversight.no_accounts')</td></tr>
            @endforelse
            </tbody>
        </table>
    @endcomponent
</section>
@endsection
