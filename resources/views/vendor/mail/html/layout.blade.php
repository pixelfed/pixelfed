@props(['preheader' => null])
@php($brand = \App\Services\BrandingService::email())
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no, date=no, address=no, email=no, url=no">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title>{{ config_cache('app.name') }}</title>
<style>
.body .button { background-color: {{ $brand['button'] }}; }
.body .button-link { color: {{ $brand['on_button'] }}; }
.body .link, .body .markdown p a { color: {{ $brand['link'] }}; }
@media only screen and (max-width: 600px) {
.wrapper-cell { padding: 24px 12px 32px !important; }
.card-cell { padding: 26px 22px !important; }
.photo-cell { padding: 14px 16px 16px !important; }
.photo-cell-small { padding: 10px 12px 12px !important; }
}
@media (prefers-color-scheme: dark) {
.body, .wrapper { background-color: #0b0b0c !important; }
.card, .group { background-color: #1c1c1e !important; }
.quote { background-color: #2c2c2e !important; }
.title, .code, .name, .row-label, .row-link, .photo-name, .photo-name a, .quote-cell { color: #f5f5f7 !important; }
.text, .markdown, .markdown p, .markdown li, .markdown td, .markdown h1, .markdown h2, .markdown h3, .photo-caption { color: #d2d2d7 !important; }
.domain, .row-value, .row-hint, .block-title-cell, .footer p, .footer a, .photo-likes { color: #a1a1a6 !important; }
.row-label, .row-value, .markdown th, .markdown td { border-color: #2c2c2e !important; }
.button { background-color: {{ $brand['button_dark'] }} !important; }
.button-link { color: {{ $brand['on_button_dark'] }} !important; }
.link, .markdown p a { color: {{ $brand['link_dark'] }} !important; }
.mark-light { display: none !important; }
.mark-dark { display: block !important; max-height: none !important; overflow: visible !important; }
}
</style>
</head>
<body class="body">
@if (filled($preheader))
<div class="preheader">{{ $preheader }}{!! str_repeat('&#847;&zwnj;&nbsp;', 60) !!}</div>
@endif
<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="wrapper-cell" align="center">
<!--[if mso]><table width="540" align="center" cellpadding="0" cellspacing="0" role="presentation"><tr><td><![endif]-->
<table class="content" width="100%" align="center" cellpadding="0" cellspacing="0" role="presentation">
{{ $header ?? '' }}
<tr>
<td>
{{ $slot }}
</td>
</tr>
{{ $footer ?? '' }}
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td>
</tr>
</table>
</body>
</html>
