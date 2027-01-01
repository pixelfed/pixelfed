---
title: Admin dashboard
description: What is where, who on your staff can use it, and what members can do.
---

Open **Admin** from the menu, or go to `/i/admin`. The old dashboard's links lead to the new pages.

| Section | Pages |
| --- | --- |
| Moderation | Reports, Autospam, Appeals, Messages |
| People | Users, Networks, Roles, Onboarding, Invites, Signup protection |
| Content | Posts, Stories, Groups, Starter kits, Hashtags, Places, Discover, Custom emoji |
| Federation | Servers, Delivery, Directory |
| Server | Settings, Pages, Newsroom, Apps, Queues, Diagnostics |

**Messages** are what people send through your contact form. They are not direct messages.

## Staff roles

Not everyone who helps out needs to be an admin. Under **Admin › Roles** you can create roles that open only some pages, like a moderator role with Reports, Autospam and Appeals.

Press **New staff role**, choose what it can open and add people by username. Someone can have more than one role.

Settings, roles and diagnostics are only for admins. Staff can't act on an admin's account.

To make someone a full admin, use their page under **Admin › Users** or run `php artisan user:admin username`.

## What members can do

The same page has three roles for members:

| Role | Who has it | What they can't do by default |
| --- | --- | --- |
| New member | Everyone, for their first 7 days | Put links in captions, send direct messages, trend |
| Member | Everyone after that | |
| Limited | Accounts your staff limit | Comment, message, post stories or links, post publicly, show up in Discover or trending |

You can change what each one allows. The limits on new members keep most spammers from getting anything out of a new account, so think twice before removing them on an open server.

## Look something up

The search at the top finds people, posts, servers, networks and admin pages. If you have an ID, `pid:123` opens a profile and `sid:123` opens a post.

In **Admin › Users**, start a search with `bio:` or `website:` to look in those fields. This is good for finding spam accounts that share a link.

## Audit log

Pixelfed records what staff do, such as suspending someone, removing a post or opening someone's messages, and who did it. You can see it in the history on a person's page under **Admin › Users**.

## Diagnostics

**Admin › Diagnostics** checks your server and suggests fixes. **Copy report** gives you a summary without passwords or keys, which helps when you ask for support.

If someone sees a "Something went wrong" page with a code on it, ask them for the code and paste it under **Read an error code**. It shows you the real error.
