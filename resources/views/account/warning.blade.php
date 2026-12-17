@extends('layouts.auth')

@php
    $type = (string) $interstitial->type;
    $copy = match ($type) {
        'post.cw' => [
            'title' => __('We added a content warning to your post'),
            'body' => __('Your post contains sensitive or offensive material that does not follow our :guidelines, so it now shows behind a content warning.'),
            'appeal' => true,
        ],
        'post.unlist' => [
            'title' => __('Your post was unlisted'),
            'body' => __('We removed your post from public timelines because it does not follow our :guidelines. People can still see it on your profile.'),
            'appeal' => true,
        ],
        'post.removed' => [
            'title' => __('Your post was removed'),
            'body' => __('We removed your post because it does not follow our :guidelines. If it happens again, your account may be restricted or disabled.'),
            'appeal' => false,
        ],
        'post.autospam' => [
            'title' => __('Your post is being reviewed'),
            'body' => __('Your recent post looks like it could be spam, so our moderation team will review it. Please make sure your posts follow our :guidelines.'),
            'appeal' => false,
        ],
        default => [
            'title' => __('A moderator reviewed your post'),
            'body' => __('Please review our :guidelines before you continue.'),
            'appeal' => false,
        ],
    };
    $guidelines = '<a href="'.e(route('help.community-guidelines')).'" class="font-semibold text-ink underline underline-offset-2">'.e(__('Community Guidelines')).'</a>';
    $caption = trim(strip_tags((string) ($meta['caption'] ?? '')));
    $postedAt = ! empty($meta['created_at']) ? \Illuminate\Support\Carbon::parse($meta['created_at']) : null;
    $isComment = ! $interstitial->has_media && ($meta['type'] ?? null) === 'reply';
    $id = encrypt($interstitial->id);
    $appealError = $errors->first('appeal_message') ?: null;
@endphp

@section('title', $copy['title'])
@section('wide', '1')

@section('content')
    <x-auth.heading :title="$copy['title']">
        {!! str_replace(':guidelines', $guidelines, e($copy['body'])) !!}
    </x-auth.heading>

    <section aria-label="{{ $isComment ? __('Comment details') : __('Post details') }}" class="mb-7 flex flex-col gap-3 rounded-2xl bg-tile px-4 py-4">
        <p class="text-small font-semibold text-mute">{{ $isComment ? __('Your comment') : __('Your post') }}</p>
        @if ($caption !== '')
            <p class="text-[15px] leading-[1.45] wrap-anywhere">{{ \Illuminate\Support\Str::limit($caption, 280) }}</p>
        @elseif ($interstitial->has_media)
            <p class="text-[15px] leading-[1.45] text-mute">{{ __('A post with photos or videos and no caption.') }}</p>
        @endif
        @if ($postedAt)
            <time datetime="{{ $postedAt->toIso8601String() }}" class="text-small text-mute">{{ __('Posted :date', ['date' => $postedAt->toFormattedDayDateString()]) }}</time>
        @endif
    </section>

    <form method="POST" action="{{ url('/i/warning') }}" class="flex flex-col gap-3">
        @csrf
        <input type="hidden" name="id" value="{{ $id }}">
        <input type="hidden" name="type" value="{{ $type }}">
        <input type="hidden" name="action" value="confirm">
        <x-auth.button>{{ __('I understand') }}</x-auth.button>
    </form>

    @if ($copy['appeal'])
        <details class="group mt-3" @if ($appealError) open @endif>
            <summary class="flex h-[52px] cursor-pointer list-none items-center justify-center rounded-full border-[1.5px] border-ink text-[16px] font-semibold group-open:hidden [&::-webkit-details-marker]:hidden">
                {{ __('Request an appeal') }}
            </summary>
            <form method="POST" action="{{ url('/i/warning') }}" class="flex flex-col gap-4 pt-5">
                @csrf
                <input type="hidden" name="id" value="{{ $id }}">
                <input type="hidden" name="type" value="{{ $type }}">
                <input type="hidden" name="action" value="appeal">
                <x-auth.textarea
                    name="appeal_message"
                    :label="__('Why should we take another look?')"
                    :error="$appealError"
                    :hint="__('A moderator will read this and get back to you.')"
                    :max="500"
                    rows="4"
                />
                <x-auth.button variant="secondary">{{ __('Send appeal') }}</x-auth.button>
            </form>
        </details>
    @endif
@endsection

@section('after')
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        {{ __('Not you?') }} <button type="submit" class="font-semibold text-ink hover:underline">{{ __('Log out') }}</button>
    </form>
@endsection
