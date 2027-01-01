---
title: Content Credentials
description: Read where a photo came from, spot AI images, and sign your server's copies.
---

[Content Credentials](https://contentcredentials.org), also called C2PA, are signed information inside an image file. They can say which camera or app made it, how it was edited and whether AI was used. Pixelfed can read them, pass the result to apps and other servers, and sign its own copies.

They are off by default, because they need an extra program.

## How it works

When someone uploads a photo, Pixelfed reads the credentials in it and saves:

- whether the signature is Trusted, Valid or Invalid
- who signed it, and which app made it
- whether it was made or changed with AI

This is sent to other servers with the photo ([FEP-5837](/federation/feps#content-credentials-fep-5837)), and Pixelfed saves what other servers send.

Resizing a photo removes the credentials inside the file. If you want them to stay, Pixelfed can [sign its own copies](#sign-your-own-copies).

Apps get the result, including an AI label, in the `content_credentials` field on each photo. `features.content_credentials` in `/api/v2.1/config` tells them whether it is on. The web app doesn't show credentials yet.

## Install c2patool

Download the latest [c2patool](https://github.com/contentauth/c2pa-rs/releases?q=c2patool) for Linux. The file is called something like `c2patool-vX.Y.Z-x86_64-unknown-linux-gnu.tar.gz`. Unpack and install it:

```bash [Shell]
mkdir -p /tmp/c2patool && tar xzf c2patool-v*-x86_64-unknown-linux-gnu.tar.gz -C /tmp/c2patool
sudo install -m 755 "$(find /tmp/c2patool -type f -name c2patool | head -1)" /usr/local/bin/c2patool
```

Check that the user running Pixelfed can use it:

```bash [Shell]
sudo -u www-data c2patool --version
```

If you put it somewhere else, set :env[PF_C2PA_CLI_PATH] to its full path.

## Turn it on

```ini [.env]
PF_C2PA_ENABLED=true
PF_C2PA_DRIVER=cli
```

```bash [Shell]
php artisan config:cache
php artisan horizon:terminate
```

Then check the setup:

```bash [Shell]
php artisan c2pa:status
```

This shows whether c2patool works, your settings, and how many uploads have credentials. If it reports an error, uploads still work but nothing is read from them.

To test it, upload a photo from a camera or app that adds Content Credentials, wait until it is processed and run the command again. The count should go up by one.

## Trust anchors

**Valid** means the signature is correct. **Trusted** means it also comes from a signer on your list. Without a list, nothing is ever Trusted.

Put the root certificates you trust in one PEM file, for example the trust list the C2PA publishes, and tell Pixelfed where it is:

```ini [.env]
PF_C2PA_TRUST_ANCHORS=/var/www/pixelfed/storage/app/c2pa/trust-anchors.pem
```

## Sign your own copies

Signing is off by default. When it is on, Pixelfed adds new credentials to the resized photo that point back to the original and list what was changed. It works for JPEG, PNG and WebP, and :env[PF_OPTIMIZE_IMAGES] has to be on.

Create a signing certificate for your server:

```bash [Shell]
php artisan c2pa:generate-signer
```

This puts four files in `storage/app/c2pa/`:

| File | What it is |
| --- | --- |
| `signer.pem` | The signing certificate |
| `signer.key` | The signing key |
| `ca.pem` | Your server's own certificate authority |
| `ca.key` | The key for that authority. Back it up, then remove it from the server. |

The certificate lasts five years. Change that with `--days`, or set your organization's name with `--org`. Then turn signing on:

```ini [.env]
PF_C2PA_SIGN=true
PF_C2PA_SIGN_MODE=credentialed
```

```bash [Shell]
php artisan config:cache
php artisan horizon:terminate
php artisan c2pa:status
```

:env[PF_C2PA_SIGN_MODE] decides what gets signed:

| Mode | Signs |
| --- | --- |
| `credentialed` | Only photos that already had valid credentials. This is the default. |
| `all` | Every JPEG, PNG and WebP photo |

::callout{type="tip" title="Other tools show your signer as unknown"}
You made the certificate yourself, so it is not on the C2PA trust list. To see your own signatures as Trusted on your server, add `ca.pem` to your trust anchors file.
::

If signatures should still check out after the certificate expires, set :env[PF_C2PA_TSA_URL] to an RFC 3161 timestamp server.

::callout{type="danger" title="Back up the signing files"}
Anyone with `signer.key` or `ca.key` can sign images as your server. Keep them private and in your backups. If one leaks, run `php artisan c2pa:generate-signer --force` to replace all four files.
::

## With Docker

The Docker image doesn't include c2patool. Install it on the host, then mount it into the app and Horizon containers:

```yaml [docker-compose.override.yml]
services:
  pixelfed:
    volumes:
      - /usr/local/bin/c2patool:/usr/local/bin/c2patool:ro
  horizon:
    volumes:
      - /usr/local/bin/c2patool:/usr/local/bin/c2patool:ro
```

```ini [.env]
PF_C2PA_ENABLED=true
PF_C2PA_CLI_PATH=/usr/local/bin/c2patool
```

Then run `docker compose up -d` and `docker compose exec pixelfed php artisan c2pa:status`. Signing files end up in `./storage`.

## With the PHP extension

You can use the [ext-c2pa](https://github.com/ericmann/ext-c2pa) PHP extension instead of c2patool. Install the release for your PHP version, add `extension=c2pa` for PHP-FPM and the command line, then set:

```ini [.env]
PF_C2PA_DRIVER=ext
```

The extension can't remove private details, such as location, from the original credentials. When a photo has them, Pixelfed doesn't sign it. Use `cli` if you want to sign.

## Privacy

- EXIF data, metadata and thumbnails are left out when Pixelfed signs a photo. :env[PF_C2PA_REDACT] is the list.
- Other servers get the result, the signer, the app and the AI information. They don't get the full credentials.
- Set :env[PF_C2PA_REMOTE] to `false` to ignore what other servers send.
- Set :env[PF_C2PA_AI_LABEL] to `false` to read credentials without giving apps AI labels.

## Troubleshooting

**`Driver available: no`**\
The user running PHP can't find c2patool. Run `sudo -u www-data c2patool --version`, and check :env[PF_C2PA_CLI_PATH].

**Nothing gets signed**\
Check that photo optimizing is on and that the photo is a JPEG, PNG or WebP. In `credentialed` mode it also needs valid credentials to begin with. Look for lines starting with `ContentCredentials:` in the log.

**"the signing certificate or key is missing"**\
Run `php artisan c2pa:generate-signer`, or check that :env[PF_C2PA_SIGN_CERT] and :env[PF_C2PA_SIGN_KEY] point to files Pixelfed can read.

**Photos are Valid but never Trusted**\
Add [trust anchors](#trust-anchors).

All settings are in the [environment reference](/configure/environment#c2pa).
