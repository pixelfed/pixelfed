import { deleteJson, getJson, postJson, putJson } from '@/lib/http'
import type { OAuthClient, OAuthScope, PersonalAccessToken } from '@/types/settings'

type RawClient = {
  id: string | number
  name?: string
  redirect?: string | null
  redirect_uris?: string[] | null
  secret?: string | null
  plain_secret?: string | null
  pf_hold?: string | null
  created_at?: string | null
  grant_types?: string[] | null
  personal_access_client?: boolean
  password_client?: boolean
}

function normalizeClient(raw: RawClient): OAuthClient {
  const uris = Array.isArray(raw.redirect_uris)
    ? raw.redirect_uris
    : String(raw.redirect ?? '')
        .split(',')
        .map((uri) => uri.trim())
        .filter(Boolean)
  return {
    id: String(raw.id),
    name: raw.name ?? '',
    redirect_uris: uris,
    hold: raw.pf_hold === 'review' || raw.pf_hold === 'revoked' ? raw.pf_hold : null,
    created_at: raw.created_at ?? null,
    plain_secret: raw.plain_secret ?? null,
  }
}

function isAppClient(raw: RawClient): boolean {
  if (raw.personal_access_client || raw.password_client) {
    return false
  }
  return !(raw.grant_types ?? []).includes('personal_access')
}

export async function fetchClients(): Promise<OAuthClient[]> {
  const list = await getJson<RawClient[]>('/oauth/clients')
  return (Array.isArray(list) ? list : []).filter(isAppClient).map(normalizeClient)
}

export async function createClient(input: { name: string; redirect: string }): Promise<OAuthClient> {
  return normalizeClient(await postJson<RawClient>('/oauth/clients', { ...input, confidential: true }))
}

export async function updateClient(input: { id: string; name: string; redirect: string }): Promise<OAuthClient> {
  return normalizeClient(
    await putJson<RawClient>(`/oauth/clients/${encodeURIComponent(input.id)}`, {
      name: input.name,
      redirect: input.redirect,
    }),
  )
}

export function deleteClient(id: string): Promise<unknown> {
  return deleteJson(`/oauth/clients/${encodeURIComponent(id)}`)
}

export function fetchScopes(): Promise<OAuthScope[]> {
  return getJson<OAuthScope[]>('/oauth/scopes')
}

export function fetchTokens(): Promise<PersonalAccessToken[]> {
  return getJson<PersonalAccessToken[]>('/oauth/personal-access-tokens')
}

export function createToken(input: {
  name: string
  scopes: string[]
}): Promise<{ accessToken: string; token: PersonalAccessToken }> {
  return postJson('/oauth/personal-access-tokens', input)
}

export function renewToken(
  id: string,
): Promise<{ accessToken: string; token: PersonalAccessToken; renewedTokenId: string }> {
  return postJson(`/oauth/personal-access-tokens/${encodeURIComponent(id)}/renew`)
}

export function revokeToken(id: string): Promise<unknown> {
  return deleteJson(`/oauth/personal-access-tokens/${encodeURIComponent(id)}`)
}
