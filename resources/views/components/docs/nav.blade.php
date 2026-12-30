@php
    $groups = [
        __('helpcenter.helpcenter') => [
            ['label' => __('Overview'), 'href' => '/site/help', 'match' => ['site/help']],
            ['label' => __('helpcenter.gettingStarted'), 'href' => '/site/kb/getting-started', 'match' => ['site/kb/getting-started']],
            ['label' => __('helpcenter.sharingMedia'), 'href' => '/site/kb/sharing-media', 'match' => ['site/kb/sharing-media']],
            ['label' => __('helpcenter.profile'), 'href' => '/site/kb/your-profile', 'match' => ['site/kb/your-profile', 'site/kb/account-migration']],
            ['label' => __('helpcenter.hashtags'), 'href' => '/site/kb/hashtags', 'match' => ['site/kb/hashtags', 'site/kb/tagging-people']],
            ['label' => __('helpcenter.discover'), 'href' => '/site/kb/discover', 'match' => ['site/kb/discover']],
            ['label' => __('helpcenter.timelines'), 'href' => '/site/kb/timelines', 'match' => ['site/kb/timelines']],
            ['label' => __('helpcenter.directMessages'), 'href' => '/site/kb/direct-messages', 'match' => ['site/kb/direct-messages']],
            ['label' => __('helpcenter.stories'), 'href' => '/site/kb/stories', 'match' => ['site/kb/stories'], 'show' => (bool) config_cache('instance.stories.enabled')],
            ['label' => __('Import'), 'href' => '/site/kb/import', 'match' => ['site/kb/import']],
            ['label' => __('Curated onboarding'), 'href' => '/site/kb/curated-onboarding', 'match' => ['site/kb/curated-onboarding'], 'show' => (bool) config_cache('instance.curated_registration.enabled')],
            ['label' => __('Parental controls'), 'href' => '/site/kb/parental-controls', 'match' => ['site/kb/parental-controls'], 'show' => (bool) config('instance.parental_controls.enabled')],
        ],
        __('Safety') => [
            ['label' => __('helpcenter.communityGuidelines'), 'href' => '/site/kb/community-guidelines', 'match' => ['site/kb/community-guidelines']],
            ['label' => __('helpcenter.safetyTips'), 'href' => '/site/kb/safety-tips', 'match' => ['site/kb/safety-tips']],
            ['label' => __('helpcenter.controllingVisibility'), 'href' => '/site/kb/controlling-visibility', 'match' => ['site/kb/controlling-visibility']],
            ['label' => __('helpcenter.blockingAccounts'), 'href' => '/site/kb/blocking-accounts', 'match' => ['site/kb/blocking-accounts']],
            ['label' => __('helpcenter.reportSomething'), 'href' => '/site/kb/report-something', 'match' => ['site/kb/report-something']],
        ],
        __('This server') => [
            ['label' => __('site.about'), 'href' => '/site/about', 'match' => ['site/about']],
            ['label' => __('Newsroom'), 'href' => '/site/newsroom', 'match' => ['site/newsroom*']],
            ['label' => __('site.contact-us'), 'href' => '/site/contact', 'match' => ['site/contact'], 'show' => (bool) (config('instance.contact.enabled') || config('instance.email'))],
            ['label' => __('site.language'), 'href' => '/site/language', 'match' => ['site/language']],
            ['label' => __('site.fediverse'), 'href' => '/site/fediverse', 'match' => ['site/fediverse', 'site/kb/what-is-the-fediverse']],
            ['label' => __('site.opensource'), 'href' => '/site/open-source', 'match' => ['site/open-source', 'site/developer-api']],
            ['label' => __('site.terms'), 'href' => '/site/terms', 'match' => ['site/terms']],
            ['label' => __('site.privacy'), 'href' => '/site/privacy', 'match' => ['site/privacy']],
        ],
    ];
@endphp
<nav aria-label="{{ __('Help topics') }}" class="flex flex-col gap-6">
    @foreach ($groups as $heading => $links)
        <div class="flex flex-col gap-1">
            <p class="px-3 pb-1 text-micro font-semibold text-mute uppercase">{{ $heading }}</p>
            <ul class="flex flex-col">
                @foreach ($links as $link)
                    @continue(($link['show'] ?? true) === false)
                    @php($active = request()->is(...$link['match']))
                    <li>
                        <a
                            href="{{ $link['href'] }}"
                            @if ($active) aria-current="page" @endif
                            @class([
                                'flex min-h-10 items-center rounded-xl px-3 text-[15px]',
                                'bg-tile font-semibold text-ink' => $active,
                                'text-ink-soft hover:bg-tile hover:text-ink' => ! $active,
                            ])
                        >{{ $link['label'] }}</a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>
