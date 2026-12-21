import { i18n } from '@/i18n'
import type { Translate } from '@/i18n/translate'
import { appConfig } from '@/lib/config'
import type { Status } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'

export type LimitedVisibility = 'unlisted' | 'private' | 'local'

const ICONS: Record<LimitedVisibility, IconName> = {
  unlisted: 'lock-open-outline',
  private: 'lock-closed-outline',
  local: 'home-outline',
}

export function visibilityInfo(
  kind: LimitedVisibility,
  t: Translate = i18n.global.t,
): { icon: IconName; label: string } {
  const label =
    kind === 'local'
      ? t('webui.components.visibility.local_only', { domain: appConfig.domain })
      : kind === 'private'
        ? t('webui.components.visibility.followers_only')
        : t('webui.components.visibility.unlisted')
  return { icon: ICONS[kind], label }
}

export function limitedVisibility(status: Pick<Status, 'visibility' | 'local_only'>): LimitedVisibility | null {
  if (status.local_only) {
    return 'local'
  }
  return status.visibility === 'unlisted' || status.visibility === 'private' ? status.visibility : null
}

export function visibilityMeta(
  status: Pick<Status, 'visibility' | 'local_only'>,
  t: Translate = i18n.global.t,
): { icon: IconName; label: string } | null {
  const kind = limitedVisibility(status)
  return kind ? visibilityInfo(kind, t) : null
}
