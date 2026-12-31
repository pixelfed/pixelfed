@php
    $name = trim((string) ($account['display_name'] ?? '')) ?: $account['username'];
    $domain = config('pixelfed.domain.app');
    $video = in_array($status['pf_type'], ['video', 'video:album'], true);
    $album = in_array($status['pf_type'], ['photo:album', 'photo:video:album', 'video:album'], true) && count($media) > 1;
    $first = $media[0];
    $alt = fn ($item) => is_string($item['description'] ?? null) && $item['description'] !== '' ? $item['description'] : 'Photo by @'.$account['username'];
    $text = trim((string) ($status['content_text'] ?? ''));
@endphp
<x-embed.page :title="($video ? 'Video' : 'Photo').' by @'.$account['username'].' on '.config_cache('app.name')" :theme="$theme">
<article class="card">
    <header class="head">
        <a href="{{ $profileUrl }}"><img class="avatar" src="{{ $account['avatar'] }}" alt="" width="36" height="36"></a>
        <a class="who" href="{{ $profileUrl }}">
            <span class="name"><bdi>{{ $name }}</bdi></span>
            <span class="handle">{{ '@'.$account['username'] }} · {{ $domain }}</span>
        </a>
        <a class="btn" href="{{ $followUrl }}">Follow</a>
    </header>

    @if ($album)
        <div class="media" style="aspect-ratio: {{ $ratio }}" data-slides>
            <div class="slides">
                @foreach ($media as $item)
                    @if ($item['type'] === 'video')
                        <a class="slide" style="position: relative" href="{{ $status['url'] }}" aria-label="Watch the video on {{ config_cache('app.name') }}">
                            <img src="{{ $item['preview_url'] ?? '' }}" alt="{{ $alt($item) }}" loading="lazy">
                            <span class="play" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 512 512" fill="currentColor" style="margin-left: 4px"><path d="M133 440a35.37 35.37 0 01-17.5-4.67c-12-6.8-19.46-20-19.46-34.33V111c0-14.37 7.46-27.53 19.46-34.33a35.13 35.13 0 0135.77.45l247.85 148.36a36 36 0 010 61l-247.89 148.4A35.5 35.5 0 01133 440z"/></svg></span>
                        </a>
                    @else
                        <a class="slide" href="{{ $status['url'] }}"><img src="{{ $item['url'] ?? $item['preview_url'] }}" alt="{{ $alt($item) }}" loading="lazy"></a>
                    @endif
                @endforeach
            </div>
            <span class="badge count" style="top: 12px; right: 12px">1 / {{ count($media) }}</span>
            <button type="button" class="arrow prev" aria-label="Previous photo" hidden><svg aria-hidden="true" width="14" height="14" viewBox="0 0 512 512"><path fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="56" d="M328 112L184 256l144 144"/></svg></button>
            <button type="button" class="arrow next" aria-label="Next photo"><svg aria-hidden="true" width="14" height="14" viewBox="0 0 512 512"><path fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="56" d="M184 112l144 144-144 144"/></svg></button>
            <span class="dots" aria-hidden="true">
                @foreach ($media as $item)
                    <span @class(['dot', 'on' => $loop->first])></span>
                @endforeach
            </span>
        </div>
    @else
        <a class="media" style="aspect-ratio: {{ $ratio }}" href="{{ $status['url'] }}" @if ($video) aria-label="Watch the video on {{ config_cache('app.name') }}" @endif>
            <img src="{{ $video ? ($first['preview_url'] ?? '') : ($first['url'] ?? $first['preview_url']) }}" alt="{{ $alt($first) }}">
            @if ($video)
                <span class="play" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 512 512" fill="currentColor" style="margin-left: 4px"><path d="M133 440a35.37 35.37 0 01-17.5-4.67c-12-6.8-19.46-20-19.46-34.33V111c0-14.37 7.46-27.53 19.46-34.33a35.13 35.13 0 0135.77.45l247.85 148.36a36 36 0 010 61l-247.89 148.4A35.5 35.5 0 01133 440z"/></svg></span>
            @endif
        </a>
    @endif

    @if ($compact)
        <div class="foot">
            <span class="muted">{{ now()->parse($status['created_at'])->diffForHumans() }}</span>
            <a class="view" href="{{ $status['url'] }}">View on {{ config_cache('app.name') }}</a>
        </div>
    @else
        <div class="bar">
            @if ($likes)
                <span class="stat"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 512 512" fill="#ef4444"><path d="M256 448a32 32 0 01-18-5.57c-78.59-53.35-112.62-89.93-131.39-112.8-40-48.75-59.15-98.8-58.61-153C48.63 114.52 98.46 64 159.08 64c44.08 0 74.61 24.83 92.39 45.51a6 6 0 009.06 0C278.31 88.81 308.84 64 352.92 64c60.62 0 110.45 50.52 111.08 112.64.54 54.21-18.63 104.26-58.61 153-18.77 22.87-52.8 59.45-131.39 112.8a32 32 0 01-18 5.56z"/></svg><span>{{ number_format((int) ($status['favourites_count'] ?? 0)) }}</span><span class="vh"> likes</span></span>
                <span class="stat"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 512 512"><path fill="none" stroke="currentColor" stroke-linecap="round" stroke-miterlimit="10" stroke-width="32" d="M87.49 380c1.19-4.38-1.44-10.47-3.95-14.86a44.86 44.86 0 00-2.54-3.8 199.81 199.81 0 01-33-110C47.65 139.09 140.73 48 255.83 48 356.21 48 440 117.54 459.58 209.85a199 199 0 014.42 41.64c0 112.41-89.49 204.93-204.59 204.93-18.3 0-43-4.6-56.47-8.37s-26.92-8.77-30.39-10.11a31.09 31.09 0 00-11.12-2.07 30.71 30.71 0 00-12.09 2.43l-67.83 24.48a16 16 0 01-4.67 1.22 9.6 9.6 0 01-9.57-9.74 15.85 15.85 0 01.6-3.29z"/></svg><span>{{ number_format((int) ($status['reply_count'] ?? 0)) }}</span><span class="vh"> comments</span></span>
            @endif
            <a class="view" href="{{ $status['url'] }}">View on {{ config_cache('app.name') }}</a>
        </div>
        @if ($caption && $text !== '')
            <p class="caption"><b>{{ $account['username'] }}</b> {{ $text }}</p>
        @endif
        <a class="time" href="{{ $status['url'] }}"><time datetime="{{ $status['created_at'] }}">{{ now()->parse($status['created_at'])->diffForHumans() }}</time></a>
    @endif
</article>
</x-embed.page>
