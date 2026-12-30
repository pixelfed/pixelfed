import type { Status, StatusFilterResult } from '@/types/pixelfed'
import type { FilterAction, FilterContext } from '@/types/settings'

export interface FilterVerdict {
  action: FilterAction
  title: string
  keywords: string[]
}

// The server matches keywords and attaches `filtered` to the posts it
// returns. Here we only decide if those matches apply to the feed being
// shown and which action wins: hide over warn, and blur only when every
// matching filter blurs. Your own posts are never filtered.
export function filterVerdict(
  status: Status,
  context: FilterContext | null,
  viewerId: string | null = null,
  now: number = Date.now(),
): FilterVerdict | null {
  if (!context || (viewerId && String(status.account?.id) === viewerId)) {
    return null
  }

  const target = status.reblog ?? status
  const results: StatusFilterResult[] = target.filtered?.length ? target.filtered : (status.filtered ?? [])

  const active = results.filter(({ filter }) => {
    if (!filter.context?.includes(context)) {
      return false
    }
    return !filter.expires_at || Date.parse(filter.expires_at) > now
  })

  if (!active.length) {
    return null
  }

  const actions = active.map(({ filter }) => filter.filter_action)
  const action: FilterAction = actions.includes('hide')
    ? 'hide'
    : actions.every((value) => value === 'blur')
      ? 'blur'
      : 'warn'

  return {
    action,
    title: [...new Set(active.map(({ filter }) => filter.title))].join(', '),
    keywords: [...new Set(active.flatMap((result) => result.keyword_matches ?? []))],
  }
}
