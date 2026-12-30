<x-embed.page :title="config_cache('app.name').' embed'" :theme="$theme">
<article class="card">
    <div class="gone">
        <span class="icon" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 512 512" fill="none" stroke="currentColor" stroke-width="32" stroke-linecap="round" stroke-linejoin="round"><path d="M432 112V96a48.14 48.14 0 00-48-48H64a48.14 48.14 0 00-48 48v256a48.14 48.14 0 0048 48h16"/><rect x="96" y="128" width="400" height="336" rx="46" ry="46"/><path d="M96 128l400 336"/></svg></span>
        @if ($kind === 'profile')
            <b>This profile isn't available</b>
            <p>It may have been deleted or made private, or its owner turned off embeds.</p>
        @else
            <b>This post isn't available</b>
            <p>It may have been deleted or made private, or its author turned off embeds.</p>
        @endif
        <a href="{{ url('/') }}">Go to {{ config('pixelfed.domain.app') }}</a>
    </div>
</article>
</x-embed.page>
