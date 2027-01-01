---
title: Stories
description: Photos and videos that disappear after 24 hours.
---

Stories show up above the home feed for a day. People can add text, links and polls, reply to a story, and share a public post to theirs.

Turn them on under **Admin › Stories**, or with :env[STORIES_ENABLED].

## Settings

| Setting | Default | |
| --- | --- | --- |
| :env[STORIES_FEDERATION] | On | Send stories to other Pixelfed servers and show theirs. Turning it off hides the ones already here. |
| :env[STORIES_REPLIES] | On | Replies arrive as direct messages |
| :env[STORIES_MAX_VIDEO_SECONDS] | 60 | Longest video, up to 60 seconds |
| :env[STORIES_MAX_PER_DAY] | 20 | Stories per person in 24 hours |
| :env[STORIES_LINK_MIN_FOLLOWERS] | 1000 | Followers someone needs before they can add links. Only in `.env`. |

Lower the follower limit on a small server, or set it to 0 so everyone can add links.

Video stories need [FFmpeg](/requirements#ffmpeg-9).

## Moderation

**Admin › Stories** shows every live story. When you remove one you have a few seconds to undo it.

## If stories go missing or never expire

The [scheduler](/install/scheduler) removes old stories, so check that it is running.

Pixelfed keeps a list of live stories in Redis. If Redis lost some of its data, the scheduler puts them back within ten minutes. To rebuild the whole list now:

```bash [Shell]
php artisan story:repair-index --full
```

Stories only reach other Pixelfed servers. Mastodon doesn't support them.
