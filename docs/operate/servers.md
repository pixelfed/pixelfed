---
title: Servers and delivery
description: Block or limit other servers, share blocklists, and see why deliveries fail.
---

**Admin › Servers** lists every server yours has talked to. **Admin › Delivery** shows how sending to them is going.

## Block or limit a server

Press **Block a server**, or open one from the list.

| Choice | What happens |
| --- | --- |
| Block | Nothing is sent to or accepted from it, and its people and posts are hidden here |
| Hide from public feeds | New posts stay out of the public and network feeds. Followers still see them. |
| Mark posts sensitive | New posts are shown behind a warning |

The last two only affect new posts. You can block a server before it has ever contacted yours. Leave a note about why, for the rest of your staff.

Turn on [signed requests](/configure/private-servers#signed-requests) as well if you don't want blocked servers to read your public posts.

To only talk to servers you choose, use [Island mode](/configure/private-servers#island-mode).

### Blocklists

**Import blocklist** reads an export from another Pixelfed server, a Mastodon blocklist, or a plain list with one domain per line. You see the changes before you apply them. Importing never removes or loosens a block you already have.

**Export blocklist** gives you a file to share.

### People block servers too

Anyone can block a server for themselves in **Settings › Blocked and muted**. When someone blocks a person on another server, Pixelfed tells that server, so both sides can enforce it. Set :env[AP_BLOCK_SYNC_DISCLOSE] to `false` if you don't want to share that.

## When a server stops answering

Servers go offline all the time. Pixelfed stops trying the ones that are down, so they don't hold up everyone else:

1. After 5 failures in a row, it waits an hour before it tries again.
2. The wait doubles each time, up to 24 hours.
3. After 7 days without an answer, it stops trying.

One success clears all of this. If a server you gave up on sends you something, deliveries to it start again.

You can change these numbers under **Admin › Delivery**, or with :env[AP_DELIVERY_FAILURE_THRESHOLD], :env[AP_DELIVERY_MAX_BACKOFF] and :env[AP_DELIVERY_FAIL_AFTER_DAYS].

### Try again now

**Retry now** next to a server tries it right away, and **Retry all paused** does it for all of them. From the command line:

```bash [Shell]
php artisan app:delivery-hosts list --state=failed
php artisan app:delivery-hosts show example.com
php artisan app:delivery-hosts reset example.com
```

::callout{type="tip" title="Were you the one offline?"}
If your own server couldn't reach the internet for a week, it may have given up on everyone else. Run `php artisan app:delivery-hosts reset-failed` to start over.
::

## Missing posts and replies

Your server only gets posts that are sent to it, so it often has part of a conversation or a new profile. Pixelfed fills in some of that when people look:

- Opening a post from another server fetches replies you don't have yet.
- Opening or following a profile loads its most recent posts, up to 20.

Turn either one off under **Admin › Settings › Federation**. The `AP_BACKFILL_*` settings in the [environment reference](/configure/environment#federation) limit how often this happens.
