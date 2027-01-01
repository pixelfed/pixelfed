---
title: How settings work
description: The admin dashboard, .env, and which one wins.
---

Pixelfed looks for each setting in three places, in this order:

1. **The admin dashboard.** Most everyday settings are under **Admin › Settings**. Some features have their settings on their own page, like **Admin › Groups**.
2. **The `.env` file** in the root of your install. Passwords, domains, the database and less common settings go here.
3. **The defaults** in `config/*.php`.

The [environment reference](/configure/environment) lists every variable. The ones tagged **Dashboard** can be changed in the dashboard as well.

## After changing .env

Rebuild the config cache and restart the workers:

```bash [Shell]
php artisan config:cache
php artisan horizon:terminate
```

With Docker, run `docker compose up -d --force-recreate` instead.

::callout{type="warning" title="Did nothing change?"}
Laravel ignores `.env` once the config is cached. If a change has no effect, run `config:cache` again and make sure Horizon restarted.
::

Changes in the dashboard apply right away.

## When .env and the dashboard disagree

The dashboard wins. If `.env` says `OPEN_REGISTRATION=false` but someone turned signups on in the dashboard, signups are on. Change it in the dashboard to change it back.

If you would rather keep everything in `.env`, set :env[ENABLE_CONFIG_CACHE] to `false`. Dashboard settings are then ignored.

## Writing values

- Use `true` or `false` for switches.
- Put quotes around values with spaces or a `#`, like `APP_NAME="My Photo Server"`.
- Leave a value empty, or set it to `null`, to use the default.
- Sizes like :env[MAX_PHOTO_SIZE] are in KB unless the reference says something else.

## Check the current values

**Admin › Diagnostics** lists the main settings as Pixelfed sees them, without passwords or keys. For any other setting, look up its config key in the environment reference and run:

```bash [Shell]
php artisan tinker --execute="echo config('pixelfed.max_photo_size');"
```

This prints the value from `.env`, before any dashboard change. Use `config_cache()` instead of `config()` to include those.
