import { http, postJson } from '@/lib/http'
import type {
  MastodonAuthConfig,
  MastodonFollowing,
  MastodonLoginResult,
  MastodonProfile,
  MastodonRedirectResult,
  MastodonSessionAction,
  MastodonSignupInput,
} from '@/types/auth'

const quiet = { skipAuthRedirect: true }

export function fetchMastodonConfig(): Promise<MastodonAuthConfig> {
  return postJson<MastodonAuthConfig>('/auth/raw/mastodon/config', undefined, quiet)
}

export async function fetchMastodonDomains(): Promise<string[]> {
  const domains = await postJson<unknown>('/auth/raw/mastodon/domains', undefined, quiet)
  return Array.isArray(domains)
    ? domains.map((domain) => String(domain).trim()).filter((domain) => domain.length > 0)
    : []
}

export function requestMastodonRedirect(domain: string): Promise<MastodonRedirectResult> {
  return postJson<MastodonRedirectResult>('/auth/raw/mastodon/redirect', { domain }, quiet)
}

export function mastodonPreflightUrl(domain: string, dsh: string): string {
  return `/auth/raw/mastodon/preflight?${new URLSearchParams({ d: domain, dsh }).toString()}`
}

export async function checkMastodonSession(): Promise<MastodonSessionAction> {
  const res = await postJson<{ action: MastodonSessionAction }>('/auth/raw/mastodon/s/check', undefined, quiet)
  return res.action
}

export function fetchMastodonProfile(): Promise<MastodonProfile> {
  return postJson<MastodonProfile>('/auth/raw/mastodon/s/prefill', undefined, quiet)
}

export function checkMastodonUsername(username: string): Promise<{ exists: boolean }> {
  return postJson<{ exists: boolean }>('/auth/raw/mastodon/s/username-check', { username }, quiet)
}

export function checkMastodonEmail(email: string): Promise<{ exists: boolean; banned: boolean }> {
  return postJson<{ exists: boolean; banned: boolean }>('/auth/raw/mastodon/s/email-check', { email }, quiet)
}

export async function fetchMastodonFollowing(): Promise<MastodonFollowing[]> {
  const res = await postJson<{ following?: MastodonFollowing[] }>('/auth/raw/mastodon/s/following', undefined, quiet)
  return Array.isArray(res.following) ? res.following : []
}

export async function resolveMastodonAccount(account: string): Promise<string | null> {
  const res = await postJson<{ id?: string }>('/auth/raw/mastodon/s/account-to-id', { account }, quiet)
  return typeof res.id === 'string' && res.id.length > 0 ? res.id : null
}

export async function submitMastodonSignup(input: MastodonSignupInput): Promise<string> {
  const res = await postJson<{ token?: string }>('/auth/raw/mastodon/s/submit', input, quiet)
  if (!res.token) {
    throw new Error('Your account could not be created. Please try again later.')
  }
  return res.token
}

export async function storeMastodonBio(bio: string): Promise<void> {
  await http.post('/auth/raw/mastodon/s/store-bio', { bio }, quiet)
}

export async function storeMastodonAvatar(avatarUrl: string): Promise<void> {
  await http.post('/auth/raw/mastodon/s/store-avatar', { avatar_url: avatarUrl }, quiet)
}

export async function followWithToken(id: string, token: string): Promise<void> {
  await http.post(
    `/api/v1/accounts/${encodeURIComponent(id)}/follow`,
    {},
    {
      ...quiet,
      headers: { Authorization: `Bearer ${token}` },
    },
  )
}

export async function finishMastodonSignup(): Promise<void> {
  await http.post('/auth/raw/mastodon/s/finish-up', undefined, quiet)
}

export function loginWithMastodon(): Promise<MastodonLoginResult> {
  return postJson<MastodonLoginResult>('/auth/raw/mastodon/s/login', undefined, quiet)
}
