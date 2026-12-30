<x-mail::email :preheader="trans_choice('emails.inactive.text', $summary['posts'], ['count' => number_format($summary['posts'])])">
<x-mail::card :title="trans_choice('emails.inactive.title', $summary['months'])">
@if ($summary['photos'])
<x-slot:top>
<x-mail::strip :photos="$summary['photos']" />
</x-slot:top>
@endif
<x-mail::text>{{ trans_choice('emails.inactive.text', $summary['posts'], ['count' => number_format($summary['posts'])]) }}</x-mail::text>
<x-mail::button :url="$home">{{ __('emails.inactive.button', ['name' => $name]) }}</x-mail::button>
</x-mail::card>
@if ($summary['followers'] + $summary['likes'] + $summary['comments'] > 0)
<x-mail::rows :title="__('emails.inactive.since', ['date' => $since])">
<x-mail::row icon="person-add" :label="__('emails.inactive.followers')" :value="number_format($summary['followers'])" />
<x-mail::row icon="heart" :label="__('emails.inactive.likes')" :value="number_format($summary['likes'])" />
<x-mail::row icon="chat" :label="__('emails.inactive.comments')" :value="number_format($summary['comments'])" />
</x-mail::rows>
@endif
<x-mail::rows :title="__('emails.inactive.or')">
<x-mail::row icon="download" :label="__('emails.inactive.download')" :url="$download" />
<x-mail::row icon="bell-off" :label="__('emails.inactive.stop')" :url="$unsubscribe" />
</x-mail::rows>
<x-slot:footer>
<p>{{ __('emails.inactive.reason') }} {{ __('emails.common.no_tracking') }}</p>
</x-slot:footer>
</x-mail::email>
