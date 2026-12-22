import { useQuery } from '@tanstack/vue-query'
import { isAxiosError } from 'axios'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import { fetchManagedChild, fetchParentalControls } from '@/api/settings'
import { i18n } from '@/i18n'
import type { ManagedChild } from '@/types/settings'

function notFound(error: unknown): boolean {
  return isAxiosError(error) && error.response?.status === 404
}

export function useParentalControls() {
  const query = useQuery({
    queryKey: keys.settings('parental-controls'),
    queryFn: fetchParentalControls,
    retry: (count, error) => !notFound(error) && count < 2,
  })

  return {
    query,
    unavailable: computed(() => notFound(query.error.value)),
  }
}

export function useManagedChild(id: MaybeRefOrGetter<string>) {
  const query = useQuery({
    queryKey: computed(() => [...keys.settings('parental-controls'), 'child', toValue(id)] as const),
    queryFn: () => fetchManagedChild(toValue(id)),
    retry: (count, error) => !notFound(error) && count < 2,
  })

  return {
    query,
    missing: computed(() => notFound(query.error.value)),
  }
}

export function childTitle(child: ManagedChild): string {
  return child.account ? `@${child.account.username}` : child.email
}

export function childStatus(child: ManagedChild): string {
  if (child.status === 'active') {
    return i18n.global.t('webui.common.active')
  }
  if (child.status === 'joined') {
    return i18n.global.t('webui.settings.parental.status_joined')
  }
  return i18n.global.t('webui.settings.parental.status_invited')
}
