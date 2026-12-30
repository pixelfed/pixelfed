import { reactive } from 'vue'
import { fetchPortfolioPost, fetchPortfolioPosts } from './api'
import type { PortfolioBootstrap, PortfolioPost, PortfolioPostDetail } from './types'

export interface FeedState {
  posts: PortfolioPost[]
  cursor: string | null
  loaded: boolean
  loading: boolean
  done: boolean
  failed: boolean
}

const boot = ((window as unknown as { __PORTFOLIO__?: PortfolioBootstrap }).__PORTFOLIO__ ?? {
  base: '/',
  missing: true,
}) as PortfolioBootstrap

export const store = reactive({
  boot,
  feeds: {} as Record<string, FeedState>,
  details: {} as Record<string, PortfolioPostDetail | null>,
})

function key(gallery: string | null): string {
  return gallery ?? 'all'
}

function detailKey(id: string, gallery: string | null): string {
  return `${gallery ?? ''}:${id}`
}

export function feedState(gallery: string | null): FeedState {
  const name = key(gallery)
  if (!store.feeds[name]) {
    store.feeds[name] = { posts: [], cursor: null, loaded: false, loading: false, done: false, failed: false }
  }
  return store.feeds[name]
}

if (boot.feed) {
  const state = feedState(boot.feed.gallery)
  state.posts = boot.feed.data
  state.cursor = boot.feed.next_cursor
  state.loaded = true
  state.done = !boot.feed.next_cursor
}

if (boot.post) {
  store.details[detailKey(boot.post.post.id, boot.post.gallery)] = boot.post
}

export async function loadMore(gallery: string | null): Promise<void> {
  const state = feedState(gallery)
  if (state.loading || (state.loaded && state.done) || !boot.account) {
    return
  }
  state.loading = true
  state.failed = false
  try {
    const page = await fetchPortfolioPosts(boot.account.username, gallery, state.loaded ? state.cursor : null)
    const seen = new Set(state.posts.map((post) => post.id))
    state.posts = state.loaded ? [...state.posts, ...page.data.filter((post) => !seen.has(post.id))] : page.data
    state.cursor = page.meta.next_cursor
    state.done = !page.meta.next_cursor
    state.loaded = true
  } catch {
    state.failed = true
    state.done = true
  } finally {
    state.loading = false
  }
}

export function cachedDetail(id: string, gallery: string | null): PortfolioPostDetail | null | undefined {
  return store.details[detailKey(id, gallery)]
}

export async function loadDetail(id: string, gallery: string | null): Promise<PortfolioPostDetail | null> {
  const name = detailKey(id, gallery)
  if (store.details[name] !== undefined) {
    return store.details[name]
  }
  try {
    store.details[name] = await fetchPortfolioPost(boot.account.username, id, gallery)
  } catch {
    store.details[name] = null
  }
  return store.details[name]
}
