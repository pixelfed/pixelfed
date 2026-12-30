@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="$summary">
<x-mail::card :title="__('emails.report.title', ['reason' => $reason])">
<x-mail::text>{{ $summary }}</x-mail::text>
<x-mail::button :url="$url">{{ __('emails.report.button') }}</x-mail::button>
</x-mail::card>
@if ($post)
<x-mail::rows :title="__('emails.report.post')">
<x-mail::row icon="person" :label="'@'.$post['acct']" :value="$post['posted']" />
@if (filled($post['text']))
<x-mail::row icon="chat" :label="$post['text']" />
@endif
@if ($post['media'] > 0)
<x-mail::row icon="eye-off" :label="trans_choice('emails.report.media', $post['media'])" :hint="__('emails.report.media_hint')" />
@endif
</x-mail::rows>
@endif
<x-mail::rows :title="__('emails.report.number', ['id' => $id])">
<x-mail::row icon="flag" :label="__('emails.report.reason')" :value="$reason" />
@if ($reporter)
<x-mail::row icon="person" :label="__('emails.report.reported_by')" :value="'@'.$reporter" />
@endif
<x-mail::row icon="albums" :label="__('emails.report.open')" :value="number_format($open)" />
</x-mail::rows>
@if ($account)
<x-mail::rows :title="__('emails.report.about', ['username' => $account['acct']])">
<x-mail::row icon="calendar" :label="__('emails.report.joined')" :value="$account['joined']" />
<x-mail::row icon="images" :label="__('emails.report.posts')" :value="$account['posts']" />
<x-mail::row icon="people" :label="__('emails.report.followers')" :value="$account['followers']" />
</x-mail::rows>
@endif
<x-slot:footer>
<p>{{ __('emails.common.moderator', ['domain' => $domain]) }}</p>
</x-slot:footer>
</x-mail::email>
