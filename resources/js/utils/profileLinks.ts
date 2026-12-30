import type { ProfileLink } from '@/types/pixelfed'

export function primaryLink(links: ProfileLink[]): ProfileLink | null {
  return (
    links.find((link) => link.kind === 'website' && link.url) ??
    links.find((link) => link.url && link.verified_at) ??
    links.find((link) => link.url) ??
    null
  )
}

export function linkRel(local: boolean): string {
  return local ? 'me noopener nofollow' : 'noopener nofollow'
}
