---
title: Background jobs
description: Keep Horizon running with systemd or Supervisor.
---

Pixelfed does most of its work in the background: sending posts to other servers, reading what they send back, processing photos and videos, filling home feeds and sending push notifications. If the workers stop, the site still loads but new uploads never finish and nothing federates.

[Laravel Horizon](https://laravel.com/docs/horizon) runs the workers. **Admin › Queues** shows how they are doing, and links to the full Horizon dashboard at `/admin/horizon`.

## With systemd

```ini [/etc/systemd/system/pixelfed-horizon.service]
[Unit]
Description=Pixelfed queue workers (Horizon)
After=network.target redis-server.service mariadb.service

[Service]
Type=simple
User=www-data
Group=www-data
WorkingDirectory=/var/www/pixelfed
ExecStart=/usr/bin/php artisan horizon
Restart=always
RestartSec=5
KillSignal=SIGTERM
TimeoutStopSec=3600

[Install]
WantedBy=multi-user.target
```

```bash [Shell]
sudo systemctl daemon-reload
sudo systemctl enable --now pixelfed-horizon
sudo systemctl status pixelfed-horizon
```

Use `mysql.service` or `postgresql.service` if that is your database. If you have several PHP versions, use the full name, like `/usr/bin/php8.5`.

## With Supervisor

```ini [/etc/supervisor/conf.d/pixelfed-horizon.conf]
[program:pixelfed-horizon]
process_name=%(program_name)s
command=/usr/bin/php /var/www/pixelfed/artisan horizon
user=www-data
autostart=true
autorestart=true
redirect_stderr=true
stdout_logfile=/var/www/pixelfed/storage/logs/horizon.log
stopwaitsecs=3600
```

```bash [Shell]
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start pixelfed-horizon
```

## Restart it after changes

Workers keep the old code and settings in memory. After you update Pixelfed or change `.env`, run:

```bash [Shell]
sudo -u www-data php artisan horizon:terminate
```

Horizon finishes the jobs it is working on and stops, then systemd or Supervisor starts it again.

## The queues

Horizon splits the queues between seven supervisors, each with its own workers. A flood of deliveries can't hold up photo processing, for example.

| Supervisor | Queues | What it does |
| --- | --- | --- |
| Priority | `high`, `inbox`, `pushnotify`, `follow`, `default`, `shared` | Activities from other servers, follows, push notifications |
| Fanout | `feed`, `story`, `groups` | Home feeds, stories and groups |
| Deliver | `deliver` | Sending activities to other servers |
| Media | `mmo` | Processing photos and videos |
| Media store | `media-store` | Copying finished files to object storage |
| Background | `low`, `delete`, `adelete`, `move`, `intbg` | Imports, deletions, account moves, server info |
| Maintenance | `recount` | Recounting posts with `admin:recount-posts` |

The number of workers for each is set with the `HORIZON_*` variables in the [environment reference](/configure/environment#jobs). [Scaling](/operate/scaling) explains when to change them.

## Without Horizon

You can use plain Laravel workers, but you have to name every queue. Jobs on a queue you leave out wait forever.

```bash [Shell]
php artisan queue:work --queue=high,inbox,pushnotify,follow,default,shared,deliver,feed,story,groups,mmo,media-store,low,delete,adelete,move,intbg,recount
```

If you changed :env[ACTIVITYPUB_DELIVERY_QUEUE], use that name instead of `deliver`.

::callout{type="warning" title="Two new queues in 0.16"}
`media-store` and `recount` are new. If you list queues yourself, add both, or media stops reaching your bucket.
::

`php artisan app:federation --only=queues` tells you if a federation queue has no worker.
