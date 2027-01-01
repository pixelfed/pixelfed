---
title: Troubleshooting
description: Find out what is wrong and fix the most common problems.
---

Start with **Admin › Diagnostics**. If you can't sign in, look at the log:

```bash [Shell]
tail -n 100 storage/logs/laravel-$(date +%F).log
```

With Docker, use `docker compose logs --tail=100 pixelfed` and `docker compose logs --tail=100 horizon`.

## The site says "Back soon"

The web interface hasn't been built. Run this in the Pixelfed folder:

```bash [Shell]
npm ci
npm run build
```

If the build stops without a clear error, the server probably ran out of memory. See the tip for small servers in [Manual install](/install/manual#build-the-web-interface).

## Something went wrong, with a code

The code contains the real error. Paste it under **Read an error code** in **Admin › Diagnostics**.

## Check federation with app:federation

Run this when posts don't reach other servers, follows are never accepted, or nothing comes in from elsewhere:

```bash [Shell]
php artisan app:federation
```

It marks each check as ok, a warning or a failure, and ends with a list of what to fix.

### What it checks

| Group | Checks |
| --- | --- |
| `config` | Federation settings, your domain, the config cache and migrations |
| `actor` | Your server's own actor and its key |
| `endpoints` | Whether other servers can reach WebFinger, NodeInfo, your actor and the inbox |
| `signing` | Whether your server can sign a request and check it again, in both signature formats |
| `queues` | Whether Horizon runs and every federation queue has a worker |
| `delivery` | Servers that aren't answering |
| `env` | PHP extensions, DNS and the clock |
| `remote` | One server or account you name with `--remote` |

### Options

```bash [Shell]
# test a remote account or server
php artisan app:federation --remote=@someone@mastodon.social
php artisan app:federation --remote=mastodon.social

# run only some checks
php artisan app:federation --only=queues,delivery

# use a specific account here
php artisan app:federation --user=alice

# skip everything that needs the network
php artisan app:federation --skip-http

# output for monitoring tools
php artisan app:federation --json
```

It exits with an error code when something fails, so you can run it from a monitoring tool.

### What usually goes wrong

**APP_ENV isn't production**\
Pixelfed only sends to other servers when `APP_ENV=production`.

**A queue has no worker**\
Horizon isn't running, or your `queue:work` command is missing a queue. See [Background jobs](/install/background-jobs).

**Other servers can't reach yours**\
A firewall, CDN rule or proxy blocks `/.well-known/webfinger`, `/.well-known/nodeinfo` or the inbox, or sends back a web page.

**The clock is wrong**\
Other servers refuse requests with the wrong time. Run `timedatectl set-ntp true`.

**There is no instance actor**\
Run `php artisan instance:actor`.

**Many servers are marked failed**\
If your server was offline for a while, run `php artisan app:delivery-hosts reset-failed`.

## Videos fail

Pixelfed needs FFmpeg 9. An error like "FFmpeg 9.0 or later is required" means yours is older, or that `ffmpeg` and `ffprobe` are different versions. See [FFmpeg 9](/requirements#ffmpeg-9).

After you fix it, run `php artisan video:thumbnail` for videos without a thumbnail.

## Photo uploads fail or never finish

- **They fail right away.** The file is bigger than one of your limits. Compare :env[MAX_PHOTO_SIZE], `upload_max_filesize` and `post_max_size` in PHP, and your web server's limit.
- **They never finish.** Check that Horizon is running and look for errors in the log.
- **The log mentions FFI or vips.** Turn on `ffi.enable` [for PHP-FPM too](/requirements#php-extensions).
- **They finish but don't reach your bucket.** Check that the `media-store` queue has a worker.

## 419 Page Expired

Your browser isn't keeping the session cookie. Check that:

- `APP_URL` starts with https and matches the address in your browser
- `SESSION_DOMAIN` is null, or matches `APP_URL`
- `TRUST_PROXIES` is set, if you use a proxy
- you ran `php artisan config:cache` after changing any of these

## Horizon doesn't process jobs

- `php artisan horizon:status` should say it is running. If not, check `systemctl status pixelfed-horizon` or Supervisor.
- After an update, run `php artisan horizon:terminate` so the workers restart.
- If the dashboard says inactive while workers are running, run `composer install`, `php artisan horizon:install` and `php artisan route:cache`, then restart Horizon.

## Someone can't sign in

```bash [Shell]
php artisan status:user username --logs
php artisan user:checkpassword
```

The first one shows whether the account is suspended, the email is verified and two-factor is on, plus recent attempts to sign in.

If several people have the same problem, check your [signup rules](/operate/signup-protection#stop-sign-ins-too). Rules can stop sign ins from a network too.

## Apps can't sign in

The keys for apps are missing, or apps are turned off under **Admin › Settings › Advanced**. If `storage/oauth-private.key` doesn't exist, create the keys:

```bash [Shell]
php artisan passport:keys
php artisan passport:client --personal
php artisan config:cache
```

If only one app has trouble, look under **Admin › Apps**. It may be revoked or waiting for review.

## New members can't message anyone or post links

That is on purpose for their first 7 days. See [What members can do](/operate/admin-dashboard#what-members-can-do).

## Emails don't arrive

See [Email](/configure/email#testing).

## A change in .env does nothing

- Run `php artisan config:cache` and restart Horizon.
- Check the dashboard. [It wins over `.env`](/configure#when-env-and-the-dashboard-disagree).
- Look the variable up in the [environment reference](/configure/environment). Some no longer do anything, and are marked.

## Counts look wrong

`php artisan admin:recount-posts` fixes post counts for everyone. For followers and likes, use `php artisan admin:fixProfileCounts {username}` and `php artisan admin:fixPostCounts {id}`.

## Migrations fail on MariaDB with an unknown collation

MariaDB on Debian uses the `uca1400_ai_ci` collation, and Pixelfed needs `utf8mb4_unicode_ci`. Edit `/etc/mysql/mariadb.conf.d/50-server.cnf`:

```ini [50-server.cnf]
character-set-collations = utf8mb4=utf8mb4_unicode_ci
```

Restart MariaDB and change your database:

```sql [SQL]
ALTER DATABASE pixelfed CHARACTER SET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
```

## Still stuck?

Ask in the [community chat](/project/community) or on [GitHub Discussions](https://github.com/pixelfed/pixelfed/discussions). Press **Copy report** in **Admin › Diagnostics** and include that. For federation problems, add what `php artisan app:federation` says.
