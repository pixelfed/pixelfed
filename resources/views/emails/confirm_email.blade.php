@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="__('emails.confirm.preheader', ['username' => $verify->user->username])">
<x-mail::card :title="__('emails.confirm.title')">
<x-mail::text>{{ __('emails.confirm.text') }}</x-mail::text>
<x-mail::button :url="$verify->url()">{{ __('emails.confirm.button') }}</x-mail::button>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="person" :label="__('emails.common.username')" :value="'@'.$verify->user->username" />
<x-mail::row icon="mail" :label="__('emails.common.email')" :value="$verify->email" />
<x-mail::row icon="time" :label="__('emails.common.expires')" :value="trans_choice('emails.common.hours', $hours)" />
</x-mail::rows>
<x-mail::rows>
<x-mail::row icon="shield" :label="__('emails.confirm.not_you')" :hint="__('emails.confirm.not_you_hint')" />
</x-mail::rows>
<x-mail::fallback :url="$verify->url()" />
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }}</p>
</x-slot:footer>
</x-mail::email>
