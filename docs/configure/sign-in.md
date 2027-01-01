---
title: Sign-in options
description: Apps, two-factor, OpenID Connect and Sign in with Mastodon.
---

## Apps

Apps sign people in with OAuth, which is on by default. It needs a pair of keys that you create once:

```bash [Shell]
php artisan passport:keys
php artisan passport:client --personal
```

The keys are saved as `storage/oauth-private.key` and `storage/oauth-public.key`. If Pixelfed can't write to disk, put them in :env[PASSPORT_PRIVATE_KEY] and :env[PASSPORT_PUBLIC_KEY].

People stay signed in for a year by default. Change that with :env[OAUTH_TOKEN_DAYS] and :env[OAUTH_REFRESH_DAYS]. Turn on :env[OAUTH_PAT_ENABLED] to let people create their own access tokens for scripts and bots.

### Review apps

**Admin › Apps** lists every app people use here, how many people use it and what it can do. You can revoke one, which signs everyone out of it.

By default anyone can register an app, and most third party apps need that. If you want to check new ones first, turn on **Review new apps first** (:env[OAUTH_REVIEW_APPS]).

## Two-factor authentication

People can turn on two-factor in **Settings › Security** with any authenticator app. If someone loses their phone and their recovery codes, turn it off for them:

```bash [Shell]
php artisan user:2fa username
```

## OpenID Connect

People can sign in through Keycloak, Authentik, Authelia, Zitadel or any other OpenID Connect provider.

1. Create a client for Pixelfed in your provider, with `https://pixelfed.example/auth/oidc/callback` as the redirect URL.
2. Copy the client ID, the secret and the provider's addresses into `.env`:

```ini [.env]
PF_OIDC_ENABLED=true
PF_OIDC_CLIENT_ID=pixelfed
PF_OIDC_CLIENT_SECRET=your-secret
PF_OIDC_SCOPES="openid profile email"
PF_OIDC_AUTHORIZE_URL=https://id.example.com/application/o/authorize/
PF_OIDC_TOKEN_URL=https://id.example.com/application/o/token/
PF_OIDC_PROFILE_URL=https://id.example.com/application/o/userinfo/
PF_OIDC_USERNAME_FIELD=preferred_username
PF_OIDC_FIELD_ID=sub
```

:env[PF_OIDC_USERNAME_FIELD] is the field that becomes the Pixelfed username. :env[PF_OIDC_FIELD_ID] is the field that stays the same for a person every time they sign in.

## Sign in with Mastodon

People with a Mastodon account can use it to create a Pixelfed account. It copies their name and avatar, and they can choose to follow the same people.

```ini [.env]
PF_LOGIN_WITH_MASTODON_ENABLED=true
PF_LOGIN_WITH_MASTODON_DOMAINS="mastodon.art,photog.social"
```

mastodon.social, mastodon.online, mstdn.social and mas.to are always allowed, and `PF_LOGIN_WITH_MASTODON_DOMAINS` adds more. To allow only your own list, turn on :env[PF_LOGIN_WITH_MASTODON_ONLY_CUSTOM].

Pixelfed asks pixelfed.org how many servers a Mastodon account has already joined this way, so one account can't sign up everywhere. The limit is :env[PF_LOGIN_WITH_MASTODON_MAX_USES_LIMIT].

## LDAP

Pixelfed can't talk to LDAP itself. Use an OpenID Connect provider that connects to your LDAP server, such as Authentik or Keycloak.
