import { describe, expect, it } from 'vitest'
import {
  badgeLabel,
  formatBadge,
  formatBytes,
  formatLongDate,
  formatMonthYear,
  formatShortCount,
  pluralize,
  timeAgo,
} from '@/utils/format'

describe('timeAgo', () => {
  const now = Date.UTC(2025, 0, 1, 12, 0, 0)

  it('returns an empty string for missing or invalid input', () => {
    expect(timeAgo(null)).toBe('')
    expect(timeAgo(undefined)).toBe('')
    expect(timeAgo('not a date')).toBe('')
  })

  it('treats anything under 45 seconds as now', () => {
    expect(timeAgo(now - 10_000, 'long', now)).toBe('just now')
    expect(timeAgo(now - 10_000, 'short', now)).toBe('now')
  })

  it('does not go negative for future dates', () => {
    expect(timeAgo(now + 60_000, 'short', now)).toBe('now')
  })

  it('picks the right unit and pluralizes', () => {
    expect(timeAgo(now - 60_000, 'long', now)).toBe('1 minute ago')
    expect(timeAgo(now - 5 * 60_000, 'long', now)).toBe('5 minutes ago')
    expect(timeAgo(now - 3 * 3600_000, 'short', now)).toBe('3h')
    expect(timeAgo(now - 2 * 86400_000, 'long', now)).toBe('2 days ago')
    expect(timeAgo(now - 2 * 604800_000, 'short', now)).toBe('2w')
    expect(timeAgo(now - 400 * 86400_000, 'long', now)).toBe('1 year ago')
  })

  it('accepts Date objects and ISO strings', () => {
    expect(timeAgo(new Date(now - 3600_000), 'short', now)).toBe('1h')
    expect(timeAgo(new Date(now - 3600_000).toISOString(), 'short', now)).toBe('1h')
  })
})

describe('badges', () => {
  it('caps the badge at 99+', () => {
    expect(formatBadge(5)).toBe('5')
    expect(formatBadge(99)).toBe('99')
    expect(formatBadge(100)).toBe('99+')
  })

  it('only appends the unread count when there is one', () => {
    expect(badgeLabel('Inbox', 0)).toBe('Inbox')
    expect(badgeLabel('Inbox', 120)).toBe('Inbox, 99+ unread')
  })
})

describe('pluralize', () => {
  it('uses the singular only for exactly one', () => {
    expect(pluralize(1, 'follower', 'followers')).toBe('1 follower')
    expect(pluralize(0, 'follower', 'followers')).toBe('0 followers')
    expect(pluralize(2, 'follower', 'followers')).toBe('2 followers')
  })
})

describe('formatBytes', () => {
  it('formats across units', () => {
    expect(formatBytes(null)).toBe('0 B')
    expect(formatBytes(-5)).toBe('0 B')
    expect(formatBytes(512)).toBe('512 B')
    expect(formatBytes(1536)).toBe('1.5 KB')
    expect(formatBytes(10 * 1024)).toBe('10 KB')
    expect(formatBytes(5 * 1024 ** 2)).toBe('5.0 MB')
  })

  it('moves to the next unit when rounding reaches 1024', () => {
    expect(formatBytes(1024 ** 2 - 1)).toBe('1.0 MB')
    expect(formatBytes(1024 ** 3 - 1)).toBe('1.0 GB')
  })

  it('stops at terabytes', () => {
    expect(formatBytes(2048 * 1024 ** 4)).toBe('2048 TB')
  })
})

describe('account dates', () => {
  it('formats month and year for join dates', () => {
    expect(formatMonthYear('2019-03-14T12:00:00Z')).toBe('March 2019')
    expect(formatMonthYear(null)).toBe('')
    expect(formatMonthYear('soon')).toBe('')
  })

  it('formats a long date for account details', () => {
    expect(formatLongDate('2019-03-14T12:00:00Z')).toBe('March 14, 2019')
    expect(formatLongDate(undefined)).toBe('')
  })
})

describe('formatShortCount', () => {
  it('keeps small counts whole', () => {
    expect(formatShortCount(0)).toBe('0')
    expect(formatShortCount(312)).toBe('312')
    expect(formatShortCount(null)).toBe('0')
  })

  it('compacts large counts without rounding up', () => {
    expect(formatShortCount(1204)).toBe('1.2K')
    expect(formatShortCount(12450)).toBe('12.4K')
    expect(formatShortCount(1999)).toBe('1.9K')
    expect(formatShortCount(999_999)).toBe('999.9K')
    expect(formatShortCount(1_250_000)).toBe('1.2M')
  })
})
