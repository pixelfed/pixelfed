@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="Str::limit($verify->reason_to_join, 120)">
<x-mail::card :title="__('emails.application.admin_title')">
<x-mail::text>{{ __('emails.application.admin_text', ['username' => $verify->username, 'domain' => $domain]) }}</x-mail::text>
@if (filled($verify->reason_to_join))
<x-mail::quote :text="Str::limit($verify->reason_to_join, 300)" />
@endif
<x-mail::button :url="$verify->adminReviewUrl()">{{ __('emails.application.admin_button') }}</x-mail::button>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="document" :label="__('emails.application.number')" :value="$verify->id" />
<x-mail::row icon="person" :label="__('emails.common.username')" :value="'@'.$verify->username" />
<x-mail::row icon="mail" :label="__('emails.common.email')" :value="$verify->email" />
</x-mail::rows>
<x-slot:footer>
<p>{{ __('emails.common.moderator', ['domain' => $domain]) }}</p>
</x-slot:footer>
</x-mail::email>
