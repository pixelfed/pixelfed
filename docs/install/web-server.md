---
title: Web server and HTTPS
description: nginx, Apache and certificates.
---

The document root is the `public` folder inside the repository. Any request that isn't for a file in there goes to `public/index.php`.

::callout{type="danger" title="Only serve the public folder"}
If you point the web server at `/var/www/pixelfed` instead of `/var/www/pixelfed/public`, anyone can download your `.env` file with APP_KEY and your passwords in it.
::

## nginx

```nginx [/etc/nginx/sites-available/pixelfed.conf]
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name pixelfed.example;
    root /var/www/pixelfed/public;

    ssl_certificate     /etc/letsencrypt/live/pixelfed.example/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/pixelfed.example/privkey.pem;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    index index.php;
    charset utf-8;
    client_max_body_size 100M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }
    location = /sw.js       { add_header Cache-Control "no-cache"; }

    error_page 404 /index.php;

    location ~ \.php$ {
        fastcgi_split_path_info ^(.+\.php)(/.+)$;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}

server {
    listen 80;
    listen [::]:80;
    server_name pixelfed.example;
    return 301 https://$host$request_uri;
}
```

Enable it and reload:

```bash [Shell]
sudo ln -s /etc/nginx/sites-available/pixelfed.conf /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

::callout{type="warning" title="Upload limits"}
Set `client_max_body_size` higher than PHP's `post_max_size`, and `post_max_size` higher than :env[MAX_PHOTO_SIZE] times :env[MAX_ALBUM_LENGTH]. If one of them is too low, uploads fail, sometimes with a 413 error.
::

Run `ls /run/php/` if you aren't sure what the PHP socket is called.

The `/sw.js` line stops browsers and CDNs from holding on to an old copy of the web app after you update.

## Apache

Turn on `mod_rewrite` and `proxy_fcgi`, point `DocumentRoot` at `public`, and allow overrides so Apache reads `public/.htaccess`:

```apache [/etc/apache2/sites-available/pixelfed.conf]
<VirtualHost *:443>
    ServerName pixelfed.example
    DocumentRoot /var/www/pixelfed/public

    <Directory /var/www/pixelfed/public>
        AllowOverride All
        Require all granted
    </Directory>

    <FilesMatch \.php$>
        SetHandler "proxy:unix:/run/php/php8.5-fpm.sock|fcgi://localhost"
    </FilesMatch>

    LimitRequestBody 104857600

    SSLEngine on
    SSLCertificateFile    /etc/letsencrypt/live/pixelfed.example/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/pixelfed.example/privkey.pem
</VirtualHost>
```

If the `.htaccess` that comes with Pixelfed doesn't work for you, try this one:

```apache [public/.htaccess]
Options +FollowSymLinks -Indexes
RewriteEngine On

RewriteCond %{HTTP:Authorization} .
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

RewriteCond %{REQUEST_FILENAME} !-d
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^ index.php [L]
```

## HTTPS certificates

Get a free certificate from Let's Encrypt with [Certbot](https://certbot.eff.org/):

```bash [Shell]
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d pixelfed.example
```

Certbot renews it for you. A self-signed certificate is fine for a private test server, but other servers won't federate with it.

## Behind a proxy or CDN

If you use Cloudflare, a load balancer or another proxy, set :env[TRUST_PROXIES] to `*` or to the proxy's IP addresses. Pixelfed then sees each visitor's real IP address, which signup rules, rate limits and logs depend on. Keep :env[FORCE_HTTPS_URLS] on.
