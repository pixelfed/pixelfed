# Web app translations

The web app uses [vue-i18n](https://vue-i18n.intlify.dev/) with the same strings as the rest of Pixelfed. Translators keep working in Crowdin on the PHP files in `lang/`. The web app reads JSON copies of them.

## Where strings live

- English source: `lang/en-US/*.php`. New web app strings go in `lang/en-US/webui.php`, grouped by page (`webui.landing.*`).
- Other languages: `lang/<locale>/*.php`, written by Crowdin. Missing keys fall back to `en-US`.
- `auth`, `pagination`, `passwords` and `validation` stay on the server and are not exported.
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
  The third argument picks the plural form. The named `count` replaces the number shown in the text, so pass the formatted string (`formatCount(n)`) there and the raw number as the plural argument.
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
  <a href="/login">{{ t('webui.common.log_in') }}</a>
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

## Common strings

Short generic words live once in `webui.common.*` (for example `webui.common.log_in`). The section comes first in `lang/en-US/webui.php`, with one level of keys.

A string belongs in `webui.common` only when all of these hold:

1. It has at most three words.
2. It has no placeholder.
3. It is a generic action, status or label whose meaning doesn't depend on the page (Log in, Save, Cancel, Follow, Loading…).
4. The literal appears in `.vue` files of at least three different folders under `resources/js`.

To list candidates with counts and folders, run:

```sh
npm run i18n:common
```

If you meet a qualifying string that isn't in the section yet, add it and switch the files that already use their own copy. A page key whose English equals a common key fails the tests, which forces the switch.

## Page sections

Every other string gets its own key in the section of the page or area that uses it: `webui.<area>.<snake_case_key>`, for example `webui.settings.privacy.blocked_title`.

- Keys are lowercase snake_case and nest at most three levels.
- A file reads only `webui.common.*` and keys in its own section.
- Don't read keys that belong to another page, and don't read keys from `web.php` or other exported groups, even when the English is identical. The same text on two pages gets two keys.
- Within one page, use one key per distinct string.
- Keep each area's keys together in an alphabetical block after `common`.
- No HTML in messages. Use `<I18nT>` slots for markup and links.

## Strings outside component setup

`useI18n()` can't be called at import time, so module-level constants and plain `.ts` files can't translate directly. Resolve the text when it renders, in one of these ways:

- Store the key as a string in the constant and call `t(key)` in the component that renders it:

  ```ts
  const tabs = [{ id: 'blocked', label: 'webui.settings.privacy.blocked_title' }]
  // in the template: {{ t(tab.label) }}
  ```

- Export a function that takes `t` and call it from `setup`:

  ```ts
  export function labels(t: (key: string) => string) {
    return [t('webui.settings.privacy.blocked_title')]
  }
  ```

  Type the parameter as `Translate` from `@/i18n/translate` and default it to `i18n.global.t` when callers outside components need the helper:

  ```ts
  import { i18n } from '@/i18n'
  import type { Translate } from '@/i18n/translate'

  export function labels(t: Translate = i18n.global.t) {
    return [t('webui.settings.privacy.blocked_title')]
  }
  ```

- In a `.ts` helper that isn't tied to a component, import `i18n` from `@/i18n` and call `i18n.global.t(...)` when the helper runs, never at import time. The result doesn't update by itself when the locale changes, so run the helper again after a change.

Prefer the first two. They follow locale changes.

## Scanner and key checks

Vitest checks the web app sources on every `npm test`:

- Every key read through `t()`, `$t()`, `te()`, `tm()` or `keypath="…"` must exist in `locales/en-US.json`. Only static string arguments are detected, so write keys in full instead of building them.
- Files in finished batches must contain no hardcoded user-facing text: text nodes and the `placeholder`, `title`, `alt`, `aria-label` and `label` attributes are checked.
- Files read only common keys and keys of their own section, and no page key repeats the English of a common key.
- Every key under `webui` is lowercase snake_case and at most three levels deep.

Text that must stay as it is (product names, file formats, technical terms) goes in the ignore list in `i18n/tools/hardcodedIgnore.ts`, with a reason. Don't add comments to the `.vue` files to silence the scanner.

## Batch checklist

Areas are converted in batches of at most 40 `.vue` files, listed in `i18n/tools/batches.ts`. For each batch:

1. List the files and collect every hardcoded string: text nodes, attributes, toasts, dialogs, confirms, validation messages and the `.ts` helpers of the area. Leave out strings that must not be translated.
2. Move strings that qualify to `webui.common`. Add the rest to the area's own section in `lang/en-US/webui.php`.
3. Replace each literal with `t('webui.<section>.<key>')`, or `<I18nT scope="global">` with named slots where markup sits inside the sentence. Keep classes, structure and accessibility attributes.
4. Resolve strings declared outside setup at render time.
5. In `batches.ts`, set the batch's `sections` and mark it `done: true`.
6. Run `php artisan i18n:export --force` and commit the generated JSON. Fix any key the command reports as skipped.
7. Run the PHP tests, `npm test`, `npm run typecheck`, `npm run lint` and `npm run build`.
8. Update `TODO.i18n.md` for the areas still open.
