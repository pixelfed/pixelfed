import { getJson, postJson } from '@/lib/http'
import type { Account, CustomEmoji } from '@/types/pixelfed'

export interface LinkedAccount {
  id: string
  username: string
  acct: string
  display_name: string
  emojis?: CustomEmoji[]
  avatar: string | null
  is_active: boolean
  needs_login: boolean
  unread: number | null
}

export interface LinkedAccounts {
  accounts: LinkedAccount[]
  max: number
  can_add: boolean
}

export function fetchLinkedAccounts(): Promise<LinkedAccounts> {
  return getJson<LinkedAccounts>('/api/v1.2/auth/accounts', { skipAuthRedirect: true })
}

export function switchLinkedAccount(id: string): Promise<{ active: Account }> {
  return postJson<{ active: Account }>('/api/v1.2/auth/accounts/switch', { id })
}

export function removeLinkedAccount(id: string): Promise<{ logged_in: boolean; active: Account | null }> {
  return postJson<{ logged_in: boolean; active: Account | null }>('/api/v1.2/auth/accounts/remove', { id })
}
