---
title: Moderation
description: Reports, autospam, limits, suspensions and appeals.
---

Moderation tools are in the admin dashboard, and the official apps have the most common ones. You can give people access to only these pages with a [staff role](/operate/admin-dashboard#staff-roles).

## Reports

Reports about posts, comments, stories, accounts and messages are under **Admin › Reports**, including the ones other servers send you. Reported groups and starter kits have their own list on the **Groups** and **Starter kits** pages.

Several reports about the same thing are grouped together. From a report you can:

- dismiss it
- add a content warning
- hide the post from public feeds, or make it followers only
- remove the post
- limit, suspend or delete the account

To get an email for each report, turn on :env[INSTANCE_REPORTS_EMAIL_ENABLED].

## Autospam

When [autospam](/configure/security#autospam) is on, suspicious posts wait under **Admin › Autospam** and nobody else can see them. Choose **Spam** or **Not spam**. The menu next to those can do the same for everything held from that person, or delete the account.

Your choices teach the filter once you press **Train now**.

## Limit an account

Limiting someone is a step before suspending them. They get the **Limited** role, which by default lets them post to followers, like and follow, and nothing else. Change what it allows under **Admin › Roles**.

## Suspend an account

Find the person under **Admin › Users** and choose **Suspend**. You can set:

- the reason they see on the suspension page and in the email
- a note only staff can see
- when the suspension ends
- whether they can appeal

They are signed out of apps and can't post. Their profile and posts are hidden, and nothing is deleted. A suspension with an end date is lifted by itself.

You can also select several people in the list and suspend, limit or delete them together.

## Appeals

Appeals about suspensions, removed posts and autospam are under **Admin › Appeals**. You can accept one or keep the decision. For suspensions, the person gets an email with your answer. Removed posts can't be brought back.

## Delete an account

**Delete account** removes the person, their posts and their media, and asks other servers to delete their copies. **Delete and block** also stops new signups with that username and IP address.

None of this can be undone.

## Hide without telling anyone

**Admin › Users › Filtered from feeds** keeps someone's posts out of public feeds, trending and Discover. Their posts stay public, and they aren't told.

## Sensitive profiles

If a whole account is adult or otherwise sensitive, use **Mark profile sensitive**. People have to log in and accept a warning before they see it, and it stays out of Discover, trending and search. This works for people on other servers too.

## People on other servers

**Admin › Users › From other servers** lists everyone your server knows about. **Profile rules** under **Admin › Servers** let you block one person, mark their posts as sensitive or keep them out of public feeds, without blocking their whole server.

Blocking someone this way deletes their profile and posts from your server, and turning it off again doesn't bring them back.

To block or limit an entire server, see [Servers and delivery](/operate/servers).

## Blocked images

**Admin › Posts › Blocked images** stops a file from being uploaded again. It has to be the exact same file. A cropped or resized copy gets through.

## Remove old content from other servers

Your database fills up with posts from other servers. This deletes ones that are older than 90 days and that nobody here has liked, shared, bookmarked or replied to:

```bash [Shell]
php artisan statuses:remove-remote --days=90 --dry-run
php artisan statuses:remove-remote --days=90
```

It can run for hours on a big server. `--limit` stops it after a number of posts, and `--sleep` adds a pause so your database can keep up.

To remove one remote account and everything it posted, run `php artisan app:delete-remote-profile`.

## From the command line

| To do this | Run |
| --- | --- |
| Lift a suspension | `php artisan user:unsuspend {id}` |
| Delete an account | `php artisan user:delete {id}` |
| Turn off someone's two-factor | `php artisan user:2fa {username}` |
| See why someone can't sign in | `php artisan status:user {username} --logs` |
| Free up a username | `php artisan app:reclaim-username` |
