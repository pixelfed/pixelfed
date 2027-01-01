---
title: Artisan commands
description: Commands for accounts, media, federation and repairs.
---

Run these from your install folder as the user that owns the files. With Docker, put `docker compose exec pixelfed` in front.

Add `--help` to see a command's options. Many commands that change things have `--dry-run`, which shows what would happen.

```bash [Shell]
php artisan user:create --help
```

## Accounts

| Command | What it does |
| --- | --- |
| `user:create` | Creates an account. It asks for the details, or you can pass `--username`, `--email`, `--password`, `--is_admin=1` and `--confirm_email=1`. |
| `user:admin {username}` | Makes someone an admin, or takes it away |
| `user:show {id}` | Shows account details. Takes an ID or a username. |
| `user:table` | Lists the newest accounts |
| `user:setpassword` | Sets a new password |
| `user:checkpassword` | Tests a password and explains why someone can't sign in. Changes nothing. |
| `user:verifyemail {username}` | Marks an email address as verified |
| `user:2fa {username}` | Turns off two-factor |
| `user:unsuspend {id}` | Lifts a suspension |
| `user:avatar-delete {username}` | Resets an avatar |
| `user:delete {id}` | Deletes an account and tells other servers |
| `user:app-magic-link` | Prints the confirmation link for someone who signed up in the app and never got the email |
| `user:storage:recalculate` | Works out storage use again. `--user`, `--stale=<hours>`. |
| `app:reclaim-username` | Deletes an account for good so its username can be used again |
| `app:user-account-delete` | Sends an account deletion to other servers again |
| `app:add-user-domain-block` | Blocks a server for every account |
| `app:delete-user-domain-block` | Removes that block |

## Signups

| Command | What it does |
| --- | --- |
| `admin:invite` | Creates an invite link |
| `admin:registration-blocks` | Manages [signup rules](/operate/signup-protection): `list`, `add`, `remove`, `test`, `scan`, `export` and `import` |
| `app:ip-data` | Manages [IP data](/operate/signup-protection#ip-data): `status`, `import`, `lookup`, `backfill`, `cancel` and `purge` |
| `app:curated-onboarding` | Reviews applications |
| `email:bancheck` | Checks account emails against banned domains |
| `captcha:enable` | Turns captcha on for some pages, or `--all-pages` |
| `app:captcha-toggle-command` | Shows the captcha status and can turn it off |

## Federation

| Command | What it does |
| --- | --- |
| `app:federation` | [Checks federation](/troubleshooting#check-federation-with-appfederation) and explains what is wrong |
| `app:delivery-hosts` | Shows [servers that stopped answering](/operate/servers#when-a-server-stops-answering) and tries them again |
| `app:signing-keys` | Manages [extra signing keys](/federation#signatures): `status`, `generate`, `rotate`, `revoke` and `host` |
| `app:instance-manager` | Bans, unbans, unlists and relists servers |
| `instance:actor` | Creates your server's own actor and key. Run it once. |
| `ap:update-actors` | Sends current profiles to other servers |
| `app:delete-remote-profile` | Deletes an account from another server, and its posts, from yours |
| `statuses:remove-remote` | Deletes old posts from other servers that nobody here interacted with |
| `fix:orphaned-replies` | Connects replies to their post again. Pass `--fix` to change anything. |

## Media and storage

| Command | What it does |
| --- | --- |
| `media:optimize` | Processes photos that were missed |
| `media:gc` | Deletes uploads that were never posted |
| `media:gifs` | Turns animated GIFs into looping videos |
| `media:remote-posters` | Makes thumbnails for videos from other servers |
| `media:filtercleanup` | Cleans up leftover media by server, post or account |
| `regenerate:thumbnails` | Makes every photo thumbnail again |
| `video:thumbnail` | Makes missing video thumbnails |
| `groups:photos-webp` | Converts photos in groups to WebP |
| `app:fetch-missing-media-mime-type` | Fills in missing file types on media from other servers |
| `admin:MediaMoveStorageLocalToCloud` | Moves local media to object storage. `--limit`, `--keep-local`, `--dry-run`. |
| `unstable:MediaMoveStorageCloudToCloud` | Moves media from an old bucket to the current one |
| `unstable:MediaMoveStorageCloudToLocal` | Moves media back to your server |
| `admin:MigrateLocalS3MediaURL` | Updates saved links after your bucket's address changed |
| `avatar:storage` | Shows and moves avatars |
| `avatar:storage-deep-clean` | Deletes avatars nobody uses |
| `storage:maintenance` | Clears temporary files and empty folders |
| `import:emojis` | Imports custom emoji from a `tar.gz` file |
| `admin:resyncemoji` | Downloads emoji from other servers again |
| `c2pa:generate-signer` | Creates a certificate for [signing photos](/configure/content-credentials#sign-your-own-copies) |

## Features

| Command | What it does |
| --- | --- |
| `discover:rank` | Rebuilds the [Discover](/features/discover) lists now |
| `story:repair-index` | Puts back [stories](/features/stories) that went missing. `--full` rebuilds the whole list. |
| `import:cities` | Loads the list of [places](/features/places) |
| `places:build` | Makes a newer list from GeoNames files |
| `app:transform-imports` | Publishes waiting [Instagram imports](/features/instagram-import) |
| `announcements:sync` | Loads [announcements](/operate/announcements#announcements-from-pixelfed) from the file |

## Fix counts and feeds

| Command | What it does |
| --- | --- |
| `admin:recount-posts` | Counts posts again for every account here, in the background. `--status` shows progress. |
| `admin:fixProfileCounts` | Counts followers, following and posts for one account, `--active` or `--all` |
| `admin:fixPostCounts` | Counts likes, shares and comments for one post, `--active` or `--all` |
| `app:home-feed-rebuild` | Rebuilds home, local or network feeds |
| `fix:hashtags` | Repairs hashtags |
| `fix:likes` | Counts likes again |
| `fix:usernames` | Fixes invalid usernames |
| `fix:profile:duplicates` | Merges duplicate profiles |
| `app:fix-missing-user-profile` | Creates a missing profile |

## Look something up

These only read data, so they are safe to run any time.

| Command | What it shows |
| --- | --- |
| `status:user` | Why someone can't sign in or reset their password. `--logs` adds recent activity. |
| `status:profile` | A profile, here or on another server |
| `status:statuses` | A post and its media |
| `status:media` | One file, its links and where it is stored. `--check` tests the files. |
| `status:avatar` | An avatar and where it is stored |
| `status:emoji` | A custom emoji and where it came from |
| `status:instance` | What you know about a server and how it is moderated |
| `c2pa:status` | [Content Credentials](/configure/content-credentials) settings and counts |

## Setup

| Command | What it does |
| --- | --- |
| `install` | Asks questions, writes `.env` and sets up the database |
| `update` | Caches the config and routes, migrates and restarts Horizon |
| `dm:backfill-conversations` | Converts messages from before 0.14.2 |
| `dm:backfill-link-previews` | Moves link previews in messages from before 0.16 |
| `app:push-gateway-refresh` | Checks your push notification key |
| `backup:cloud` | Uploads the newest backup to your backup bucket |
| `notifications:prune-old` | Deletes notifications older than `--months` |

The [scheduler](/install/scheduler) runs a few more by itself.
