import type { Account, Circle } from '@/types/pixelfed'
import { formatCount } from '@/utils/format'

export type SeenCircles = Record<string, string>

type CircleSummary = Pick<Circle, 'is_owner' | 'owner' | 'members_count'>

function time(value: string | null | undefined): number {
  const parsed = value ? Date.parse(value) : Number.NaN
  return Number.isNaN(parsed) ? 0 : parsed
}

export function peopleLabel(count: number): string {
  return count === 1 ? '1 person' : `${formatCount(count)} people`
}

export function ownerName(circle: Pick<Circle, 'owner'>): string {
  return circle.owner?.username || 'Someone'
}

export function circleSubtitle(circle: CircleSummary, short = false): string {
  const who = circle.is_owner ? 'Yours' : ownerName(circle)
  return `${who} · ${short ? formatCount(circle.members_count) : peopleLabel(circle.members_count)}`
}

export function circleAbout(circle: CircleSummary): string {
  const count = circle.members_count
  if (circle.is_owner) {
    return count === 0
      ? "Nobody's in this circle yet. Add people to share with them."
      : `${peopleLabel(count)} in this circle. They see what you share with it, and only they can like and comment.`
  }
  return `You're one of ${peopleLabel(count)} in this circle. Only the circle can like and comment on its posts.`
}

export function hasNewPosts(circle: Pick<Circle, 'id' | 'is_owner' | 'muted' | 'last_status_at'>, seen: SeenCircles) {
  if (circle.is_owner || circle.muted || !circle.last_status_at) {
    return false
  }
  const last = time(circle.last_status_at)
  return !seen[circle.id] || last > time(seen[circle.id])
}

export function sortCircles(circles: Circle[]): Circle[] {
  return circles.toSorted(
    (a, b) =>
      Number(a.muted) - Number(b.muted) ||
      time(b.last_status_at) - time(a.last_status_at) ||
      time(b.created_at) - time(a.created_at),
  )
}

export function mergeCircles(own: Circle[], joined: Circle[]): Circle[] {
  const byId = new Map<string, Circle>()
  for (const circle of [...own, ...joined]) {
    byId.set(circle.id, circle)
  }
  return sortCircles([...byId.values()])
}

export function pickCircle(circles: Circle[], stored: string | null): Circle | null {
  return circles.find((circle) => circle.id === stored) ?? circles[0] ?? null
}

export function audienceHint(audience: 'members' | 'everyone', count: number, domain: string): string {
  if (audience === 'everyone') {
    return `Anyone on ${domain} can see it. Only the circle can like and comment.`
  }
  return count === 0
    ? "Nobody's in it yet, so only you will see it."
    : `Sent privately to the ${peopleLabel(count)} in it.`
}

export function candidateNote(account: Pick<Account, 'acct'>, eligible?: boolean, followsYou?: boolean): string {
  if (eligible === false) {
    return account.acct.includes('@') ? "Their server doesn't support circles" : "Can't be added"
  }
  return followsYou === false ? "Doesn't follow you" : ''
}
