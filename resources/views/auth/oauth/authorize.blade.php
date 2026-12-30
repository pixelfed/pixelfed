@extends('layouts.auth')

@php
    $user = request()->user();

    $scopeIcon = function (string $id): string {
        return match (true) {
            $id === 'follow' => 'person-add-outline',
            $id === 'push' => 'notifications-outline',
            $id === 'security:read' => 'shield-checkmark-outline',
            $id === 'security:write' => 'key-outline',
            $id === 'admin:read:domain_blocks' => 'globe-outline',
            $id === 'admin:write:domain_blocks' => 'hammer-outline',
            str_starts_with($id, 'admin:read') => 'server-outline',
            str_starts_with($id, 'admin:write') => 'construct-outline',
            str_starts_with($id, 'read') => 'eye-outline',
            str_starts_with($id, 'write') => 'create-outline',
            default => 'lock-open-outline',
        };
    };

    $scopeLevel = function (string $id): string {
        if (\App\Passport\ScopeRepository::isAdminScope($id)) {
            return 'danger';
        }

        return in_array($id, ['write', 'security:write'], true) ? 'warning' : 'default';
    };

    $requestedScopes = collect($scopes);
    $grantableScopes = $user->is_admin
        ? $requestedScopes
        : $requestedScopes->reject(fn ($scope) => \App\Passport\ScopeRepository::isAdminScope($scope->id));
    $droppedAdminScopes = $requestedScopes->count() - $grantableScopes->count();

    $levelRank = ['danger' => 0, 'warning' => 1, 'default' => 2];
    $sortedScopes = $grantableScopes
        ->sortBy(fn ($scope) => $levelRank[$scopeLevel($scope->id)])
        ->values();

    $visibleCount = 3;
    $visibleScopes = $sortedScopes->take($visibleCount);
    $hiddenScopes = $sortedScopes->slice($visibleCount);
    $official = in_array($client->name, ['Pixelfed for iOS', 'Pixelfed for Android'], true);

    $linkedAccounts = collect(\App\Services\Auth\LinkedAccountService::accounts(request(), $user, false))
        ->reject(fn ($account) => $account['is_active'])
        ->values();
    $authorizeUrl = request()->getRequestUri();
@endphp

@section('title', __('Authorize :app', ['app' => $client->name]))
@section('wide', true)

