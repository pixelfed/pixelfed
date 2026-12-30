import type { CanComment, CommentSettings } from '@/api/protectedComments'
import type { CommentState } from '@/types/pixelfed'
import { formatCount, timeAgo } from '@/utils/format'
import type { IconName } from '@/utils/ionicons'

export interface CommentStateInfo {
  word: string
  icon: IconName
  title: string
  sentence: string
  summary: string
  note: string
}

function upperFirst(text: string): string {
  return text.charAt(0).toUpperCase() + text.slice(1)
}

function lead(owner: string | null): string {
  return owner ?? 'The author'
}

export function commentState(
  state: CommentState | null | undefined,
  owner: string | null,
  at: string | null = null,
  now: number = Date.now(),
): CommentStateInfo | null {
  const name = owner ?? 'the author'
  const when = at ? timeAgo(at, 'long', now) : ''
  const seen = (tail: string) =>
    upperFirst(when ? `${when} · only you can see it${tail}` : `only you can see it${tail}`)

  switch (state) {
    case 'pending':
      return {
        word: 'Waiting',
        icon: 'hourglass-outline',
        title: "Hasn't let your comment in yet",
        sentence: `${lead(owner)} hasn't let your comment in yet`,
        summary: `Waiting for ${name}. Only you can see this.`,
        note: 'Only you can see it until then',
      }
    case 'declined':
      return {
        word: 'Not let in',
        icon: 'ban-outline',
        title: "Didn't let your comment in",
        sentence: `${lead(owner)} didn't let your comment in`,
        summary: `Not let in by ${name}. Only you can see this.`,
        note: seen(''),
      }
    case 'removed':
      return {
        word: 'Removed',
        icon: 'eye-off-outline',
        title: 'Removed your comment',
        sentence: `${lead(owner)} removed your comment`,
        summary: `Removed by ${name}. Only you can see this.`,
        note: seen(' now'),
      }
    default:
      return null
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
