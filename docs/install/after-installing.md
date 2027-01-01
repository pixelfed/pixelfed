---
title: After installing
description: Create an admin account and check that everything works.
steps: true
---

Go through these before you invite anyone.

## Create the admin account

```bash [Shell]
php artisan user:create
```

Answer yes to **Make this user an admin?** and **Manually verify email address?**. To make someone an admin later, run `php artisan user:admin username`.

## Run the diagnostics

Sign in, open **Admin › Diagnostics** and press **Run checks**. It looks at PHP, the web interface build, the database, Redis, Horizon, the scheduler, email, storage and federation, and tells you how to fix what it finds.

## Check federation

```bash [Shell]
php artisan app:federation
```

Fix every failure it lists. [Troubleshooting](/troubleshooting#check-federation-with-appfederation) explains each part. Then try a real account:

```bash [Shell]
php artisan app:federation --remote=@pixelfed@pixelfed.social
```

Now search for `@pixelfed@pixelfed.social` on your server and follow it. If the follow is accepted within a few seconds, you are federating. Follow your own account from a Mastodon account too, so you know it works both ways.

## Send a test email

Go to **Admin › Settings › Email** and press **Send a test email**. If it doesn't arrive, see [Email](/configure/email#testing).

## Fill in your server's details

In **Admin › Settings**, set your server's name, description, contact email and rules. You can also choose a [landing page](/configure/landing-page) and a banner.

Your privacy policy and terms are under **Admin › Pages**. Pixelfed has default versions, so read them and change anything that doesn't fit your server.

## Choose how people join

Pick open signups, signups with approval, or invites only. See [Registration](/configure/registration). If signups are open, turn on captcha and autospam as well.

## Turn on features

Stories, Groups, custom emoji and GIFs are off until you turn them on. [Features](/features) lists everything.

## Set up backups

Do this before you have users. See [Backups](/operate/backups).

## If you want them

- [Object storage](/configure/storage) for photos and videos
- [Push notifications](/configure/push-notifications) in the official apps
- A listing in the Pixelfed server directory, under **Admin › Directory**
