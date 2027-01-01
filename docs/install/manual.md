---
title: Manual install
description: Debian and Ubuntu, step by step.
steps: true
---

This installs Pixelfed on Debian 13 or Ubuntu 24.04 with PHP-FPM, MariaDB or MySQL, Redis and nginx. Other distributions work too, with different package names. Check the [requirements](/requirements) first.

::callout{type="tip" title="Using Laravel Forge?"}
Create a PHP 8.5 site for the repository, set the web directory to `/public` and paste your `.env` into the environment editor. Add `php artisan horizon` as a daemon, turn on the scheduler, and use the [Forge deploy script](/operate/updating#laravel-forge).
::

## Install packages

Add a PHP repository so you can get PHP 8.5. Use the `ondrej/php` PPA on Ubuntu, or packages.sury.org on Debian. Then:

```bash [Shell]
sudo apt update
sudo apt install -y nginx mariadb-server redis-server git unzip curl libvips42 \
  jpegoptim optipng pngquant gifsicle \
  php8.5-fpm php8.5-cli php8.5-bcmath php8.5-curl php8.5-intl php8.5-mbstring \
  php8.5-mysql php8.5-redis php8.5-xml php8.5-zip php8.5-gd
```

On Ubuntu 24.04, install `mysql-server` instead of `mariadb-server`, because its MariaDB is older than version 11.

Install Node.js 24 from NodeSource:

```bash [Shell]
curl -fsSL https://deb.nodesource.com/setup_24.x | sudo -E bash -
sudo apt install -y nodejs
```

Then install [Composer 2](https://getcomposer.org/download/) and [FFmpeg 9](/requirements#ffmpeg-9).

Turn on FFI for PHP-FPM and the command line:

```ini [/etc/php/8.5/fpm/conf.d/99-pixelfed.ini and /etc/php/8.5/cli/conf.d/99-pixelfed.ini]
ffi.enable=true
upload_max_filesize=20M
post_max_size=90M
max_file_uploads=20
```

```bash [Shell]
sudo systemctl restart php8.5-fpm
```

## Create the database

Follow [Database setup](/requirements#database-setup) and keep the password for the next steps.

## Get the code

```bash [Shell]
cd /var/www
sudo git clone https://github.com/pixelfed/pixelfed.git pixelfed
sudo chown -R www-data:www-data pixelfed
cd pixelfed
```

This gives you the `dev` branch. To use a stable release, check out its tag, as explained in [Which version to run](/operate/updating#which-version-to-run).

Run the rest of the commands as the user that owns the files, so nothing ends up owned by root.

```bash [Shell]
sudo -u www-data composer install --no-dev --no-interaction --optimize-autoloader
```

## Build the web interface

```bash [Shell]
sudo -u www-data npm ci --cache /tmp/pixelfed-npm
sudo -u www-data npm run build
```

The result goes in `public/build`. Until it is there, visitors see a "Back soon" page.

::callout{type="tip" title="Small servers"}
`npm run build` checks types first and uses about 2 GB of memory. `sudo -u www-data npx vite build` skips that check and uses about half as much. You can also build on another machine and copy `public/build` over.
::

## Set up .env

The installer can do this for you. It asks for your domain, database and Redis details, writes `.env`, runs the migrations and creates the keys and your admin account:

```bash [Shell]
sudo -u www-data php artisan install
```

It also looks for a PHP extension called `vips`. Pixelfed uses FFI instead, so if that is the only one missing you can carry on.

To do it by hand, copy the example:

```bash [Shell]
sudo -u www-data cp .env.example .env
sudo -u www-data php artisan key:generate
```

Then set at least these:

```ini [.env]
APP_NAME="Pixelfed"
APP_URL="https://pixelfed.example"
APP_DOMAIN="pixelfed.example"
ADMIN_DOMAIN="pixelfed.example"
SESSION_DOMAIN=null

DB_CONNECTION="mysql"
DB_DATABASE="pixelfed"
DB_USERNAME="pixelfed"
DB_PASSWORD="a-long-random-password"

REDIS_CLIENT="phpredis"
CACHE_STORE="redis"
QUEUE_CONNECTION="redis"

ACTIVITY_PUB="true"
AP_REMOTE_FOLLOW="true"
AP_INBOX="true"
AP_OUTBOX="true"
AP_SHAREDINBOX="true"

MAIL_MAILER="smtp"
MAIL_HOST="smtp.example.com"
MAIL_PORT=587
MAIL_USERNAME="you@example.com"
MAIL_PASSWORD="secret"
MAIL_FROM_ADDRESS="pixelfed@pixelfed.example"
```

::callout{type="warning" title="Federation is off in the example file"}
`.env.example` sets `ACTIVITY_PUB`, `AP_INBOX`, `AP_OUTBOX`, `AP_SHAREDINBOX` and `AP_REMOTE_FOLLOW` to false. Your server won't federate until all five are true.
::

## Run the setup commands

If you used the installer, you only need `passport:client` from this list.

```bash [Shell]
sudo -u www-data php artisan storage:link
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan import:cities
sudo -u www-data php artisan instance:actor
sudo -u www-data php artisan passport:keys
sudo -u www-data php artisan passport:client --personal
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan route:cache
sudo -u www-data php artisan view:cache
```

| Command | What it is for |
| --- | --- |
| `import:cities` | The list of places people can tag |
| `instance:actor` | The key your server signs federation requests with |
| `passport:keys` | The keys apps need to sign in |
| `passport:client --personal` | Signing up in the mobile apps, and personal access tokens |

## Finish the setup

You still need three things:

1. A [web server with HTTPS](/install/web-server)
2. [Background jobs](/install/background-jobs), which handle federation, photos and notifications
3. The [scheduler](/install/scheduler), which cleans up and keeps stats current

Then go through [After installing](/install/after-installing).
