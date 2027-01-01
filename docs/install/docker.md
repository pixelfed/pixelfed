---
title: Docker Compose
description: Pixelfed in containers, behind your own reverse proxy.
steps: true
---

This sets up Pixelfed on port 8080 with MySQL, Redis, Horizon and the scheduler.

::callout{type="tip" title="What you need"}
Docker with the Compose plugin, a domain that points to this server, a reverse proxy for HTTPS (Caddy, nginx, Nginx Proxy Manager and Cloudflare Tunnel all work), and an email provider.
::

## Get the code

```bash [Shell]
git clone https://github.com/pixelfed/pixelfed.git
cd pixelfed
sudo chown -R www-data:www-data storage/ bootstrap/cache/
```

This gives you the `dev` branch. To use a stable release, check out its tag, as explained in [Which version to run](/operate/updating#which-version-to-run).

## Create your .env

```bash [Shell]
cp .env.docker.example .env
```

Open it and set these. Everything else can wait.

| Variable | Set it to |
| --- | --- |
| :env[APP_URL] | Your full address, starting with https:// |
| :env[APP_DOMAIN] | The domain on its own, like pixelfed.example. Set `ADMIN_DOMAIN` to the same value and leave `SESSION_DOMAIN` as null. |
| :env[APP_KEY] | Leave it empty for now. You create it in step 4. |
| :env[DB_PASSWORD] | A long random password. Use a different one for `DB_ROOT_PASSWORD`. |
| :env[MAIL_MAILER] | Your mail service, plus its settings. See [Email](/configure/email). |
| :env[OPEN_REGISTRATION] | `false` until you are ready for people to join |

## Build and start

The first build compiles FFmpeg and libvips, so it takes a while. Start the database and Redis first and give them time to set up.

```bash [Shell]
docker compose build
docker compose up -d db redis
# wait about 30 seconds
docker compose up -d
```

The app container runs migrations and caches the config each time it starts.

::callout{type="warning" title="Permission denied during the build"}
If the build stops with `permission denied` somewhere in `storage/`, reset the permissions and build again:

```bash [Shell]
sudo find storage/ -type d -exec chmod 755 {} \;
sudo find storage/ -type f -exec chmod 644 {} \;
```
::

## Create the keys

```bash [Shell]
docker compose exec pixelfed php artisan key:generate --show
```

Paste the result into `APP_KEY` in `.env` and restart:

```bash [Shell]
docker compose up -d
```

Then run these once:

```bash [Shell]
docker compose exec pixelfed php artisan instance:actor
docker compose exec pixelfed php artisan passport:keys
docker compose exec pixelfed php artisan passport:client --personal
docker compose exec pixelfed php artisan import:cities
```

They create the key your server signs federation requests with, the keys apps need to sign in, and the list of places people can tag.

::callout{type="danger" title="Back up APP_KEY"}
Pixelfed encrypts sessions and two-factor secrets with APP_KEY. If you lose it or change it, everyone is signed out and that data can't be read again. Never use a key from a website that generates them.
::

## Create the admin account

```bash [Shell]
docker compose exec pixelfed php artisan user:create
```

Answer yes to **Make this user an admin?** and **Manually verify email address?** so you can sign in before email works.

## Set up your reverse proxy

Send your domain to `http://127.0.0.1:8080` and pass on the host and scheme. With nginx:

```nginx [/etc/nginx/sites-available/pixelfed.conf]
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name pixelfed.example;

    ssl_certificate     /etc/letsencrypt/live/pixelfed.example/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/pixelfed.example/privkey.pem;

    client_max_body_size 500M;

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_read_timeout 300s;
    }
}
```

In Nginx Proxy Manager, add a proxy host with scheme `http`, forward host `pixelfed-app` (or the Docker host's IP) and port `8080`. Request a Let's Encrypt certificate, and add `client_max_body_size 500M;` under Advanced.

Set :env[TRUST_PROXIES] to `*` so Pixelfed sees each visitor's real IP address.

## Check that it works

Open your domain, sign in, then run:

```bash [Shell]
docker compose exec pixelfed php artisan app:federation
```

Next, go through [After installing](/install/after-installing).

## Update later

```bash [Shell]
cd pixelfed
git pull
docker compose build
docker compose up -d
```

Read the [changelog](/changelog) first. Migrations run when the new container starts.

## Useful commands

```bash [Shell]
docker compose logs -f pixelfed          # app log
docker compose logs -f horizon           # background jobs
docker compose exec pixelfed php artisan # list artisan commands
docker compose exec pixelfed bash        # open a shell
docker compose restart                   # restart everything
```

::callout{type="danger" title="Where your data is"}
The database is in `./mysql-9-data`, Redis in `./redis-data` and uploads in `./storage`, all inside the repository folder. Back them up, and don't delete them when you clean up containers.
::
