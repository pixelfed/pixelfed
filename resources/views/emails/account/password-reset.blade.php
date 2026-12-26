@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="trans_choice('emails.reset.preheader', $minutes)">
<x-mail::card :title="__('emails.reset.title')">
<x-mail::text>{{ __('emails.reset.text') }}</x-mail::text>
<x-mail::button :url="$url">{{ __('emails.reset.button') }}</x-mail::button>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="person" :label="__('emails.common.account')" :value="'@'.$username" />
<x-mail::row icon="calendar" :label="__('emails.common.requested')" :value="now()->utc()->isoFormat('MMM D, LT').' UTC'" />
<x-mail::row icon="time" :label="__('emails.common.expires')" :value="trans_choice('emails.common.minutes', $minutes)" />
</x-mail::rows>
<x-mail::rows>
<x-mail::row icon="shield" :label="__('emails.reset.not_you')" :hint="__('emails.reset.not_you_hint')" />
</x-mail::rows>
<x-mail::fallback :url="$url" />
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }}</p>
</x-slot:footer>
</x-mail::email>
