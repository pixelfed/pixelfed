---
title: Collections and portfolios
description: Albums of posts, and a simple website for someone's best work.
---

## Collections

A collection is a set of posts with a title. People can add their own posts and public posts by others, up to 1,000 per collection. Change that with :env[PF_MAX_COLLECTION_LENGTH].

Up to 6 collections can be pinned to a profile.

In **Settings › Privacy**, people choose who can add their posts to collections: everyone, followers or nobody. They can also take a post out of someone else's collection.

Public collections federate between Pixelfed servers. People can search for one by its link, and see the collections on a remote profile. Copies nobody has opened for 90 days are deleted.

## Portfolios

A portfolio is a small website with someone's public photos, separate from their profile. People set theirs up in **Settings › Portfolio**. They pick one of four templates and choose which posts to show, and their public collections can appear as galleries.

Portfolios are at `https://pixelfed.example/i/portfolio/username`.

### Use a subdomain

You can serve them from something like `portfolio.pixelfed.example` instead:

1. Point the subdomain to your server and add it to your certificate.
2. Add it to `server_name` in your web server config. It uses the same `public` folder.
3. Set these in `.env`:

   ```ini [.env]
   PORTFOLIO_DOMAIN=portfolio.pixelfed.example
   PORTFOLIO_PATH=
   ```

4. Rebuild the caches:

   ```bash [Shell]
   php artisan config:cache
   php artisan route:cache
   ```

It has to be a subdomain of :env[APP_DOMAIN].

::callout{type="warning" title="Only empty the path with a subdomain"}
If you leave :env[PORTFOLIO_PATH] empty without a subdomain, portfolios take over your home page.
::
