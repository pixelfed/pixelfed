import { toValue, watchEffect, type MaybeRefOrGetter } from 'vue'
import { pageTitle } from '@/lib/config'
import type { Account, Status } from '@/types/pixelfed'

export function useDocumentTitle(title: MaybeRefOrGetter<string | null | undefined>) {
  watchEffect(() => {
    const value = toValue(title)
    if (value) {
      document.title = pageTitle(value)
    }
  })
}

export function profileTitle(account: Pick<Account, 'username' | 'display_name'>): string {
  const handle = `@${account.username}`
  const name = account.display_name?.trim()
  return name ? `${name} (${handle})` : handle
}

export function postTitle(status: Pick<Status, 'account' | 'content_text'>): string {
  const name = status.account.display_name?.trim() || `@${status.account.username}`
  const caption = (status.content_text ?? '').replace(/\s+/g, ' ').trim()
  if (!caption) {
    return `Post by ${name}`
  }
  return `${name}: "${caption.length > 40 ? `${caption.slice(0, 40).trimEnd()}…` : caption}"`
}
