---
title: Registration
description: Open signups, signups with approval, and invites.
---

Choose who can join under **Admin › Settings › Registration**:

| Mode | What happens | In `.env` |
| --- | --- | --- |
| Open | Anyone can create an account | `OPEN_REGISTRATION=true` |
| With approval | People apply, and staff approve or reject them | `OPEN_REGISTRATION=false` and `INSTANCE_CUR_REG=true` |
| Closed | Nobody can sign up without an invite | `OPEN_REGISTRATION=false` and `INSTANCE_CUR_REG=false` |

## Open signups

Spam accounts will find an open server quickly. Before you open yours:

- Keep **Require email verification** on.
- Turn on a [captcha](/configure/security#captcha).
- Turn on [autospam](/configure/security#autospam).
- Look at [signup protection](/operate/signup-protection), which can stop signups by network, country, IP address, email or username.

Signups close by themselves when you reach :env[PF_MAX_USERS] accounts, which is 1,000 by default. Raise it if you expect more.

## Signups with approval

People say why they want to join and confirm their email address. Their application then shows up under **Admin › Onboarding**, where staff can approve it, reject it or ask a question first. Questions go out by email with a link to reply. You can save messages you send often as templates.

To hear about new applications by email:

```ini [.env]
INSTANCE_CUR_REG_NOTIFY_ADMIN_ON_VERIFY=true
INSTANCE_CUR_REG_NOTIFY_ADMIN_TO_USERNAMES="admin,moderator"
```

:env[INSTANCE_CUR_REG_NOTIFY_ADMIN_ON_VERIFY_BUNDLE] sends one summary a day instead.

## Invites

Create invite links under **Admin › Invites**. They work even when signups are closed. For each link you can set how many people can use it, when it expires and a welcome message, and you can have it skip email verification.

`php artisan admin:invite` does the same from the command line. Set :env[PF_ADMIN_INVITES_ENABLED] to `false` to turn invites off.

Older versions let members invite people too. That was removed in 0.16.

## New members

Accounts start with a few limits. For the first 7 days people can't put links in captions, send direct messages or show up in trending. Change this under **Admin › Roles**, in the **New member** role. See [Roles](/operate/admin-dashboard#what-members-can-do).

You can also welcome people with [starter kits](/features/starter-kits) and have them follow a few accounts when they join, under **Admin › Settings › Moderation**.

## Signing up in the apps

People can create an account in the official apps when signups are open and :env[PF_ALLOW_APP_REGISTRATION] and :env[APP_REGISTER] are on. They confirm their email in a browser, then go back to the app.

If someone never gets the email, this prints a link you can send them:

```bash [Shell]
php artisan user:app-magic-link --username=name
```

## Minimum age

People confirm that they are at least :env[PF_MIN_REGISTRATION_AGE] years old when they sign up. The default is 16. Set it to what the law requires where you are.

## Reserved usernames

Nobody can register the names in :env[BANNED_USERNAMES], a comma separated list. Names like admin and support are already reserved.

## Sign in with another account

People can also join with [a Mastodon account or your own login system](/configure/sign-in).
