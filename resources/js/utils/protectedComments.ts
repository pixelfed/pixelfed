import type { CanComment, CommentSettings } from '@/api/protectedComments'
import type { CommentState } from '@/types/pixelfed'
import { formatCount } from '@/utils/format'

export function commentStateLabel(state: CommentState | null | undefined, owner: string): string {
  switch (state) {
    case 'pending':
      return `Waiting for ${owner} · only you can see this`
    case 'declined':
      return `${owner} didn't let this in · only you can see this`
    case 'removed':
      return `Removed by ${owner} · only you can see this`
    default:
      return ''
  }
}

export function composerNote(canComment: CanComment | null | undefined, owner: string): string {
  return canComment === 'ask' ? `${owner} approves comments here.` : ''
}

export function closedReason(
  settings: Pick<CommentSettings, 'locked' | 'policy'> | null | undefined,
  owner: string,
): string {
  if (!settings) {
    return ''
  }
  if (settings.locked) {
    return 'Comments are locked.'
  }
  if (settings.policy === 'mentioned') {
    return `Only people ${owner} mentions can comment.`
  }
  if (settings.policy === 'circle') {
    return `Only people in ${owner}'s circle can comment.`
  }
  return "You can't comment on this post."
}

export function waitingLabel(count: number): string {
  return count === 1 ? '1 comment waiting for you' : `${formatCount(count)} comments waiting for you`
}
