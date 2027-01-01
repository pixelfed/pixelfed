---
title: Push notifications
description: Send notifications to the official Pixelfed apps.
---

The official iOS and Android apps get push notifications through a gateway the Pixelfed team runs at `push.pixelfed.net`. It passes them on to Apple and Google. Your server needs a key to use it.

## Get a key

Email `hello@pixelfed.org` with the subject **Push Notification Gateway Request**. Include:

- your server's domain
- an admin we can contact
- a sentence or two about your community
- that you follow the [Code of Conduct](/project/code-of-conduct)

## Set it up

Add the key to `.env`:

```ini [.env]
PIXELFED_PUSHGATEWAY_KEY=your-key
```

Then run:

```bash [Shell]
php artisan config:cache
php artisan app:push-gateway-refresh
php artisan horizon:terminate
```

Notifications are sent from the `pushnotify` queue. To stop sending them without removing the key, set :env[INSTANCE_NOTIFY_APP_GATEWAY] to `false`.

## Browser notifications

Pixelfed can't send notifications to browsers yet. The `VAPID_*` settings are there for when it can, and setting them now does nothing for visitors.

## Old notifications

The scheduler deletes notifications older than 18 months. To free up space sooner, choose a shorter time:

```bash [Shell]
php artisan notifications:prune-old --months=6
```

This command works with MySQL and MariaDB, but not PostgreSQL.
