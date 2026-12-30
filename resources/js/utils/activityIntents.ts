import type { IntentName, RemoteHome } from '@/api/activityIntents'
import { appConfig } from '@/lib/config'
import type { RemoteKind, RemoteRequest } from '@/lib/remoteInteraction'
import type { Account, Status } from '@/types/pixelfed'

const STORAGE_KEY = 'pf.remoteHome'
const FRESH_FOR = 7 * 24 * 60 * 60 * 1000
const HANDLE = /^([A-Za-z0-9_.-]{1,64})@([A-Za-z0-9.-]{4,253})$/
const DOMAIN = /^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/
const LOCAL_HOST = /(^|\.)(localhost|local|internal|lan|home|arpa)$/i

export function normalizeHandle(input: string): string | null {
  const value = input
    .trim()
    .replace(/^acct:/i, '')
    .replace(/^@/, '')
  const match = HANDLE.exec(value)
  if (!match) {
    return null
  }
  const domain = match[2].toLowerCase().replace(/\.$/, '')
  return DOMAIN.test(domain) ? `${match[1]}@${domain}` : null
}

export function fillTemplate(template: string, values: Record<string, string>): string {
  return template.replace(/\{([A-Za-z][A-Za-z-]*)\}/g, (_match, name: string) => encodeURIComponent(values[name] ?? ''))
}

export function safeIntentUrl(url: string): string | null {
  let parsed: URL
  try {
    parsed = new URL(url)
  } catch {
    return null
  }
  const host = parsed.hostname
  if (
    parsed.protocol !== 'https:' ||
    parsed.username ||
    parsed.password ||
    !host.includes('.') ||
    host.startsWith('[') ||
    /^[\d.]+$/.test(host) ||
    LOCAL_HOST.test(host)
  ) {
    return null
  }
  return parsed.toString()
}

export function postOf(status: Status): Status {
  return status.reblog ?? status
}

export function statusObjectId(status: Status): string {
  const post = postOf(status)
  return String(post.uri || post.url || '')
}

export function isLocalAccount(account: Account): boolean {
  return !account.acct.includes('@')
}

export function accountObjectId(account: Account): string {
  return isLocalAccount(account) ? `https://${appConfig.domain}/users/${account.username}` : String(account.url ?? '')
}

export function fullHandle(account: Account): string {
  return isLocalAccount(account) ? `${account.acct}@${appConfig.domain}` : account.acct
}

export function shareableUrl(request: RemoteRequest): string {
  if (request.kind === 'follow') {
    return String(request.account.url ?? accountObjectId(request.account))
  }
  const post = postOf(request.status)
  return String(post.url || post.uri || '')
}

export interface RemotePlan {
  mode: 'act' | 'open' | 'none'
  url: string | null
}

const ACT: Record<RemoteKind, IntentName> = {
  follow: 'Follow',
  like: 'Like',
  share: 'Announce',
  reply: 'Create',
}

export function planRemote(home: RemoteHome, request: RemoteRequest, draft = ''): RemotePlan {
  const object = request.kind === 'follow' ? accountObjectId(request.account) : statusObjectId(request.status)
  if (!object) {
    return { mode: 'none', url: null }
  }

  const intent = home.intents[ACT[request.kind]]
  if (intent && (request.kind !== 'reply' || intent.includes('{inReplyTo}'))) {
    const values: Record<string, string> =
      request.kind === 'reply'
        ? { inReplyTo: object, content: draft, 'on-success': '(close)', 'on-cancel': '(close)' }
        : { object, 'on-success': '(close)', 'on-cancel': '(close)' }
    const url = safeIntentUrl(fillTemplate(intent, values))
    if (url) {
      return { mode: 'act', url }
    }
  }

  const open = [
    home.intents.Object ? fillTemplate(home.intents.Object, { object }) : null,
    home.subscribe ? fillTemplate(home.subscribe, { uri: object }) : null,
  ]
    .map((url) => (url ? safeIntentUrl(url) : null))
    .find(Boolean)

  return open ? { mode: 'open', url: open } : { mode: 'none', url: null }
}

function isHome(value: unknown): value is RemoteHome {
  if (!value || typeof value !== 'object') {
    return false
  }
  const home = value as Partial<RemoteHome>
  return (
    typeof home.handle === 'string' &&
    typeof home.domain === 'string' &&
    !!home.intents &&
    typeof home.intents === 'object' &&
    Object.values(home.intents).every((template) => typeof template === 'string') &&
    (home.subscribe === null || typeof home.subscribe === 'string') &&
    (home.avatar === null || typeof home.avatar === 'string')
  )
}

export function rememberedHome(): { home: RemoteHome; fresh: boolean } | null {
  try {
    const parsed: unknown = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? 'null')
    if (!parsed || typeof parsed !== 'object') {
      return null
    }
    const { home, at } = parsed as { home?: unknown; at?: unknown }
    if (!isHome(home) || typeof at !== 'number') {
      return null
    }
    return { home, fresh: Date.now() - at < FRESH_FOR }
  } catch {
    return null
  }
}

export function rememberHome(home: RemoteHome): void {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify({ home, at: Date.now() }))
  } catch {
    return
  }
}

export function forgetHome(): void {
  try {
    localStorage.removeItem(STORAGE_KEY)
  } catch {
    return
  }
}

export function intentReturn(value: unknown): { close: true } | { url: string; host: string } | null {
  if (typeof value !== 'string' || !value) {
    return null
  }
  if (value === '(close)') {
    return { close: true }
  }
  const url = safeIntentUrl(value)
  return url ? { url, host: new URL(url).hostname } : null
}
