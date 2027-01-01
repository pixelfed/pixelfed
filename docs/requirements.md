---
title: Requirements
description: PHP 8.5, MySQL or MariaDB, Redis, libvips, FFmpeg 9 and Node.js 24.
---

[Docker Compose](/install/docker) comes with everything on this page. Read on if you are installing by hand.

## Server

- A Linux server with at least 2 GB of RAM. More CPU cores help when a lot of people upload photos and videos.
- A domain name that points to it. The domain is part of every account's address, so pick one you plan to keep.
- HTTPS. Other servers won't talk to yours without it.
- Shell access. Shared hosting where you can only upload files won't work.

## Software

| Software | Version | Used for |
| --- | --- | --- |
| PHP | 8.5. PHP 8.4 also works, but Pixelfed only supports it until December 31, 2026. | Running Pixelfed |
| MySQL or MariaDB | MySQL 8 or MariaDB 11, or newer | The database |
| Redis | 6 or newer | Cache, sessions, queues and timelines |
| libvips | A current 8.x release | Resizing photos |
| FFmpeg | 9.0 or newer | Videos and animated GIFs |
| Node.js | 24 or newer | Building the web interface |
| Composer | 2 | Installing PHP packages |
| Git | Any | Getting the code |
| nginx or Apache | Any current release | Serving the site. Caddy and FrankenPHP work too. |

PostgreSQL 14 and newer works, but it gets less testing than MySQL and MariaDB. Please report anything that breaks.

`jpegoptim`, `optipng`, `pngquant` and `gifsicle` are optional and make stored images smaller. [Content Credentials](/configure/content-credentials) needs `c2patool` or the `c2pa` PHP extension.

### FFmpeg 9

Pixelfed checks the version and refuses anything older than 9.0. Debian 13 and Ubuntu 24.04 both package older releases, so get a static build from the [FFmpeg download page](https://ffmpeg.org/download.html) and put `ffmpeg` and `ffprobe` in `/usr/local/bin`. Both have to be the same version.

```bash [Shell]
ffmpeg -version | head -1
ffprobe -version | head -1
```

If they live somewhere else, set :env[FFMPEG_BINARIES] and :env[FFPROBE_BINARIES] to their full paths. Setting :env[FFMPEG_VERIFY_VERSION] to `false` turns the check off, but older versions are not tested.

### Node.js 24

Node.js is only used to build the web interface when you install or update. Nothing runs on Node.js after that. [NodeSource](https://github.com/nodesource/distributions) has packages for Debian and Ubuntu.

## PHP extensions

You need `bcmath`, `ctype`, `curl`, `exif`, `ffi`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `redis`, `tokenizer`, `xml` and `zip`, plus one for your database:

- `pdo_mysql` for MySQL and MariaDB
- `pdo_pgsql` for PostgreSQL

Install `imagick` only if you set :env[IMAGE_DRIVER] to `imagick`.

Pixelfed talks to libvips through FFI, so set `ffi.enable=true` in php.ini. Check it with:

```bash [Shell]
php -m
php -i | grep ffi.enable
```

::callout{type="warning" title="PHP-FPM has its own php.ini"}
Turn on `ffi.enable` for PHP-FPM as well as the command line. If it is only on for the command line, background jobs work but photos processed during a web request fail.
::

## PHP limits

Set these in the php.ini that PHP-FPM uses:

| Setting | Value |
| --- | --- |
| `upload_max_filesize` | A bit more than :env[MAX_PHOTO_SIZE], which is 15 MB by default |
| `post_max_size` | More than `upload_max_filesize` times :env[MAX_ALBUM_LENGTH] |
| `max_file_uploads` | At least :env[MAX_ALBUM_LENGTH] |
| `max_execution_time` | 600 |
| `memory_limit` | 256M. Photo jobs use :env[MEMORY_LIMIT] instead. |

**Admin › Diagnostics** warns you when the upload limits are smaller than your photo limit.

## Database setup

Create a database and a user. For MySQL or MariaDB:

```sql [SQL]
CREATE DATABASE pixelfed CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'pixelfed'@'localhost' IDENTIFIED BY 'a-long-random-password';
GRANT ALL PRIVILEGES ON pixelfed.* TO 'pixelfed'@'localhost';
FLUSH PRIVILEGES;
```

For PostgreSQL:

```sql [SQL]
CREATE USER pixelfed WITH PASSWORD 'a-long-random-password';
CREATE DATABASE pixelfed OWNER pixelfed;
```

::callout{type="warning" title="MariaDB on Debian"}
Debian sets MariaDB to the `uca1400_ai_ci` collation, which breaks Pixelfed's migrations. Create the database with `utf8mb4_unicode_ci` as shown above. If yours already exists, see [Troubleshooting](/troubleshooting#migrations-fail-on-mariadb-with-an-unknown-collation).
::
