# Artisan Commands

This directory contains Pixelfed's custom Artisan console commands, grouped into
subfolders by purpose. Laravel auto-discovers every command in this tree, so the
subfolder is purely organizational — the command name is defined by each class's
`$signature`.

Run any command with `php artisan <command>`, and append `--help` to see its
full argument and option list.

## Folder layout

| Folder        | Namespace                         | Purpose                                                                                     |
| ------------- | --------------------------------- | ------------------------------------------------------------------------------------------- |
| `Admin/`      | `App\Console\Commands\Admin`      | Instance administration and operator tooling                                                |
| `Deprecated/` | `App\Console\Commands\Deprecated` | Historical one-off migrations whose root issue is already resolved; kept for reference only |
| `Dev/`        | `App\Console\Commands\Dev`        | Local development and localization build helpers                                            |
| `FixBugs/`    | `App\Console\Commands\FixBugs`    | One-off repair and data-fix utilities                                                       |
| `Install/`    | `App\Console\Commands\Install`    | Installation and upgrade                                                                    |
| `Internal/`   | `App\Console\Commands\Internal`   | Scheduled/background maintenance (mostly run by the scheduler)                              |
| `Status/`     | `App\Console\Commands\Status`     | Read-only debug/diagnostic inspectors                                                       |
| `User/`       | `App\Console\Commands\User`       | User account management                                                                     |
| `Concerns/`   | `App\Console\Commands\Concerns`   | Shared traits used by commands (not commands themselves)                                    |

---

## Admin

| Command                                 | Description                                                                                                                                                                                                         |
| --------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `admin:invite`                          | Create an invite link.                                                                                                                                                                                              |
| `backup:cloud`                          | Send backups to cloud storage.                                                                                                                                                                                      |
| `email:bancheck`                        | Check user emails against banned domains.                                                                                                                                                                           |
| `admin:registration-blocks`             | Manage registration blocks (`list`, `add <type> <pattern>`, `remove <id>`, `test`) and `scan` existing accounts against them (read-only, `--days`, `--type`, `--limit`). |
| `app:captcha-toggle-command`            | Show captcha status and optionally disable it.                                                                                                                                                                      |
| `app:curated-onboarding`                | Manage curated onboarding applications.                                                                                                                                                                             |
| `app:delete-remote-profile`             | Delete a remote profile.                                                                                                                                                                                            |
| `import:cities`                         | Import the places dataset (`storage/app/places.tsv`, or the older `cities.json`) and its states and provinces. Updates places by ID and never removes them. |
| `places:build`                          | Merge GeoNames exports (`cities500.zip` and `admin1CodesASCII.txt`) into `storage/app/places.tsv` and `places-admin1.tsv`, keeping every existing place ID. |
| `import:emojis`                         | Import custom emojis from a `tar.gz` archive (supports `--prefix`/`--suffix`).                                                                                                                                      |
| `c2pa:generate-signer`                  | Create an instance CA and ES256 signing certificate for Content Credentials (C2PA). |
| `app:instance-manager`                  | Manage federated instances.                                                                                                                                                                                         |
| `app:delivery-hosts`                    | Inspect and reset the ActivityPub delivery circuit breaker (`list` with `--state=all,failing,open,failed`, `show <domain>`, `reset <domain>`, `reset-failed`). Hosts down for 7+ days are marked failed. |
| `unstable:MediaMoveStorageCloudToCloud` | Cold-migrate media from an old S3 bucket to the current cloud bucket, verifying each copy.                                                                                                                          |
| `unstable:MediaMoveStorageCloudToLocal` | Migrate cloud media back to local storage (download, verify, rewrite URLs, optionally delete cloud copy).                                                                                                           |
| `admin:MediaMoveStorageLocalToCloud`    | Migrate local media to cloud storage (upload, verify, rewrite URLs, delete local copy).                                                                                                                             |
| `admin:MigrateLocalS3MediaURL`          | Rewrite stale local media cloud URLs from storage paths to the configured S3 host. Replaces the old `media:cloud-url-rewrite`.                                                                                      |
| `admin:fixProfileCounts`                | Resync a profile's cached counts (followers, following, statuses) from source tables; supports bulk `--all`/`--active`.                                                                                             |
| `admin:recount-posts`                   | Recount every local account's post count on the `recount` queue (one worker, its own Horizon supervisor). Supports `--size`, `--from-id`, `--dry-run`, `--force`, and `--status` for progress. |
| `admin:fixPostCounts`                   | Resync a post's cached counts (likes, boosts, comments) from source tables; supports bulk `--all`/`--active`.                                                                                                       |
| `regenerate:thumbnails`                 | Regenerate image thumbnails for all image media.                                                                                                                                                                    |
| `ap:update-actors`                      | Send Update Actor activities to known remote servers (`--force`).                                                                                                                                                   |
| `video:thumbnail`                       | Generate missing video thumbnails.                                                                                                                                                                                  |
| `storage:maintenance`                   | Sweep stale `remcache` temp files and prune empty directories left by the media/story/avatar/import flows. Quiet by default (`-v` for detail); supports `--hours`, `--only` (`remcache`,`empty-dirs`), `--dry-run`. |
| `statuses:remove-remote`                | Hard delete remote statuses fetched more than `--days` (default 90) ago that no local account interacted with, plus their side rows (likes, mentions, hashtags, media, polls). Supports `--dry-run`, `--skip-media`, `--limit`, `--sleep`, `--start-id`. |

