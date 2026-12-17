import { shallowRef } from 'vue'
import { appConfig } from '@/lib/config'
import type { Account, Status } from '@/types/pixelfed'

export type RemoteKind = 'follow' | 'like' | 'share' | 'reply'

export type RemoteRequest =
  | { kind: 'follow'; account: Account }
  | { kind: Exclude<RemoteKind, 'follow'>; status: Status }

export const remoteRequest = shallowRef<RemoteRequest | null>(null)

export function openRemoteInteraction(request: RemoteRequest): boolean {
  if (!appConfig.guest || !appConfig.intents) {
    return false
  }
  remoteRequest.value = request
  return true
}

export function closeRemoteInteraction(): void {
  remoteRequest.value = null
}
