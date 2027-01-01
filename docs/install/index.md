---
title: Choose an install method
description: Docker Compose, or by hand on Debian and Ubuntu.
navigation:
  title: Choose an install method
---

There are two ways to install Pixelfed. We recommend Docker Compose for most people. Both use the same `.env` file and database, so you can switch later.

## Docker Compose

The repository includes a `Dockerfile` and a `docker-compose.yml`. They run Pixelfed, MySQL, Redis, Horizon and the scheduler in separate containers. FFmpeg, libvips and the web interface are built into the image, and migrations run when the container starts.

You need your own reverse proxy in front of it for HTTPS.

[Install with Docker Compose](/install/docker)

## By hand

You install PHP, a database, Redis, libvips, FFmpeg and Node.js yourself, then run Pixelfed from a Git checkout behind nginx or Apache.

This suits you if you already run PHP apps, use something like Laravel Forge, or want the database and Redis on other machines.

[Install by hand](/install/manual)

## Differences

| | Docker Compose | By hand |
| --- | --- | --- |
| Updating | `git pull`, rebuild, restart | `git pull`, install packages, build the web interface, migrate, restart Horizon |
| PHP, FFmpeg and libvips | Come with the image | You keep them up to date |
| Several machines | You edit the compose file | You point `.env` at them |
| Logs | `docker compose logs` | Files in `storage/logs` |

After either one, go through [After installing](/install/after-installing).
