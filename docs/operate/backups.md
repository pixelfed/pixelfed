---
title: Backups
description: What to back up and how to restore it.
---

Back up four things:

| What | Where | |
| --- | --- | --- |
| Database | MySQL, MariaDB or PostgreSQL | Accounts, posts, follows and the keys used for federation |
| `.env` | The root of your install | APP_KEY and your passwords. Without APP_KEY, some data can't be read. |
| App keys | `storage/oauth-*.key` | Losing these signs everyone out of their apps |
| Media | `storage/app/public`, or your bucket | Photos and videos |

If you [sign photos](/configure/content-credentials#sign-your-own-copies), add `storage/app/c2pa`.

You don't need to back up Redis. If it is lost, people have to sign in again and waiting jobs are gone.

## Database

A plain dump works for any size:

```bash [Shell]
mysqldump --single-transaction --quick --routines pixelfed | gzip > pixelfed-$(date +%F).sql.gz
```

For PostgreSQL:

```bash [Shell]
pg_dump -Fc pixelfed > pixelfed-$(date +%F).dump
```

With Docker:

```bash [Shell]
docker compose exec db sh -c 'mysqldump --single-transaction --quick -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' | gzip > pixelfed-$(date +%F).sql.gz
```

Run it every day with cron, and copy the file to another machine.

## Built-in backups

Pixelfed also has a backup command, from [spatie/laravel-backup](https://spatie.be/docs/laravel-backup):

```bash [Shell]
php artisan backup:run --only-db
php artisan backup:list
```

Leave out `--only-db` to include files, but media usually makes that far too big. Set :env[BACKUP_ARCHIVE_PASSWORD] to encrypt the archive.

To send the newest backup to a bucket:

```ini [.env]
PF_BACKUP_DRIVER=s3
PF_BACKUP_KEY=your-key
PF_BACKUP_SECRET=your-secret
PF_BACKUP_ENDPOINT=https://s3.us-east-1.amazonaws.com
PF_BACKUP_REGION=us-east-1
PF_BACKUP_BUCKET=pixelfed-backups
```

```bash [Shell]
php artisan backup:cloud
```

Don't use the same bucket as your media. A different company is even better.

## Media

Copy `storage/app/public` with `rsync`, restic or Borg. If you use object storage, turn on versioning or replication at your provider.

## Restore

1. Install the same version of Pixelfed you had, following the [install guide](/install).
2. Put your old `.env` back before you run any commands.
3. Restore the database, then the `storage` folder or your bucket.
4. Run `php artisan config:cache` and `php artisan route:cache`, and restart Horizon.

::callout{type="danger" title="Don't create a new APP_KEY"}
Never run `key:generate` on a restored server. Two-factor codes and other encrypted data would stop working for good.
::

Try a restore on a spare machine once, before you need it.
