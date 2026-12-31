@php
    $name = trim((string) ($account['display_name'] ?? '')) ?: $account['username'];
    $bio = trim(html_entity_decode((string) ($account['note_text'] ?? ''), ENT_QUOTES | ENT_HTML5));
    $site = config_cache('app.name');
@endphp
<x-embed.page :title="'@'.$account['username'].' on '.$site" :theme="$theme">
<article class="card">
    <div class="profile">
        <div class="top">
            <a href="{{ $profileUrl }}"><img class="avatar" src="{{ $account['avatar'] }}" alt="" width="64" height="64"></a>
            <div class="who">
                <a class="name" href="{{ $profileUrl }}"><bdi>{{ $name }}</bdi></a>
                <span class="handle">{{ '@'.$account['username'] }} · {{ config('pixelfed.domain.app') }}</span>
                <span class="counts"><b>{{ number_format((int) ($account['statuses_count'] ?? 0)) }}</b> <span>posts</span>@if ($followers)&nbsp;&nbsp;<b>{{ number_format((int) ($account['followers_count'] ?? 0)) }}</b> <span>followers</span>@endif</span>
            </div>
        </div>
        @if ($bio !== '')
            <p class="bio">{{ $bio }}</p>
        @endif
        <div class="actions">
            <a class="btn" href="{{ $followUrl }}">Follow</a>
            <a class="btn soft" href="{{ $profileUrl }}">View profile</a>
        </div>
    </div>
    @if ($tiles)
        <div class="grid">
            @foreach ($tiles as $tile)
                <a class="tile" href="{{ $tile['url'] }}">
                    <img src="{{ $tile['image'] }}" alt="{{ $tile['alt'] ?? 'Post by @'.$account['username'] }}" loading="lazy">
                    @if (in_array($tile['kind'], ['photo:album', 'photo:video:album', 'video:album'], true))
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 512 512" fill="currentColor"><path d="M416 80H96a64.07 64.07 0 00-64 64v224a64.07 64.07 0 0064 64h320a64.07 64.07 0 0064-64V144a64.07 64.07 0 00-64-64zM128 48h256a16 16 0 000-32H128a16 16 0 000 32z"/></svg>
                    @elseif ($tile['kind'] === 'video')
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 512 512" fill="currentColor"><path d="M133 440a35.37 35.37 0 01-17.5-4.67c-12-6.8-19.46-20-19.46-34.33V111c0-14.37 7.46-27.53 19.46-34.33a35.13 35.13 0 0135.77.45l247.85 148.36a36 36 0 010 61l-247.89 148.4A35.5 35.5 0 01133 440z"/></svg>
                    @endif
                </a>
            @endforeach
        </div>
    @else
        <p class="empty">No posts yet.</p>
    @endif
    <div class="foot">
        <a class="view" style="margin-left: 0" href="{{ $profileUrl }}">View more on {{ $site }}</a>
        <span class="muted">{{ config('pixelfed.domain.app') }}</span>
    </div>
</article>
</x-embed.page>
