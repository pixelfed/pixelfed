import type { GroupPoll, GroupPollDraft, GroupPollVoters } from '@/types/groups'
import type { IconName } from '@/utils/ionicons'

export const POLL_MIN_OPTIONS = 2
export const POLL_MAX_OPTIONS = 6
export const POLL_OPTION_MAX = 50

export const POLL_LENGTHS: { value: number; label: string }[] = [
  { value: 3600, label: '1 hour' },
  { value: 21600, label: '6 hours' },
  { value: 43200, label: '12 hours' },
  { value: 86400, label: '1 day' },
  { value: 259200, label: '3 days' },
  { value: 604800, label: '7 days' },
]

export const POLL_VOTERS: { value: GroupPollVoters; label: string; icon: IconName; hint: string }[] = [
  { value: 'private', label: 'Private', icon: 'lock-closed-outline', hint: 'Nobody sees who voted, just the counts.' },
  { value: 'author', label: 'Only me', icon: 'person-outline', hint: 'Only you see who voted for what.' },
  { value: 'public', label: 'Public', icon: 'eye-outline', hint: 'Everyone in the group sees who voted for what.' },
]

export function emptyPoll(): GroupPollDraft {
  return { options: ['', ''], multiple: false, expiresIn: 86400, voters: 'private' }
}

/**
 * What's stopping a poll from posting, or an empty string when it's ready.
 */
export function pollProblem(question: string, poll: GroupPollDraft): string {
  if (!question.trim()) {
    return 'Ask a question.'
  }
  const options = poll.options.map((option) => option.trim())
  if (options.some((option) => !option)) {
    return 'Fill in every answer or remove the empty one.'
  }
  if (options.length < POLL_MIN_OPTIONS || options.length > POLL_MAX_OPTIONS) {
    return 'A poll needs 2 to 6 answers.'
  }
  if (new Set(options.map((option) => option.toLowerCase())).size !== options.length) {
    return 'Each answer needs to be different.'
  }
  return ''
}

/**
 * Each answer's share of the vote, as whole percents. A many answer poll
 * counts against the people who voted, like Mastodon.
 */
export function pollShares(poll: GroupPoll): number[] {
  const base = poll.multiple ? poll.voters_count : poll.votes_count
  return poll.options.map((option) => (base > 0 ? Math.round((option.votes_count * 100) / base) : 0))
}

export function pollTimeLeft(poll: GroupPoll, now = Date.now()): string {
  if (!poll.expires_at) {
    return ''
  }
  const seconds = Math.floor((new Date(poll.expires_at).getTime() - now) / 1000)
  if (seconds <= 0) {
    return ''
  }
  if (seconds < 3600) {
    const minutes = Math.max(1, Math.floor(seconds / 60))
    return `${minutes} ${minutes === 1 ? 'minute' : 'minutes'} left`
  }
  if (seconds < 86400) {
    const hours = Math.floor(seconds / 3600)
    return `${hours} ${hours === 1 ? 'hour' : 'hours'} left`
  }
  const days = Math.floor(seconds / 86400)
  return `${days} ${days === 1 ? 'day' : 'days'} left`
}
