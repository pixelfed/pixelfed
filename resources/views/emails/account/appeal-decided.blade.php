@component('mail::message')
@if ($approved)
# {{ __('Your account is back') }}

{{ __('Hello') }} &commat;{{ $username }},

{{ __('The :domain team accepted your appeal and lifted the suspension. Your profile and posts are visible again.', ['domain' => $domain]) }}

@component('mail::button', ['url' => $home])
{{ __('Go to :domain', ['domain' => $domain]) }}
@endcomponent
@else
# {{ __('Your appeal was reviewed') }}

{{ __('Hello') }} &commat;{{ $username }},

{{ __('The :domain team looked at your appeal and kept the suspension.', ['domain' => $domain]) }}

@if ($next)
{{ __('You can appeal again after :date.', ['date' => $next->toFormattedDateString()]) }}
@endif

@component('mail::button', ['url' => $url])
{{ __('Open your account') }}
@endcomponent
@endif

{{ __('Thanks,') }}<br>
{{ $domain }}
@endcomponent
