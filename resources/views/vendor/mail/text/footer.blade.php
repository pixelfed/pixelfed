--

{{ $slot }}

<x-mail::links :links="[__('emails.common.help') => route('site.help'), __('emails.common.contact') => route('site.contact')]" />
