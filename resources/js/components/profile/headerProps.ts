import type { ProfilePage, Relationship, Status } from '@/types/pixelfed'

export interface HeaderProps {
  profile: ProfilePage
  relationship?: Relationship | null
  isSelf?: boolean
  wide?: boolean
  statuses?: Status[]
}
