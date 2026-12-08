import { toValue, watchEffect, type MaybeRefOrGetter } from 'vue'
import { pageTitle } from '@/lib/config'
import type { Account, Status } from '@/types/pixelfed'
import { stripEmoji } from '@/utils/richText'

export function useDocumentTitle(title: MaybeRefOrGetter<string | null | undefined>) {
  watchEffect(() => {
    const value = toValue(title)
    if (value) {
      document.title = pageTitle(value)
    }
  })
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
