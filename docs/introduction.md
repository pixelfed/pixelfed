---
title: Introduction
description: What Pixelfed is and what these docs cover.
---

Pixelfed is free, open source software for sharing photos and videos. Anyone can run a Pixelfed server, and people on it can follow, like and comment on accounts on other Pixelfed servers, Mastodon and anything else that speaks ActivityPub.

These docs are for people who run a server. Start with one of these:

- [Install Pixelfed](/install) with Docker Compose, or by hand on Debian or Ubuntu.
- [Change settings](/configure) in the admin dashboard or in `.env`. The [environment reference](/configure/environment) lists every variable.
- [Pick features](/features) such as Stories, Groups and starter kits.
- [Update](/operate/updating), [back up](/operate/backups) and [moderate](/operate/moderation) your server.
- [Fix a problem](/troubleshooting).

If you work on other ActivityPub software, see [how Pixelfed federates](/federation).

::callout{type="tip"}
Building an app or a bot? The API docs are at [developers.pixelfed.org](https://developers.pixelfed.org).
::

## Before you invite people

You will be looking after other people's photos and accounts, so sort these out first:

- **Backups.** Copy the database, your `.env` file and media somewhere else. See [Backups](/operate/backups).
- **Signups.** Open registration attracts spam. You can [approve people by hand or use invite links](/configure/registration) instead.
- **Updates.** Read the [changelog](/changelog) before each one.
- **Storage.** Photos add up. [Object storage](/configure/storage) stops them filling your disk.

## Get help

Ask in the [community chat](/project/community) or search [GitHub Discussions](https://github.com/pixelfed/pixelfed/discussions). For federation problems, run `php artisan app:federation` first and include what it says.
