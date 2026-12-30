@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="Str::limit($activity->message, 120)">
<x-mail::card :title="__('emails.application.reply_title')">
<x-mail::text>{{ __('emails.application.reply_text', ['username' => $activity->application?->username]) }}</x-mail::text>
<x-mail::quote :text="$activity->message" />
<x-mail::button :url="$activity->adminReviewUrl()">{{ __('emails.application.reply_button') }}</x-mail::button>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="document" :label="__('emails.application.number')" :value="$activity->register_id" />
<x-mail::row icon="mail" :label="__('emails.common.email')" :value="$activity->application?->email" />
</x-mail::rows>
<x-slot:footer>
<p>{{ __('emails.common.moderator', ['domain' => $domain]) }}</p>
</x-slot:footer>
</x-mail::email>
