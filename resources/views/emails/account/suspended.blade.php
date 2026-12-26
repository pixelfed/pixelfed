<x-mail::email :preheader="__('emails.suspended.preheader')">
<x-mail::card :title="__('emails.suspended.title')">
<x-mail::text>{{ __('emails.suspended.text', ['domain' => $domain]) }}</x-mail::text>
@if (filled($suspension->reason))
<x-mail::quote :text="$suspension->reason" />
@endif
<x-mail::button :url="$url">{{ __('emails.suspended.button') }}</x-mail::button>
</x-mail::card>
<x-mail::rows>
<x-mail::row icon="person" :label="__('emails.common.account')" :value="'@'.$username" />
<x-mail::row icon="calendar" :label="__('emails.suspended.lifts')" :value="$suspension->ends_at ? $suspension->ends_at->isoFormat('LL') : __('emails.suspended.until')" />
</x-mail::rows>
<x-mail::rows>
@if ($suspension->appealable)
<x-mail::row icon="chat" :label="__('emails.suspended.appeal')" :hint="__('emails.suspended.appeal_hint')" :url="$url" />
@else
<x-mail::row icon="download" :label="__('emails.suspended.no_appeal')" :hint="__('emails.suspended.no_appeal_hint')" :url="$url" />
@endif
</x-mail::rows>
<x-slot:footer>
<p>{{ __('emails.common.from', ['domain' => $domain]) }}</p>
</x-slot:footer>
</x-mail::email>
