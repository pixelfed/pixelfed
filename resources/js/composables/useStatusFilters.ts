import { toValue, type MaybeRefOrGetter } from 'vue'
import { useSession } from '@/composables/useSession'
import type { Status } from '@/types/pixelfed'
import type { FilterContext } from '@/types/settings'
import { filterVerdict, type FilterVerdict } from '@/utils/filters'

export function useStatusFilters(context: MaybeRefOrGetter<FilterContext | null>) {
  const { user } = useSession()

  const verdict = (status: Status): FilterVerdict | null =>
    filterVerdict(status, toValue(context), user.value?.id ? String(user.value.id) : null)

  const visible = (statuses: Status[]): Status[] => statuses.filter((status) => verdict(status)?.action !== 'hide')

  return { verdict, visible }
}
