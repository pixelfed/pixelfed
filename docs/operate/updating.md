---
title: Updating Pixelfed
description: Get the new version, build it, migrate and restart.
---

Read the [changelog](/changelog) first. It tells you what each version needs from you. Then make a [backup](/operate/backups), so you can go back if something goes wrong.

::callout{type="warning" title="Coming from 0.15 or older?"}
0.16 needs Node.js 24 and FFmpeg 9, and you have to build the web interface yourself unless you use Docker. Go through [Upgrading to 0.16](#upgrading-to-016) before you pull.
::

## Which version to run

| Branch or tag | What you get |
| --- | --- |
| `dev` | The newest code. Right now this is the 0.16 beta. |
| A tag like `v0.15.2` | A stable release |

Releases are listed on [GitHub](https://github.com/pixelfed/pixelfed/releases). To use one, run `git fetch --tags` and `git checkout v0.15.2` in place of `git pull`.

You can't go back to an older version after its migrations have run, except by restoring your backup.

## Docker

```bash [Shell]
cd pixelfed
git pull
docker compose build
docker compose up -d
```

Migrations run when the container starts. Follow along with `docker compose logs -f pixelfed`.

## Manual installs

Run these as the user that owns the files:

```bash [Shell]
cd /var/www/pixelfed
php artisan down
git pull origin dev
composer install --no-dev --no-interaction --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan horizon:terminate
php artisan up
```

`horizon:terminate` lets running jobs finish, then systemd or Supervisor starts Horizon with the new code.

If OPcache doesn't check files for changes on your server, reload PHP-FPM too: `sudo systemctl reload php8.5-fpm`.

`php artisan update` is a shortcut for caching the config and routes, migrating and restarting Horizon. It hides the output of the migrations, so run them yourself if you want to see errors.

## Laravel Forge

```bash [Deploy script]
cd /home/forge/pixelfed.example
git pull origin $FORGE_SITE_BRANCH
$FORGE_COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm ci
npm run build
$FORGE_PHP artisan migrate --force
$FORGE_PHP artisan config:cache
$FORGE_PHP artisan route:cache
$FORGE_PHP artisan view:cache
$FORGE_PHP artisan horizon:terminate
( flock -w 10 9 || exit 1
    echo 'Restarting FPM...'; sudo -S service $FORGE_PHP_FPM reload ) 9>/tmp/fpmlock
```

Horizon has to be set up as a daemon. Check `node --version` as well, because Forge servers can have an older Node.js.

## Check that it worked

Open **Admin › Diagnostics** and press **Run checks**. It warns you if the web interface is older than the code. Then run `php artisan app:federation`.

## Upgrading to 0.16

This version replaces the whole web interface and admin dashboard, and has about 80 database migrations. On a big database some of them take a while, so plan for downtime.

### Before you update

1. Install [Node.js 24](/requirements#nodejs-24) and [FFmpeg 9](/requirements#ffmpeg-9). The Docker image has both.
2. If you run your own queue workers instead of Horizon, add the `media-store` and `recount` [queues](/install/background-jobs#without-horizon).
3. If you set `MEDIA_EXIF_DATABASE`, replace it with :env[MEDIA_CAMERA_DETAILS]. Camera details now show on posts by default, so set it to `optin` or `off` if you don't want that.
4. If you use `APP_LOCALE` with `no-NO`, `eo-UY`, `sr-CS`, `sr-SP`, `me-ME`, `la-LA` or `bo-BT`, change it to `nb-NO`, `eo`, `sr-Cyrl`, `sr-Latn`, `cnr`, `la` or `bo`.

### After you update

Run these once:

```bash [Shell]
php artisan import:cities
php artisan announcements:sync
php artisan dm:backfill-link-previews
```

These are optional. Try them with `--dry-run` first, because they work through all your old files and accounts:

```bash [Shell]
php artisan media:gifs
php artisan media:remote-posters
php artisan groups:photos-webp
php artisan admin:recount-posts
```

Then look at these:

- **New member limits.** People can't post links or send messages in their first week. Change this under **Admin › Roles**.
- **Signed requests.** :env[AUTHORIZED_FETCH] wasn't enforced before, and now it is. If you have it on, a few older servers may stop loading your posts.
- **Member invites** are gone. Use [invite links](/configure/registration#invites).
- **Custom CSS** no longer changes the web app, only the sign in and signup pages.
