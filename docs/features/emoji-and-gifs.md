---
title: Emoji and GIFs
description: Custom emoji, KLIPY GIFs, and where the files go.
---

## Custom emoji

Turn them on under **Admin › Custom emoji**, or with :env[CUSTOM_EMOJI]. When they are off, emoji show as text, like `:blobcat:`.

There are three ways to add emoji:

- **Upload emoji** takes a PNG, JPG, GIF or WebP. Square images look best.
- **Copy from another server** lists the emoji on a server you name, so you can pick the ones you want.
- `php artisan import:emojis` imports a `tar.gz` archive.

Emoji other servers use in their posts are fetched when they are needed.

### Limits

Open **Storage and limits** to change these.

| Setting | Default | |
| --- | --- | --- |
| :env[CUSTOM_EMOJI_LIMIT] | 256 KB | Largest file |
| :env[CUSTOM_EMOJI_SHRINK_SIZE] | 128 | Emoji are resized to fit this many pixels |
| :env[CUSTOM_EMOJI_SHRINK] | On | Resize uploads and copies |
| :env[CUSTOM_EMOJI_SHRINK_REMOTE] | On | Resize emoji from other servers and save them as WebP |
| :env[CUSTOM_EMOJI_WEBP_LOCAL] | Off | Save your own emoji as WebP. A few servers can't show them. |

### Where files are kept

New emoji go to the same place as your media. If you started using [object storage](/configure/storage) later, move the old ones from **Storage and limits**.

The same page can merge duplicate images, clear emoji from other servers and convert files to WebP. Emoji you clear come back when a post uses them again.

## GIFs and stickers

People can add GIFs and stickers from [KLIPY](https://klipy.com) to comments, group posts, messages and story replies.

1. Get a free API key at [partner.klipy.com](https://partner.klipy.com). Choose the content rating there.
2. Paste it under **Admin › Settings › Posts and media**.

You can also set :env[KLIPY_API_KEY] in `.env`. Pixelfed never shows KLIPY's ads.

To turn GIFs off again, use the **GIFs and stickers** switch.
