import { getJson } from '@/lib/http'

export type IntentName = 'Follow' | 'Like' | 'Announce' | 'Create' | 'Object'

export type IntentPage = 'follow' | 'like' | 'announce' | 'create'

/** A visitor's home server, found from their handle, and the intents it offers. */
export interface RemoteHome {
  handle: string
  domain: string
  avatar: string | null
  software: string | null
  intents: Partial<Record<IntentName, string>>
  subscribe: string | null
}

export type RemoteLookupError = 'invalid' | 'local' | 'not_found' | 'unreachable' | 'unsupported'

export function lookupRemoteHome(handle: string): Promise<RemoteHome> {
  return getJson<RemoteHome>(`/api/v1.2/public/activity-intents/lookup?handle=${encodeURIComponent(handle)}`, {
    skipAuthRedirect: true,
  })
}

export interface IntentObject {
  type: 'status' | 'account'
  id: string
}

export function resolveIntentObject(type: IntentPage, object: string): Promise<IntentObject> {
  const params = new URLSearchParams({ type, object })
  return getJson<IntentObject>(`/api/v1.2/activity-intents/resolve?${params.toString()}`)
}
