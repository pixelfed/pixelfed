@component('mail::message')
# {{ __('Your account is suspended') }}

{{ __('Hello') }} &commat;{{ $username }},

{{ __('The :domain team suspended your account.', ['domain' => $domain]) }} {{ $suspension->ends_at ? __('It lifts on :date.', ['date' => $suspension->ends_at->toFormattedDateString()]) : __('It stays in place until the team lifts it.') }}

@if ($suspension->reason)
@component('mail::panel')
{{ $suspension->reason }}
@endcomponent
@endif

{{ __('Your profile and posts are hidden while you are suspended. Nothing has been deleted.') }}

@if ($suspension->appealable)
{{ __('You can sign in to read more and ask the team to look again.') }}
@else
{{ __('You can sign in to read more and download your data.') }}
@endif

@component('mail::button', ['url' => $url])
{{ __('Open your account') }}
@endcomponent

{{ __('Thanks,') }}<br>
{{ $domain }}
@endcomponent
