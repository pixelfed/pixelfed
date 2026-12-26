@php($domain = config('pixelfed.domain.app'))
<x-mail::email :preheader="Str::limit($contact->message, 120)">
<x-mail::card :title="__('emails.support.admin_title')">
<x-mail::text>{{ __('emails.support.admin_text', ['username' => $contact->user->username, 'domain' => $domain]) }}</x-mail::text>
<x-mail::quote :text="$contact->message" />
<x-mail::button :url="$contact->adminUrl()">{{ __('emails.support.admin_button') }}</x-mail::button>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="document" :label="__('emails.support.ticket')" :value="$contact->id" />
<x-mail::row icon="person" :label="__('emails.common.account')" :value="'@'.$contact->user->username" />
<x-mail::row icon="chat" :label="__('emails.support.wants_reply')" :value="$contact->response_requested ? __('emails.support.yes') : __('emails.support.no')" />
</x-mail::rows>
<x-slot:footer>
<p>{{ __('emails.common.moderator', ['domain' => $domain]) }}</p>
</x-slot:footer>
</x-mail::email>
