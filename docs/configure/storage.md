---
title: Object storage
description: Keep photos and videos in S3-compatible storage.
---

Pixelfed saves uploads in `storage/app/public` on your server by default. You can keep them in a bucket on Amazon S3, Backblaze B2, Cloudflare R2, Wasabi, DigitalOcean Spaces, MinIO or anything else that works like S3. Your disk stops filling up, and you can put a CDN in front.

## Create a bucket

1. Create a bucket, and an access key that can read, write and delete in it.
2. Let everyone read the files, or put a CDN in front that can.
3. Note the endpoint, region and public address.

## Connect it

Go to **Admin › Settings › Storage**, fill in the details and choose **Cloud storage** for new uploads. Pixelfed uploads a test file before it saves them.

Or use `.env`:

```ini [.env]
PF_ENABLE_CLOUD=true
FILESYSTEM_CLOUD=s3

AWS_ACCESS_KEY_ID=your-key
AWS_SECRET_ACCESS_KEY=your-secret
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=pixelfed-media
AWS_URL=https://media.pixelfed.example
AWS_ENDPOINT=https://s3.us-east-1.amazonaws.com
AWS_USE_PATH_STYLE_ENDPOINT=false
```

- :env[AWS_URL] is the address people load media from. If you have a CDN, use its address.
- :env[AWS_ENDPOINT] is only needed if you don't use Amazon.
- MinIO and a few others need :env[AWS_USE_PATH_STYLE_ENDPOINT] set to `true`.
- If uploads fail with a checksum error, set :env[AWS_REQUEST_CHECKSUM_CALCULATION] and :env[AWS_RESPONSE_CHECKSUM_VALIDATION] to `WHEN_REQUIRED`.

Then run `php artisan config:cache` and restart Horizon.

Files are copied on the `media-store` queue after they are processed. If they stay on your server, check that the queue has a worker.

## Move files you already have

```bash [Shell]
php artisan admin:MediaMoveStorageLocalToCloud --dry-run
php artisan admin:MediaMoveStorageLocalToCloud --limit=500
```

Each file is uploaded and checked before the local copy is deleted. Use `--keep-local` to keep the local copy. The scheduler does this every hour too, so you can also just wait.

| To do this | Run |
| --- | --- |
| Move to a different bucket | `unstable:MediaMoveStorageCloudToCloud` |
| Move back to your server | `unstable:MediaMoveStorageCloudToLocal` |
| Update saved links after the public address changed | `admin:MigrateLocalS3MediaURL` |

Try the first two with `--dry-run` before you run them.

## Related settings

| Setting | What it does |
| --- | --- |
| :env[MEDIA_DELETE_LOCAL_AFTER_CLOUD] | Deletes the local copy after uploading. On by default. |
| :env[MEDIA_REMOTE_STORE_CLOUD] | Also keeps copies of media from other servers in your bucket. Off by default. |
| :env[PF_IMPORT_IG_CLOUD_STORAGE] | Puts Instagram imports in the bucket. Follows `PF_ENABLE_CLOUD` by default. |
| :env[PF_MEDIA_FAST_PROCESS] | Lets people post before the upload to the bucket is done. On by default. |

Custom emoji have [their own storage page](/features/emoji-and-gifs#where-files-are-kept).

## Backup buckets

You can add one or two extra buckets with the `ALT_PRI_*` and `ALT_SEC_*` settings. If an upload to your main bucket fails, Pixelfed tries one of these. See the [storage settings](/configure/environment#storage).

## DigitalOcean Spaces

Spaces works with the settings above. It also has its own:

```ini [.env]
FILESYSTEM_CLOUD=spaces
DO_SPACES_KEY=your-key
DO_SPACES_SECRET=your-secret
DO_SPACES_ENDPOINT=https://nyc3.digitaloceanspaces.com
DO_SPACES_REGION=nyc3
DO_SPACES_BUCKET=pixelfed-media
```

## Limits per account

Each account can use about 1 GB by default. Change it under **Admin › Settings › Storage**, or with :env[MAX_ACCOUNT_SIZE] and :env[LIMIT_ACCOUNT_SIZE]. If someone's usage looks wrong, run `php artisan user:storage:recalculate`.
