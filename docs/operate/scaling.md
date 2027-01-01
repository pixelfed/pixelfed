---
title: Scaling
description: What to change when your server gets busy.
---

One machine is enough for most servers. When things get slow, start with **Admin › Queues** to see what is waiting.

## Workers

| If this is slow | Raise |
| --- | --- |
| Your posts show up late on other servers | :env[HORIZON_DELIVER_MAX_PROCESSES] |
| Likes, follows and replies from other servers come in late | :env[HORIZON_MAX_PROCESSES] |
| New posts take a while to reach home feeds | :env[HORIZON_FANOUT_MAX_PROCESSES] |
| Uploads keep processing | :env[HORIZON_MEDIA_MAX_PROCESSES] |
| Files take a while to reach your bucket | :env[HORIZON_MEDIA_STORE_MAX_PROCESSES] |
| Imports and deletions take forever | :env[HORIZON_BACKGROUND_MAX_PROCESSES] |

Each worker is a PHP process that uses up to :env[HORIZON_SUPERVISOR_MEMORY] MB, and photo jobs use more. Check that you have the memory before you add workers.

## Deliveries

Deliveries go out in groups of :env[ACTIVITYPUB_DELIVERY_CHUNK_SIZE], with :env[ACTIVITYPUB_DELIVERY_CONCURRENCY] at the same time. Raise the second one if you have workers waiting on slow servers. Servers that are down are [skipped](/operate/servers#when-a-server-stops-answering).

## Redis

- Give Redis enough memory, and don't let it evict keys. Queues, feeds and stories live there.
- Use the `phpredis` client (:env[REDIS_CLIENT]), which is faster than `predis`.
- If Redis is on the same machine, connect through a Unix socket.
- Keep sessions in Redis with :env[SESSION_DRIVER].

## Database

- Give MySQL or MariaDB enough `innodb_buffer_pool_size` for the data people use most.
- Turn on :env[INSTANCE_TOTAL_POSTS_COUNT_ESTIMATE] if you have tens of millions of posts. Counting them gets slow.
- [Remove old posts from other servers](/operate/moderation#remove-old-content-from-other-servers). They are usually most of your database.

## Media

Use [object storage](/configure/storage) with a CDN, so your server doesn't have to send every photo.

## Feeds

The network feed keeps :env[INSTANCE_NETWORK_TIMELINE_CACHE_DROPOFF] posts and goes back :env[PF_NETWORK_TIMELINE_DAYS_FALLOFF] days. Hashtag feeds stop after :env[PF_INSTANCE_TIMELINE_TAG_MAX_PAGES] pages.

If feeds look wrong after a Redis problem, rebuild them:

```bash [Shell]
php artisan app:home-feed-rebuild --active 7 --local --network
```

## Monitoring

[Laravel Pulse](https://pulse.laravel.com) shows slow requests, jobs and queries at `/admin/pulse`. Turn it on with :env[PULSE_ENABLED]. On a busy server, set :env[PULSE_INGEST_DRIVER] to `redis`.

## More than one app server

- Use the same database, Redis and bucket for all of them, and the same `.env`, including APP_KEY.
- Keep sessions and the cache in Redis.
- Give each server its own :env[SNOWFLAKE_WORKER_ID], or two posts can end up with the same ID.
- Set :env[TRUST_PROXIES] to your load balancer.
- Run the scheduler on one of them. If you run it on several, they need to share a Redis cache.