## Dev

| Command         | Description                                                                                                     |
| --------------- | --------------------------------------------------------------------------------------------------------------- |
| `i18n:export`   | Build the locales manifest (`lang/locales.json`) and the web app messages (`resources/js/i18n/locales/*.json`). |
| `seed:devusers` | Seed dev users (admin + regular) with random passwords.                                                         |
| `seed:follows`  | Seed follow relationships for testing.                                                                          |

## FixBugs

| Command                             | Description                                                                                                                            |
| ----------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| `fix:avatars`                       | Replace old SVG identicon avatars with the default PNG avatar.                                                                         |
| `avatar:storage`                    | Manage avatar storage.                                                                                                                 |
| `avatar:storage-deep-clean`         | Clean up orphaned avatar storage.                                                                                                      |
| `media:optimize`                    | Find and optimize media that has not yet been optimized.                                                                               |
| `app:fetch-missing-media-mime-type` | Backfill missing MIME types on remote media by issuing HEAD requests.                                                                  |
| `fix:profile:duplicates`            | Fix duplicate profiles.                                                                                                                |
| `fix:hashtags`                      | Fix hashtag records.                                                                                                                   |
| `fix:likes`                         | Recalculate like counts.                                                                                                               |
| `fix:orphaned-replies`              | Find remote replies stored without a parent and relink them (`--fix`), optionally deleting unrecoverable ones (`--prune`). Read-only by default. |
| `media:fix-nonlocal-driver`         | Repair filesystem records when `FILESYSTEM_DRIVER` is not set to local.                                                                |
| `app:fix-missing-user-profile`      | Interactively create a missing profile for an affected user.                                                                           |
| `fix:protected-comments`            | Sign protected and Circle comments made before comments were signed, so they show up again (`--dry-run` only counts them). Run again later to ask servers that had not updated yet. |
| `fix:usernames`                     | Fix invalid usernames.                                                                                                                 |
| `app:hashtag-related-generate`      | Generate related-hashtag data for a given tag.                                                                                         |
| `media:fix`                         | Null out media `filter_class` values no longer present in `Filter::classes()`. Still relevant: image filters remain an active feature. |

## Install

| Command          | Description                                                          |
| ---------------- | -------------------------------------------------------------------- |
| `instance:actor` | Generate the instance actor.                                         |
| `install`        | CLI installer (`--dangerously-overwrite-env`, `--domain`, `--name`). |
| `update`         | Run Pixelfed schema updates between versions.                        |

## Internal

These are primarily invoked by the scheduler (see `bootstrap/app.php`) rather than run by hand.

