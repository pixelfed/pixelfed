---
title: Instagram import
description: Let people bring their posts over from Instagram.
---

People download their data from Instagram as JSON, open the .zip file in **Settings › Import** and pick the posts they want. The file is read in their browser, and only the posts they pick are uploaded.

Turn it on under **Admin › Settings › Advanced**, or in `.env`:

```ini [.env]
IMPORT_INSTAGRAM=true
```

The [scheduler](/install/scheduler) publishes imported posts twice a day, at 13:00 and 22:00 in your server's time zone. To publish them now, run:

```bash [Shell]
php artisan app:transform-imports
```

## Limits

Imports can add a lot of photos at once. These are only in `.env`:

| Setting | Default | |
| --- | --- | --- |
| :env[PF_IMPORT_IG_MAX_POSTS] | 1000 | Posts per account |
| :env[PF_IMPORT_IG_MAX_ATTEMPTS] | No limit | Times someone can import |
| :env[PF_IMPORT_IG_PERM_MIN_ACCOUNT_AGE] | 1 | Days before a new account can import |
| :env[PF_IMPORT_IG_PERM_MIN_FOLLOWER_COUNT] | 0 | Followers someone needs |
| :env[PF_IMPORT_IG_PERM_ADMIN_ONLY] | Off | Only admins can import |
| :env[PF_IMPORT_IG_ALLOW_VIDEO_POSTS] | On | Include videos |

Imported posts keep their original date. They aren't sent to other servers, so nobody's feed fills up with old photos.
