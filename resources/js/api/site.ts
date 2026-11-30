import { getJson } from '@/lib/http'
import type { SitePage, SitePageKey } from '@/types/pixelfed'

export function fetchSitePage(page: SitePageKey): Promise<SitePage> {
  return getJson<SitePage>(`/api/v1.2/site/pages/${page}`, { skipAuthRedirect: true })
}