| Command                                    | Description                                             |
| ------------------------------------------ | ------------------------------------------------------- |
| `app:account-post-count-stat-update`       | Update post counts from recent activity.                |
| `app:cleanup-expired-app-registrations`    | Delete app registrations older than 90 days.            |
| `app:collections-prune-remote`             | Remove remote collections nobody opened in 90 days (`--days`), or whose owner or server is gone. |
| `app:starter-kits-prune-remote`           | Remove starter kits from other servers nobody opened in 30 days (`--days`), or whose owner is gone. Hidden, staff-marked and reported kits are kept. |
| `federation:block-sync-reconcile`          | FEP-070c: reconcile blocks received from peers.         |
| `protected-comments:sync`                  | FEP-3a95: refresh comments on protected posts from other servers. |
| `onboarding:close-expired`                 | Close applications whose email confirmation link expired. |
| `gc:sessions`                              | Garbage-collect database sessions.                      |
| `gc:failedjobs`                            | Delete failed jobs older than one month.                |
| `app:hashtag-cached-count-update`          | Update cached hashtag counters (`--limit`).             |
| `app:import-remove-deleted-accounts`       | Remove import data belonging to deleted accounts.       |
| `app:import-upload-clean-storage`          | Delete import storage directories for non-active users. |
| `app:import-upload-garbage-collection`     | Garbage-collect skipped Instagram import posts.         |
| `app:import-upload-media-to-cloud-storage` | Migrate imported Instagram media to S3 (`--limit`).     |
| `app:instance-update-active-users`         | Recalculate MAU / half-year active user counts.         |
| `app:instance-update-total-local-posts`    | Update the total local post count.                      |
| `media:gc`                                 | Delete media uploads not attached to any active status. |
| `app:notification-epoch-update`            | Update the notification epoch.                          |
| `gc:passwordreset`                         | Delete password reset tokens older than 24 hours.       |
| `app:push-gateway-refresh`                 | Refresh push-notification gateway support.              |
| `app:software-update-refresh`              | Refresh latest software version data.                   |
| `story:gc`                                 | Clear expired stories.                                  |
| `story:repair-index`                       | Re-add live stories missing from the Redis story index (every 10 minutes). `--full` rebuilds the whole index. |
| `app:transform-imports`                    | Transform completed imports into statuses.              |
| `app:weekly-instance-scan`                 | Scan instance nodeinfo weekly.                          |

## Deprecated

Historical one-off migrations whose underlying issue is already resolved in the
current codebase. Retained for reference and rare legacy-data recovery; not
expected to be needed on a current install.

| Command        | Description                                                        | Why deprecated                                                                                                                              |
| -------------- | ------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------- |
| `status:dedup` | Remove duplicate statuses from before the unique-URI migration.    | `statuses.uri` has had a unique index since the 2019 `add_unique_to_statuses_table` migration, so duplicate URIs can no longer be inserted. |
| `fix:avatars`  | Replace old SVG identicon avatars with the default PNG/JPG avatar. | SVG identicon avatars are no longer generated anywhere; new avatars default to `public/avatars/default.jpg`.                                |

## Status (debug/diagnostics)

Read-only inspectors for troubleshooting. They do not modify data.

| Command          | Description                                                                                                 |
| ---------------- | ----------------------------------------------------------------------------------------------------------- |
| `c2pa:status`    | Show the Content Credentials (C2PA) driver, trust anchors, signer certificate and stored counts.             |
| `status:post`    | Show detailed metadata for a post and its media, including stored vs expected media URLs.                   |
| `status:profile` | Show detailed metadata for a local or remote profile (federation-aware).                                    |
| `status:user`    | Show detailed diagnostics for a user account (login & password reset), with recent account logs (`--logs`). |

## User

| Command                        | Description                                                                                       |
| ------------------------------ | ------------------------------------------------------------------------------------------------- |
| `app:add-user-domain-block`    | Apply a domain block for all users.                                                               |
| `app:delete-user-domain-block` | Remove a domain block for all users.                                                              |
| `app:reclaim-username`         | Force-delete a user and profile to reclaim a username.                                            |
| `app:user-account-delete`      | Federate an account deletion (`--concurrency`, `--chunk`, `--attempts`, `--target`, `--dry-run`). |
| `user:admin`                   | Grant or remove admin privileges for a user.                                                      |
| `user:avatar-delete`           | Delete a user avatar and reset to default (`--force`).                                            |
| `user:checkpassword`           | Read-only: verify a candidate password against the stored hash and diagnose login rejection.      |
| `user:create`                  | Create a new user.                                                                                |
| `user:delete`                  | Delete an account (`--force`).                                                                    |
| `user:app-magic-link`          | Get the app magic link for in-app registrations missing a confirmation email.                     |
| `user:setpassword`             | Set/reset a user password (prompts securely, bcrypt).                                             |
| `user:show`                    | Show user info.                                                                                   |
| `user:table`                   | Display the latest users.                                                                         |
| `user:2fa`                     | Disable two-factor authentication for a username.                                                 |
| `user:unsuspend`               | Unsuspend a local user.                                                                           |
| `user:verifyemail`             | Verify a user's email address.                                                                    |
