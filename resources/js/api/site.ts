import { getJson } from '@/lib/http'
import type { CursorPage, NewsroomPost, SitePage, SitePageKey } from '@/types/pixelfed'

export function fetchSitePage(page: SitePageKey): Promise<SitePage> {
  return getJson<SitePage>(`/api/v1.2/site/pages/${page}`, { skipAuthRedirect: true })
}

export function fetchNewsroom(cursor: string | null): Promise<CursorPage<NewsroomPost>> {
  const params = new URLSearchParams({ limit: '12' })
  if (cursor) {
    params.set('cursor', cursor)
  }
  return getJson<CursorPage<NewsroomPost>>(`/api/v1.2/newsroom?${params.toString()}`, { skipAuthRedirect: true })
}

export function fetchNewsroomPost(year: string, month: string, slug: string): Promise<NewsroomPost> {
  return getJson<NewsroomPost>(`/api/v1.2/newsroom/${year}/${month}/${encodeURIComponent(slug)}`, {
    skipAuthRedirect: true,
  })
}
