---
title: Security and spam
description: Captcha, autospam, blocked networks and rate limits.
---

## Captcha

Pixelfed works with three captchas:

| Captcha | `CAPTCHA_DRIVER` | |
| --- | --- | --- |
| [hCaptcha](https://www.hcaptcha.com/) | `hcaptcha` | The default |
| [Cloudflare Turnstile](https://www.cloudflare.com/products/turnstile/) | `turnstile` | Most people never see a puzzle |
| [Cap](https://capjs.js.org/) | `cap` | You host it yourself |

Set it up under **Admin › Settings › Registration**, where you can also choose which pages ask for it. Or use `.env`:

```ini [.env]
CAPTCHA_ENABLED=true
CAPTCHA_DRIVER=turnstile
CAPTCHA_TURNSTILE_SITEKEY=0x4AAAAAAA...
CAPTCHA_TURNSTILE_SECRET=0x4AAAAAAA...
```

After you turn it on for signing in, try it in a private window before you sign out. If you do get locked out, run `php artisan app:captcha-toggle-command` to turn it off.

If the captcha service goes down, nobody can sign up or sign in on the pages that use it. The `*_FAIL_OPEN` settings let people through instead. That also lets bots through until it is back.

## Autospam

Autospam holds suspicious posts until someone on your staff looks at them. Turn it on whenever signups are open, under **Admin › Autospam** or with :env[PF_BOUNCER_ENABLED].

It has two parts:

- **Hold suspicious posts** catches public posts with links from new accounts.
- **Use the trained filter** also catches posts that look like spam you marked before. It needs some confirmed spam to learn from, so mark what you find and press **Train now**. You can add your own words too.

See [Moderation](/operate/moderation#autospam) for handling held posts.

### Spam from other servers

To drop incoming posts that contain certain phrases, list them in :env[PF_AUTOSPAM_LIVE_FILTERS_CSV] and turn on :env[PF_AUTOSPAM_LIVE_FILTERS_ENABLED]. This is handy during a spam wave. Take the phrases out afterwards, because every matching post is dropped.

## Signup protection

[Signup rules](/operate/signup-protection) stop accounts from being created from a network, country, IP address, email domain or username you choose.

These settings block known data centers, where a lot of spam comes from:

| Setting | Blocks |
| --- | --- |
| :env[PF_BOUNCER_BAN_CLOUD_SIGNUPS] | Signing up |
| :env[PF_BOUNCER_BAN_CLOUD_LOGINS] | Signing in and password resets |
| :env[PF_BOUNCER_BAN_CLOUD_API] | The API |

Many VPNs run in data centers, so these also block some real people. Blocking the API stops bots and apps that run on a server.

## Honeypot

Signup forms have a hidden field that only bots fill in. It is on by default, with :env[HONEYPOT_ENABLED].

## Rate limits

- The forgot email page has a limit for the whole server, set with `PF_AUTH_FORGOT_EMAIL_MAX_*`.
- Looking up usernames through the API is limited per account with `PF_API_RL_V1DOT1_ACCT_U2ID_*`.
- Signing up in the apps is limited with `PF_IAR_RL_*`, or in **Admin › Settings › Registration**.
- Embeds are limited per IP address with :env[INSTANCE_EMBEDS_PER_MINUTE].

These limits need each visitor's real IP address, so set :env[TRUST_PROXIES] if you are behind a proxy.

## Private networks

Pixelfed won't fetch addresses on private networks. Otherwise someone could use it to reach other machines on yours. If you federate with a test server on your own network, add its range to :env[AP_ALLOWED_PRIVATE_ADDRESSES].

## Apps on other websites

A web app on another domain can only use your API if its address is in :env[PF_CORS_ALLOWED_ORIGINS].

## Limits on filters and blocks

People can block accounts and servers and filter keywords for themselves. Set how many under **Admin › Settings › Moderation**, or with `PF_MAX_USER_BLOCKS`, `PF_MAX_USER_MUTES` and `PF_MAX_DOMAIN_BLOCKS`. The `PF_CF_*` settings limit keyword filters.
