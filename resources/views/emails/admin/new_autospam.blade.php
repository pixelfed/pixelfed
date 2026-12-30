@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="__('emails.autospam.text')">
<x-mail::card :title="__('emails.autospam.title')">
<x-mail::text>{{ __('emails.autospam.text') }}</x-mail::text>
<x-mail::button :url="$url">{{ __('emails.autospam.button') }}</x-mail::button>
</x-mail::card>
@if ($post)
<x-mail::rows :title="__('emails.autospam.number', ['id' => $id])">
<x-mail::row icon="person" :label="'@'.$post['acct']" :value="$post['posted']" />
@if (filled($post['text']))
<x-mail::row icon="chat" :label="$post['text']" />
@endif
@if ($post['media'] > 0)
<x-mail::row icon="eye-off" :label="trans_choice('emails.report.media', $post['media'])" :hint="__('emails.report.media_hint')" />
@endif
</x-mail::rows>
@endif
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
