---
title: Features
description: What Pixelfed can do, what is on by default, and where to change it.
navigation:
  title: All features
---

Some features are on when you install Pixelfed. Others wait until you turn them on, usually because they need more moderation, more storage or a key from another service.

## Off by default

| Feature | Turn it on in the dashboard | Or in `.env` |
| --- | --- | --- |
| [Stories](/features/stories) | Stories | :env[STORIES_ENABLED] |
| [Groups](/features/groups) | Groups | :env[GROUPS_ENABLED] |
| [Custom emoji](/features/emoji-and-gifs) | Custom emoji | :env[CUSTOM_EMOJI] |
| [GIFs and stickers](/features/emoji-and-gifs#gifs-and-stickers) | Settings › Posts and media, with a KLIPY key | :env[KLIPY_API_KEY] |
| [Instagram import](/features/instagram-import) | Settings › Advanced | :env[IMPORT_INSTAGRAM] |
| [Content Credentials](/configure/content-credentials) | Not in the dashboard | :env[PF_C2PA_ENABLED] |
| [Discover for visitors](/features/discover) | Discover | :env[INSTANCE_DISCOVER_PUBLIC] |
| Parental controls, for child accounts a parent manages | Not in the dashboard | :env[INSTANCE_PARENTAL_CONTROLS] |

## On by default

| Feature | Change it in the dashboard | Or in `.env` |
| --- | --- | --- |
| [Discover](/features/discover) | Discover | `PF_DISCOVER_*` |
| [Starter kits](/features/starter-kits) | Starter kits | :env[PF_STARTER_KITS_ENABLED] |
| [Collections and portfolios](/features/collections-and-portfolios) | Always on | :env[PF_MAX_COLLECTION_LENGTH] |
| [Protected comments and Circles](/features/comments-and-circles) | Not in the dashboard | :env[PF_PROTECTED_COMMENTS] |
| [Direct messages](/configure/direct-messages) | Always on | `DM_*` |
| [Post translation](/features/translation) | Settings › Federation | :env[PF_TRANSLATION] |
| [Places](/features/places) | Places | |
| [Camera details](/configure/media#camera-details) | Settings › Posts and media | :env[MEDIA_CAMERA_DETAILS] |
| Embeds on other websites | Settings › Posts and media | :env[INSTANCE_POST_EMBEDS], :env[INSTANCE_PROFILE_EMBEDS] |

## Things members set up themselves

These need nothing from you:

- **Profile layouts.** People choose their header, grid, spacing and pinned collections.
- **Profile links.** Up to 4 links, with a check mark when the page links back with `rel="me"`. They show on Mastodon as well.
- **Quote posts.** People choose who can quote them, and can remove a quote later.
- **Edit history.** Edited posts have a label that opens the earlier versions.
- **Archive.** People can hide a post without deleting it.
- **PeerTube.** Search for a PeerTube video or channel to like, comment and follow. Videos play from the PeerTube server, and only when someone presses play.
