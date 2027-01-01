---
title: Scheduler
description: One cron line that runs cleanup and maintenance.
---

Add one cron entry for the user that runs Pixelfed:

```bash [Shell]
sudo crontab -u www-data -e
```

```cron [crontab]
* * * * * cd /var/www/pixelfed && php artisan schedule:run >> /dev/null 2>&1
```

It runs every minute, and Laravel works out which tasks are due. Docker installs already have a scheduler container. On Laravel Forge, turn on the scheduler for the site.

**Admin › Diagnostics** shows when the scheduler last ran.

## What it runs

| Task | When | What it does |
| --- | --- | --- |
| `story:gc` | Every 5 minutes | Removes stories older than 24 hours |
| `app:suspension-maintenance` | Every 5 minutes | Lifts suspensions that have ended |
| `horizon:snapshot` | Every 5 minutes | Records queue stats for the graphs |
| `story:repair-index` | Every 10 minutes | Puts back live stories that went missing from Redis |
| `discover:rank` | Every 15 minutes | Rebuilds the Discover lists |
| `media:optimize` | Hourly | Processes photos that were missed |
| `media:gc` | Hourly | Deletes uploads that were never posted |
| `admin:MediaMoveStorageLocalToCloud` | Hourly | Moves leftover local files to object storage, if you use it |
| `app:group-image-copies` | Hourly | Removes old copies of images from groups on other servers |
| `app:group-like-digests` | Hourly | Sends daily summaries of likes in groups |
| `protected-comments:sync` | Hourly | Refreshes comments on protected posts from other servers |
| `app:hashtag-cached-count-update` | Hourly | Updates hashtag counts |
| `notifications:prune-old` | Every 6 hours | Deletes old notifications |
| `gc:failedjobs`, `gc:passwordreset`, `gc:sessions` | Once or twice a day | Clears old failed jobs, reset links and sessions |
| `storage:maintenance` | Daily | Clears temporary files and empty folders |
| `federation:block-sync-reconcile` | Daily | Checks synced blocks with other servers |
| `onboarding:close-expired` | Daily | Closes applications whose email link expired |
| `app:profile-links-recheck` | Daily | Checks verified profile links again |
| `discover:prune` | Daily | Forgets hidden Discover posts after six months |
| `app:weekly-instance-scan` | Weekly | Updates what we know about other servers |
| `app:collections-prune-remote`, `app:starter-kits-prune-remote` | Weekly | Removes copies of remote collections and starter kits nobody opens |
| `announcements:sync` | Weekly | Loads announcements that come with Pixelfed |

Instagram imports add a few more. `php artisan schedule:list` shows everything and when it runs next.
