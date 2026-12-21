import { i18n } from '@/i18n'
import type { Translate } from '@/i18n/translate'
import type { GroupPoll, GroupPollDraft, GroupPollVoters } from '@/types/groups'
import type { IconName } from '@/utils/ionicons'

export const POLL_MIN_OPTIONS = 2
export const POLL_MAX_OPTIONS = 6
export const POLL_OPTION_MAX = 50

const PREFIX = 'webui.groups.group_polls.'
export const POLL_LENGTHS: { value: number; label: string; count: number }[] = [
  { value: 3600, label: `${PREFIX}hour_count`, count: 1 },
  { value: 21600, label: `${PREFIX}hour_count`, count: 6 },
  { value: 43200, label: `${PREFIX}hour_count`, count: 12 },
  { value: 86400, label: `${PREFIX}day_count`, count: 1 },
  { value: 259200, label: `${PREFIX}day_count`, count: 3 },
  { value: 604800, label: `${PREFIX}day_count`, count: 7 },
]

export const POLL_VOTERS: { value: GroupPollVoters; label: string; icon: IconName; hint: string }[] = [
  {
    value: 'private',
    label: 'webui.common.private',
    icon: 'lock-closed-outline',
    hint: `${PREFIX}voters_private_hint`,
  },
  { value: 'author', label: `${PREFIX}voters_author`, icon: 'person-outline', hint: `${PREFIX}voters_author_hint` },
  { value: 'public', label: 'webui.common.public', icon: 'eye-outline', hint: `${PREFIX}voters_public_hint` },
]

export function emptyPoll(): GroupPollDraft {
  return { options: ['', ''], multiple: false, expiresIn: 86400, voters: 'private' }
}

/**
 * What's stopping a poll from posting, or an empty string when it's ready.
 */
export function pollProblem(question: string, poll: GroupPollDraft, t: Translate = i18n.global.t): string {
  if (!question.trim()) {
    return t(`${PREFIX}problem_question`)
  }
  const options = poll.options.map((option) => option.trim())
  if (options.some((option) => !option)) {
    return t(`${PREFIX}problem_empty`)
  }
  if (options.length < POLL_MIN_OPTIONS || options.length > POLL_MAX_OPTIONS) {
    return t(`${PREFIX}problem_count`)
  }
  if (new Set(options.map((option) => option.toLowerCase())).size !== options.length) {
    return t(`${PREFIX}problem_duplicate`)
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

export function pollTimeLeft(poll: GroupPoll, now = Date.now(), t: Translate = i18n.global.t): string {
  if (!poll.expires_at) {
    return ''
  }
  const seconds = Math.floor((new Date(poll.expires_at).getTime() - now) / 1000)
  if (seconds <= 0) {
    return ''
  }
  if (seconds < 3600) {
    const minutes = Math.max(1, Math.floor(seconds / 60))
    return t(`${PREFIX}minutes_left`, { count: minutes }, minutes)
  }
  if (seconds < 86400) {
    const hours = Math.floor(seconds / 3600)
    return t(`${PREFIX}hours_left`, { count: hours }, hours)
  }
  const days = Math.floor(seconds / 86400)
  return t(`${PREFIX}days_left`, { count: days }, days)
}
