---
title: Announcements
description: Tell everyone about maintenance, new rules or other news.
---

Write announcements under **Admin › Newsroom**. They are public at `/site/newsroom`, unless you hide the full post from visitors.

For each post you choose:

- a title and a short summary
- a longer text, which is optional
- whether to show a banner at the top of the home feed until people close it
- whether to send everyone a notification
- when to publish it

You can't take a notification back, so check the text first.

**Banner style** changes how announcements look for everyone on your server.

Other apps get announcements through the API and show the summary.

## Announcements from Pixelfed

A new version sometimes shows members a short message, for example when a feature has moved. Each person sees it once. These come with Pixelfed and have nothing to do with your Newsroom.

To turn them off, set :env[PF_ANNOUNCEMENTS] to `false`.

To write your own, copy `resources/announcements/announcements.json`, point :env[PF_ANNOUNCEMENTS_FILE] at your copy and run:

```bash [Shell]
php artisan announcements:sync
```
