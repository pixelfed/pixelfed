---
title: Private servers
description: Require an account, federate with only a few servers, or not at all.
---

By default anyone can see public posts, and any server can follow people on yours. You can change both.

| You want | Use |
| --- | --- |
| Only members can see anything | [Require an account](#require-an-account) |
| Only talk to servers you choose | [Island mode](#island-mode) |
| No contact with other servers | [Turn off federation](#turn-off-federation) |
| Everything public, but blocked servers can't read it | [Signed requests](#signed-requests) |

You can combine them. A family server might require an account, close signups and turn off federation.

## Require an account

Turn on **Require an account to see anything** under **Admin › Settings › General**, or set :env[RESTRICTED_INSTANCE] to `true`.

Visitors then only see the sign in, signup and legal pages. This covers every page and the API. Other servers have to sign their requests, and embeds stop working.

::callout{type="warning" title="Photo links still work"}
Anyone who has the direct link to a photo or video can still open it.
::

Members can still be followed from other servers. Turn off federation or use Island mode if you don't want that.

## Island mode

In Island mode your server only federates with servers on your list. Everyone else can't follow people here, send posts here or read posts from here.

Turn it on under **Admin › Servers**. Before you confirm, it shows how many follows would be affected and offers to allow those servers first.

Posts and people from other servers are hidden, not deleted. They come back if you turn Island mode off, and so do the follows.

### Allow servers

Press **Allow servers** and enter one domain per line. `example.com` only allows that exact server. To include its subdomains, write `*.example.com`. Don't do that for hosting companies, because strangers can get a subdomain there.

A server you blocked stays blocked, even if it is on the list.

## Turn off federation

Turn off **Federation** under **Admin › Settings › Federation**, or set :env[ACTIVITY_PUB] to `false`. Your server then stands on its own.

## Signed requests

Turn on **Only answer signed requests** under **Admin › Settings › Federation**, or set :env[AUTHORIZED_FETCH] to `true`. Mastodon calls this secure mode.

Other servers then have to say who they are before they can read posts, collections or full profiles. Servers you blocked get nothing, and neither do servers and people that a member has blocked. A few older servers can't sign these requests, so they can't load posts from yours.

If you leave it off, members can still turn it on for their own account in **Settings › Privacy**. Island mode and requiring an account turn it on for the whole server.

## One post at a time

Members don't need any of this to keep a single post on your server. The composer has an **Only on** your server switch. See [Who can see and comment](/features/comments-and-circles).
