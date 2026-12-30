@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="__('emails.password_changed.preheader')">
<x-mail::card :title="__('emails.password_changed.title')">
<x-mail::text>{{ __('emails.password_changed.text') }}</x-mail::text>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="person" :label="__('emails.common.account')" :value="'@'.$user->username" />
<x-mail::row icon="time" :label="__('emails.password_changed.when')" :value="now()->utc()->isoFormat('MMM D, LT').' UTC'" />
</x-mail::rows>
<x-mail::rows>
<x-mail::row icon="shield" :label="__('emails.password_changed.not_you')" :hint="__('emails.password_changed.not_you_hint', ['domain' => $domain])" :url="route('password.request')" />
</x-mail::rows>
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }} {{ __('emails.common.security') }}</p>
</x-slot:footer>
</x-mail::email>
