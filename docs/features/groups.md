---
title: Groups
description: Let people start groups and join ones on other servers.
---

A group has its own members, posts and moderators. It can be open to anyone, private, or only for people on your server.

Turn Groups on under **Admin › Groups**, or with :env[GROUPS_ENABLED].

## Settings

These are all under **Admin › Groups › Settings**.

| Setting | Default | |
| --- | --- | --- |
| Who can start a group | Everyone | Or accounts older than 7 days, staff only, or nobody |
| Groups per person | 10 | Admins have no limit |
| Members per group | No limit | |
| Groups here federate | On | Gives each group a handle that people on other servers can join |
| Join groups on other servers | On | Lets your members join Lemmy, PieFed, Mbin and other Pixelfed groups |

## Groups and other servers

A group on your server has a handle like `!photography@pixelfed.example`. People on Mastodon, Lemmy, other Pixelfed servers and elsewhere use it to find and join the group.

Your server passes every post and comment on to the group's members. When a moderator removes something, your server tells the others.

If you turn off joining groups elsewhere, the ones people already joined stay readable but stop updating.

### Private groups

Posts in a private group are only sent to servers whose software keeps them private. By default that is Pixelfed, Smithereen, Bonfire and Lemmy 1.0 or newer. Change the list under **Private groups share posts with**, or empty it to keep private groups on your server.

### Images from other servers

Images in remote groups load from the server they came from. To keep copies, choose your server or cloud storage under **Images from other servers**. Photos are deleted after 90 days by default, and avatars stay as long as someone here is in the group.

## Moderation

Each group has its own moderators and reports. As an admin you can also hide a group from Discover or suspend it under **Admin › Groups**. For a group on another server, you can remove it and have everyone here leave.

## Search

People can search posts in groups. This uses your database and needs no setup.

On a very large server you can use Meilisearch or Typesense instead. Set :env[SCOUT_DRIVER], add the settings for your search server, and install its PHP client:

```bash [Shell]
composer require meilisearch/meilisearch-php http-interop/http-factory-guzzle
php artisan config:cache
php artisan scout:sync-index-settings
php artisan scout:import "App\Models\GroupPost"
```

`composer require` changes files that `git pull` updates too, so you will have to repeat it after some updates.

## Older groups

Photos in groups are now saved as WebP. Convert the ones uploaded before 0.16 with:

```bash [Shell]
php artisan groups:photos-webp --dry-run
php artisan groups:photos-webp
```
