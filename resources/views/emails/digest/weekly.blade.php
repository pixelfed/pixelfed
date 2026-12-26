<x-mail::email :preheader="__('emails.digest.preheader', ['name' => $name, 'from' => $from, 'to' => $to])">
<x-mail::card :title="__('emails.digest.title')">
<x-mail::text>{{ __('emails.digest.dates', ['from' => $from, 'to' => $to]) }}</x-mail::text>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="heart" :label="__('emails.digest.likes')" :value="number_format($digest['likes'])" />
<x-mail::row icon="chat" :label="__('emails.digest.comments')" :value="number_format($digest['comments'])" />
<x-mail::row icon="person-add" :label="__('emails.digest.followers')" :value="number_format($digest['followers'])" />
</x-mail::rows>
@if ($digest['photos'])
<x-mail::photos :photos="$digest['photos']" :title="__('emails.digest.following')" />
@endif
@if ($digest['new_followers'])
<x-mail::rows :title="__('emails.digest.followers')">
@foreach ($digest['new_followers'] as $follower)
<x-mail::row icon="person" :label="$follower['acct']" :url="$follower['url']" />
@endforeach
</x-mail::rows>
@endif
<x-mail::button :url="$home">{{ __('emails.digest.button') }}</x-mail::button>
<x-slot:footer>
<p>{{ __('emails.digest.reason') }}</p>
<p>{{ __('emails.common.no_tracking') }}</p>
<x-mail::links :links="[__('emails.common.unsubscribe') => $unsubscribe, __('emails.common.settings') => $settings]" />
</x-slot:footer>
</x-mail::email>
