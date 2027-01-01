---
title: Who can see and comment
description: Local posts, protected comments, Circles and quotes.
---

Besides public, unlisted and followers-only, people have a few more ways to limit a post. Nobody has to use them.

## Local posts

The **Only on** switch in the composer keeps a post on your server. People on other servers can't see it, reply to it or share it.

## Protected comments

On most of the fediverse, anyone can reply to a public post, and the author can't remove the reply from other servers. With protected comments, the author decides who can comment, and only comments they let in are shown.

When someone turns on **Protect comments** for a post, they pick who can comment. By default followers can comment right away and everyone else has to ask. They can also hold comments from accounts less than a week old, lock the comments, remove a comment, and block people or servers from commenting.

Only software that supports this can follow the rules, so a protected post is only sent to Pixelfed servers with the feature. Fewer people will see it. The composer explains this, and it can't be turned off once the post is shared.

## Circles

A circle is a private list of up to 25 people. They don't have to follow the person who made it. Someone can share a post with only a circle, or with everyone on the server while only the circle can comment.

People are told when they are added, can see who else is in the circle, and can leave. Nobody outside can see who is in it.

Members can be on other Pixelfed servers, if those support Circles too.

## Turn them off

Protected comments and Circles are one setting. There is no switch in the dashboard.

```ini [.env]
PF_PROTECTED_COMMENTS=false
```

## Quotes

People choose who can quote their posts in **Settings › Privacy**, and can change it for a single post. Followers-only posts can never be quoted. If someone removes a quote, servers that support [FEP-044f](/federation/feps#quote-posts-fep-044f) stop showing it.
