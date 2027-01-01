---
title: Translation
description: Translate posts in the browser, and change the language of your server.
---

## Translate posts

People can translate posts, comments and bios into languages they read. It uses the translation models from Firefox and runs in their browser, so the text never leaves their device.

The browser downloads a model the first time someone needs that language. You choose where from, under **Admin › Settings › Federation**:

| Option | What happens |
| --- | --- |
| This server, then Mozilla | Your server fetches each model from Mozilla once and keeps it. Readers download it from you. This is the default. |
| Mozilla only | Readers download from Mozilla, which can see their IP address and which languages they want. |

Models on your server are kept in `storage/app/translation-models`. The settings page shows how much space they use and has a button to clear them.

Turn translation off in the same place, or with :env[PF_TRANSLATION].

## Language of the web app

Set the default with :env[APP_LOCALE], using a full code like `en-US`, `de-DE` or `pt-PT`. Visitors get the language their browser asks for, and people can choose their own in their account settings.

Pixelfed is translated by volunteers on [Crowdin](https://crowdin.com/project/pixelfed).