@section('content')
    <div class="mb-6 flex items-center justify-center" aria-hidden="true">
        @if ($official)
            <img src="/img/pixelfed-icon-color.svg" alt="" width="64" height="64" class="size-16 rounded-2xl">
        @else
            <div class="flex size-16 items-center justify-center rounded-2xl bg-ink font-display text-[26px] font-bold text-bg">{{ mb_strtoupper(mb_substr($client->name, 0, 1)) }}</div>
        @endif
        <div class="relative flex w-20 items-center justify-center text-dim">
            <span class="absolute inset-x-2 top-1/2 border-t-2 border-dashed border-line"></span>
            <x-auth.icon name="link-outline" class="relative size-5 bg-bg px-0.5 sm:bg-surface" />
        </div>
        <img src="{{ $user->profile?->avatarUrl() ?? url('/storage/avatars/default.jpg') }}" alt="" width="64" height="64" class="size-16 rounded-full border border-line bg-screen object-cover">
    </div>

    <x-auth.heading :title="__('Authorize :app', ['app' => $client->name])" class="items-center text-center">
        {{ __(':app wants to access your', ['app' => $client->name]) }} <span class="font-semibold text-ink">{{ '@'.$user->username }}</span> {{ __('account.') }}
    </x-auth.heading>

    <details class="group -mt-2 mb-6" data-oauth-accounts>
        <summary class="mx-auto flex w-fit cursor-pointer list-none items-center gap-1.5 rounded-full px-3 py-1.5 text-small font-semibold text-accent select-none hover:bg-tile [&::-webkit-details-marker]:hidden">
            {{ $linkedAccounts->isNotEmpty() ? __('Use a different account') : __('Use another account') }}
            <x-auth.icon name="chevron-down-outline" class="size-4 transition-transform group-open:rotate-180 motion-reduce:transition-none" />
        </summary>
        <div class="mt-3 overflow-hidden rounded-2xl border border-line">
            <ul class="divide-y divide-line">
                @foreach ($linkedAccounts as $account)
                    <li>
                        <form method="POST" action="{{ route('passport.authorizations.account') }}">
                            @csrf
                            <input type="hidden" name="id" value="{{ $account['id'] }}">
                            <input type="hidden" name="return" value="{{ $authorizeUrl }}">
                            <button type="submit" class="flex w-full items-center gap-3 px-4 py-3 text-left hover:bg-tile" data-oauth-account="{{ $account['id'] }}">
                                <img src="{{ $account['avatar'] }}" alt="" width="36" height="36" class="size-9 shrink-0 rounded-full bg-screen object-cover">
                                <span class="flex min-w-0 flex-1 flex-col leading-tight">
                                    <span class="truncate text-[15px] font-semibold text-ink">{{ $account['display_name'] ?: $account['username'] }}</span>
                                    <span class="truncate text-small text-mute">{{ '@'.$account['username'] }}</span>
                                </span>
                                @if ($account['needs_login'])
                                    <span class="shrink-0 text-small font-semibold text-accent">{{ __('Sign in again') }}</span>
                                @endif
                            </button>
                        </form>
                    </li>
                @endforeach
                <li>
                    <a href="{{ route('login', ['add' => 1, 'next' => $authorizeUrl]) }}" class="flex items-center gap-3 px-4 py-3 text-[15px] font-semibold text-ink hover:bg-tile" data-oauth-add-account>
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-tile"><x-auth.icon name="person-add-outline" class="size-5" /></span>
                        {{ __('Add account') }}
                    </a>
                </li>
            </ul>
        </div>
    </details>

    @if ($sortedScopes->isNotEmpty())
        <p class="mb-2 text-small font-semibold text-mute">{{ __('This app will be able to:') }}</p>

        @php
            $renderScope = function ($scope) use ($scopeIcon, $scopeLevel) {
                return ['icon' => $scopeIcon($scope->id), 'level' => $scopeLevel($scope->id), 'scope' => $scope];
            };
        @endphp

        <div class="overflow-hidden rounded-2xl border border-line">
            <ul class="divide-y divide-line">
                @foreach ($visibleScopes->map($renderScope) as $row)
                    @include('auth.oauth.partials.scope', $row)
                @endforeach
            </ul>

            @if ($hiddenScopes->isNotEmpty())
                <details class="group border-t border-line">
                    <summary class="flex cursor-pointer list-none items-center justify-center gap-1.5 px-4 py-3 text-small font-semibold text-accent select-none hover:bg-tile [&::-webkit-details-marker]:hidden">
                        <span class="group-open:hidden">{{ trans_choice('{1} Show :count more permission|[2,*] Show :count more permissions', $hiddenScopes->count()) }}</span>
                        <span class="hidden group-open:inline">{{ __('Show fewer permissions') }}</span>
                        <x-auth.icon name="chevron-down-outline" class="size-4 transition-transform group-open:rotate-180 motion-reduce:transition-none" />
                    </summary>
                    <ul class="divide-y divide-line border-t border-line">
                        @foreach ($hiddenScopes->map($renderScope) as $row)
                            @include('auth.oauth.partials.scope', $row)
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>
    @endif

    @if ($droppedAdminScopes > 0)
        <p class="mt-2 text-small text-mute">{{ __("This app also asked for admin permissions, which don't apply to your account.") }}</p>
    @endif

    <div class="mt-7 grid grid-cols-2 gap-3">
        <form method="POST" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="state" value="{{ $request->state }}">
            <input type="hidden" name="client_id" value="{{ $client->id }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <x-auth.button variant="secondary">{{ __('Cancel') }}</x-auth.button>
        </form>
        <form method="POST" action="{{ route('passport.authorizations.approve') }}">
            @csrf
            <input type="hidden" name="state" value="{{ $request->state }}">
            <input type="hidden" name="client_id" value="{{ $client->id }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <x-auth.button>{{ __('Authorize') }}</x-auth.button>
        </form>
    </div>

    <p class="mt-5 text-center text-small text-mute">
        {{ __('You can revoke this access at any time from') }} <a href="/settings/applications" class="font-semibold text-accent hover:underline">{{ __('your settings') }}</a>.
    </p>
@endsection

@section('after')
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        {{ __('Signed in as') }} <span class="font-semibold text-ink">{{ '@'.$user->username }}</span>. {{ __('Not you?') }}
        <button type="submit" class="font-semibold text-ink hover:underline">{{ __('Log out') }}</button>
    </form>
@endsection
