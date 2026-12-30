{!! '<'.'?xml version="1.0" encoding="UTF-8"?>' !!}
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/">
    <channel>
        <title>{{ $title }}</title>
        <link>{{ $link }}</link>
        <atom:link href="{{ $self }}" rel="self" type="application/rss+xml"/>
        <description>{{ $description }}</description>
        <lastBuildDate>{{ $now }}</lastBuildDate>
        <generator>Pixelfed</generator>
@foreach($items as $item)
        <item>
            <title>{{ $item['title'] }}</title>
            <link>{{ $item['link'] }}</link>
            <guid isPermaLink="true">{{ $item['link'] }}</guid>
@if($item['date'])
            <pubDate>{{ $item['date'] }}</pubDate>
@endif
@if($item['description'])
            <description>{{ $item['description'] }}</description>
@endif
@foreach($item['media'] as $media)
            <media:content url="{{ $media['url'] }}" medium="{{ $media['type'] === 'video' ? 'video' : 'image' }}">
@if($media['description'])
                <media:description>{{ $media['description'] }}</media:description>
@endif
            </media:content>
@endforeach
        </item>
@endforeach
    </channel>
</rss>
