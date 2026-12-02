<nav class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-small" aria-label="{{ __('Sign up help') }}">
    <a href="{{ route('login') }}" class="font-semibold text-ink hover:underline">{{ __('auth.login') }}</a>
    <a href="/auth/sign_up/resend-confirmation" class="font-semibold text-ink hover:underline">{{ __('Resend confirmation') }}</a>
    <a href="{{ route('help.curated-onboarding') }}" class="font-semibold text-ink hover:underline">{{ __('Help') }}</a>
    <a href="/site/contact" class="font-semibold text-ink hover:underline">{{ __('Contact') }}</a>
</nav>
