@php($domain = config('pixelfed.domain.app'))
@php($name = config_cache('app.name'))
<x-mail::email :preheader="__('emails.parental_invite.preheader', ['parent' => $verify->parent->username])">
<x-mail::card :title="__('emails.parental_invite.title', ['name' => $name])">
<x-mail::text>{{ __('emails.parental_invite.text', ['parent' => $verify->parent->username]) }}</x-mail::text>
<x-mail::button :url="$verify->inviteUrl()">{{ __('emails.parental_invite.button') }}</x-mail::button>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="person" :label="__('emails.parental_invite.invited_by')" :value="'@'.$verify->parent->username" />
<x-mail::row icon="shield" :label="__('emails.parental_invite.check')" :hint="__('emails.parental_invite.check_hint')" />
</x-mail::rows>
<x-mail::fallback :url="$verify->inviteUrl()" />
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }} {{ __('emails.common.no_reply') }}</p>
</x-slot:footer>
</x-mail::email>
