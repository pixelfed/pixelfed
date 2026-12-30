import { appConfig } from '@/lib/config'
import type { Status } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'

export type LimitedVisibility = 'unlisted' | 'private' | 'local'

export const VISIBILITY: Record<LimitedVisibility, { icon: IconName; label: string }> = {
  unlisted: { icon: 'lock-open-outline', label: 'Unlisted' },
  private: { icon: 'lock-closed-outline', label: 'Followers only' },
  local: { icon: 'home-outline', label: `${appConfig.domain} only` },
}

export function limitedVisibility(status: Pick<Status, 'visibility' | 'local_only'>): LimitedVisibility | null {
  if (status.local_only) {
    return 'local'
  }
  return status.visibility === 'unlisted' || status.visibility === 'private' ? status.visibility : null
}

export function visibilityMeta(
  status: Pick<Status, 'visibility' | 'local_only'>,
): { icon: IconName; label: string } | null {
  const kind = limitedVisibility(status)
  return kind ? VISIBILITY[kind] : null
}
