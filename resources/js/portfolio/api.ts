import type { PortfolioPost, PortfolioPostDetail } from './types'

export class PortfolioRequestError extends Error {
  constructor(public status: number) {
    super(`Request failed with status ${status}`)
  }
}

async function getJson<T>(url: string): Promise<T> {
  const res = await fetch(url, {
    headers: { Accept: 'application/json' },
    credentials: 'same-origin',
  })
  if (!res.ok) {
    throw new PortfolioRequestError(res.status)
  }
  return (await res.json()) as T
}

function query(params: Record<string, string | null | undefined>): string {
  const search = new URLSearchParams()
  for (const [key, value] of Object.entries(params)) {
    if (value) {
      search.set(key, value)
    }
  }
  const text = search.toString()
  return text ? `?${text}` : ''
}

export function fetchPortfolioPosts(
  username: string,
  gallery: string | null,
  cursor: string | null,
): Promise<{ data: PortfolioPost[]; meta: { next_cursor: string | null } }> {
  return getJson(`/api/v1.2/portfolio/${encodeURIComponent(username)}/posts${query({ gallery, cursor })}`)
}

export function fetchPortfolioPost(username: string, id: string, gallery: string | null): Promise<PortfolioPostDetail> {
  return getJson(`/api/v1.2/portfolio/${encodeURIComponent(username)}/posts/${id}${query({ gallery })}`)
}
