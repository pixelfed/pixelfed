---
title: Photos and videos
description: Upload limits, formats, camera details and video.
---

Photos are resized, compressed and cleaned of location data after they are uploaded. Videos get a thumbnail, and ones that some browsers can't play are converted. This happens in the background, so [Horizon](/install/background-jobs) has to be running.

Most of these settings are under **Admin › Settings › Posts and media**.

## Limits

| Setting | Default | |
| --- | --- | --- |
| :env[MAX_PHOTO_SIZE] | 15000 KB | Largest photo or video |
| :env[MAX_ALBUM_LENGTH] | 4 | Photos or videos per post |
| :env[MAX_AVATAR_SIZE] | 2000 KB | Largest avatar |
| :env[PF_MEDIA_MAX_ALTTEXT_LENGTH] | 1000 | Characters in a description |

PHP and your web server have their own limits, which need to be higher. See [PHP limits](/requirements#php-limits). The web app shrinks large photos in the browser before uploading them.

## Formats

JPEG, PNG and GIF are allowed by default. Pick more in the dashboard, or list them in :env[MEDIA_TYPES]:

```ini [.env]
MEDIA_TYPES="image/jpeg,image/png,image/gif,image/webp,image/avif,image/heic,video/mp4,video/quicktime"
```

Add `video/mp4` to allow videos.

## Location data

::callout{type="warning" title="Keep photo optimizing on"}
Location data is removed when Pixelfed resizes a photo. If you turn off **Optimize photos** (:env[PF_OPTIMIZE_IMAGES]), photos are kept exactly as uploaded, including any GPS location in them.
::

## Camera details

Posts can show the camera, lens and settings a photo was taken with. Location is never part of this. Choose one of these in the dashboard, or with :env[MEDIA_CAMERA_DETAILS]:

| Value | What happens |
| --- | --- |
| `shown` | Details show on everyone's posts unless they hide them. This is the default. |
| `optin` | Details stay hidden until someone turns them on for their posts. |
| `off` | Pixelfed doesn't read or show them. |

People can change it for their own posts, edit the details on a photo and leave out the date. The old `MEDIA_EXIF_DATABASE` setting is gone.

## Animated GIFs

Animated GIFs become short looping videos, which are much smaller. GIFs uploaded before 0.16 stay as they are until you convert them:

```bash [Shell]
php artisan media:gifs --dry-run
php artisan media:gifs
```

The original GIF is deleted afterwards. Add `--keep-originals` if other servers link to them.

## Video

Videos need [FFmpeg 9](/requirements#ffmpeg-9). With :env[PF_OPTIMIZE_VIDEOS] on, uploads that some browsers can't play, like HEVC videos from an iPhone, are converted to H.264.

[HLS](/configure/environment#MEDIA_HLS_ENABLED) can stream videos at a quality that fits the viewer's connection. It is off by default and makes each video take longer to process.

## Image driver

Pixelfed uses [libvips](https://www.libvips.org/), which is faster and uses less memory than GD or ImageMagick. If it causes trouble, set :env[IMAGE_DRIVER] to `gd` or `imagick` while you sort it out. The usual cause is [FFI being off](/requirements#php-extensions).

:env[IMAGE_QUALITY] sets how much photos are compressed. The default is 80 out of 100.

## Memory

Large photos take a lot of memory to process. :env[MEMORY_LIMIT] sets the limit for photo jobs and is 1024M by default. On a small server, lower :env[HORIZON_MEDIA_MAX_PROCESSES] so fewer photos are processed at once.

## Repairing media

| Command | What it does |
| --- | --- |
| `php artisan media:optimize` | Processes photos that were missed |
| `php artisan regenerate:thumbnails` | Makes every photo thumbnail again |
| `php artisan video:thumbnail` | Makes missing video thumbnails |
| `php artisan media:remote-posters` | Makes missing thumbnails for videos from other servers |
| `php artisan status:media <id>` | Shows one file's details, address and where it is stored |
