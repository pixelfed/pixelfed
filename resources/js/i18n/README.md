# Web app translations

The web app uses [vue-i18n](https://vue-i18n.intlify.dev/) with the same strings as the rest of Pixelfed. Translators keep working in Crowdin on the PHP files in `lang/`. The web app reads JSON copies of them.

## Where strings live

- English source: `lang/en-US/*.php`. New web app strings go in `lang/en-US/webui.php`, grouped by page (`webui.landing.*`).
- Other languages: `lang/<locale>/*.php`, written by Crowdin. Missing keys fall back to `en-US`.
- Only the groups listed in `FrontendMessages::WEB_APP` (`helpcenter`, `web`, `webui`) are exported. Everything else stays on the server. If a component needs a key from another group, add the group there; a test fails when the web app looks up a group that isn't exported.
- `locales/<locale>.json` is generated. Don't edit it by hand.

After changing anything in `lang/`, run:

```sh
php artisan i18n:export --force
```

and commit the JSON it writes. A test fails when the JSON is out of date. Crowdin pull requests run the command for you.

## Writing strings

Write them the Laravel way in PHP. The export converts them:

- `'Hello :name'` becomes `'Hello {name}'`: call `t('webui.page.key', { name })`.
- `':count post|:count posts'` becomes a plural: call `t('webui.page.key', { count: formatCount(n) }, n)`.
- `'{0} No posts|:count post|:count posts'` adds a zero form in front of the language's own forms.

Plurals follow each language's own forms in the order Laravel uses (Russian has three, Arabic six), so translators write them as they already do for Laravel. Ranges other than `{0}`, `{1}` and `[2,*]` can't be converted; the command skips those keys and says which.

`@`, `{`, `}` and `|` used as plain text are escaped for you.

## Using strings

```vue
<script setup lang="ts">
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <a href="/login">{{ t('webui.landing.log_in') }}</a>
</template>
```

When part of a string needs markup or a link, put a placeholder in the string and fill it with a slot instead of putting HTML in the translation:

```vue
<I18nT keypath="webui.landing.run_by" tag="span" scope="global">
  <template #account>
    <strong>@{{ acct }}</strong>
  </template>
</I18nT>
```

The page language comes from `<html lang>`, which Laravel sets from the visitor's language choice. English is part of the main bundle; other languages load on their own before the app mounts.
