---
title: Direct messages
description: Group chats, message requests and limits.
---

People can message one person or a small group, here or on other servers. Messages can include photos, videos and GIFs. Conversations with people on Mastodon stay in one thread on both sides.

::callout{type="warning" title="Not encrypted"}
Messages aren't end to end encrypted. Tell your members that server admins, here and on the other person's server, can technically read them.
::

## Limits

| Setting | Default | |
| --- | --- | --- |
| :env[DM_GROUPS_ENABLED] | true | Allow group chats |
| :env[DM_MAX_PARTICIPANTS] | 10 | People in a chat, including the sender |
| :env[DM_MAX_MESSAGE_LENGTH] | 2000 | Characters per message |
| :env[DM_MAX_MEDIA] | 4 | Photos or videos per message |

Messages from other servers with more people than the limit are dropped.

## Message requests

People choose whether anyone can message them. If not, messages from people they don't follow go to **Requests**, without a notification. Until they accept or reply:

- someone on your server can only send :env[DM_REQUEST_SENDER_LIMIT] message
- only :env[DM_REQUEST_INBOUND_LIMIT] messages from someone on another server are kept

## New accounts

People can't send messages in their first 7 days. To change that, turn on **Send direct messages** for the **New member** role under **Admin › Roles**.

If you allow that, you can still set :env[INSTANCE_ALLOW_NEW_DMS] to `false`, which stops accounts from starting conversations for their first 72 hours.

## Reading messages as an admin

Admins can open someone's conversation from their account page, for example to look into a report. You have to give a reason, which goes in the audit log, and the conversation locks again after 30 minutes. Staff who aren't admins can't do this.

## Coming from an older version

Pixelfed 0.14.2 changed how messages are stored. Migrations convert the old ones, but servers with more than :env[DM_BACKFILL_INLINE_THRESHOLD] messages have to do it themselves afterwards:

```bash [Shell]
php artisan dm:backfill-conversations
```

Coming from 0.15 or older, link previews in old messages also need moving:

```bash [Shell]
php artisan dm:backfill-link-previews
```

## For app developers

See the [Direct Messages API](https://developers.pixelfed.org/api/direct).
