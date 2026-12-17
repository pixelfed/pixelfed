import type { Account, ProfilePage } from '@/types/pixelfed'

export type CountField = 'followers_count' | 'following_count'

interface Pending {
  from: number
  delta: number
  at: number
}

const pending = new Map<string, Pending>()
const HOLD_MS = 120_000

function keyFor(id: string, field: CountField): string {
  return `${id}:${field}`
}

export function expectCountChange(id: string, field: CountField, shown: number, change: number) {
  if (change === 0) {
    return
  }
  const key = keyFor(id, field)
  const entry = pending.get(key)
  if (entry && Date.now() - entry.at < HOLD_MS) {
    entry.delta += change
    entry.at = Date.now()
    if (entry.delta === 0) {
      pending.delete(key)
    }
    return
  }
  pending.set(key, { from: shown, delta: change, at: Date.now() })
}

function settle(id: string, field: CountField, value: number): number {
  const key = keyFor(id, field)
  const entry = pending.get(key)
  if (!entry) {
    return value
  }
  if (value !== entry.from || Date.now() - entry.at >= HOLD_MS) {
    pending.delete(key)
    return value
  }
  return Math.max(0, value + entry.delta)
}

export function settleAccount<T extends Account>(account: T): T {
  const followers = settle(account.id, 'followers_count', account.followers_count)
  const following = settle(account.id, 'following_count', account.following_count)
  if (followers === account.followers_count && following === account.following_count) {
    return account
  }
  return { ...account, followers_count: followers, following_count: following }
}

export function settleProfile(page: ProfilePage): ProfilePage {
  const account = settleAccount(page.account)
  return account === page.account ? page : { ...page, account }
}

export function shiftCount<T extends Account>(account: T, field: CountField, change: number): T {
  return change === 0 ? account : { ...account, [field]: Math.max(0, account[field] + change) }
}
