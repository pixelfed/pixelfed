import { readonly, ref, toValue, watch, type MaybeRefOrGetter } from 'vue'
import { useRoute } from 'vue-router'
import { pageTitle } from '@/lib/config'
import type { Account, Status } from '@/types/pixelfed'
import { stripEmoji } from '@/utils/richText'

const heading = ref<{ path: string; title: string } | null>(null)

export function usePageHeading() {
  return readonly(heading)
}

export function useDocumentTitle(title: MaybeRefOrGetter<string | null | undefined>) {
  const route = useRoute()
  watch(
    () => toValue(title),
    (value) => {
      if (value) {
        document.title = pageTitle(value)
        heading.value = { path: route.path, title: value }
      }
    },
    { immediate: true },
  )
}

export function accountName(account: Pick<Account, 'display_name' | 'emojis'>): string {
  return stripEmoji(account.display_name?.trim() ?? '', account.emojis)
}

export function profileTitle(account: Pick<Account, 'username' | 'display_name' | 'emojis'>): string {
  const handle = `@${account.username}`
  const name = accountName(account)
  return name ? `${name} (${handle})` : handle
}

export function postTitle(status: Pick<Status, 'account' | 'content_text' | 'emojis'>): string {
  const name = accountName(status.account) || `@${status.account.username}`
  const caption = stripEmoji(status.content_text ?? '', status.emojis)
    .replace(/\s+/g, ' ')
    .trim()
  if (!caption) {
    return `Post by ${name}`
  }
  return `${name}: "${caption.length > 40 ? `${caption.slice(0, 40).trimEnd()}…` : caption}"`
}
