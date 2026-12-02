import { postJson } from '@/lib/http'
import { getPaginated, type Paginated } from '@/lib/pagination'
import type { AuthorizedApp } from '@/types/settings'

export type AppFilter = 'active' | 'revoked'

export function fetchAuthorizedApps(filter: AppFilter, pageUrl: string | null): Promise<Paginated<AuthorizedApp>> {
  return getPaginated<AuthorizedApp>(pageUrl ?? `/api/v1.1/accounts/apps-and-applications?filter=${filter}&limit=20`)
}

export function revokeAuthorizedApp(id: string, password: string): Promise<AuthorizedApp> {
  return postJson<AuthorizedApp>(`/api/v1.1/accounts/apps-and-applications/${encodeURIComponent(id)}/revoke`, {
    password,
  })
}
