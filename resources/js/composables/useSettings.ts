import { useInfiniteQuery, useMutation, useQuery, useQueryClient, type InfiniteData } from '@tanstack/vue-query'
import { computed, onBeforeUnmount, ref, toValue, watch, type MaybeRefOrGetter, type Ref } from 'vue'
import { keys } from '@/api/keys'
import { i18n } from '@/i18n'
import { getErrorMessage } from '@/lib/http'
import type { Paginated } from '@/lib/pagination'

export type SaveStatus = { label: string; tone: 'mute' | 'like' } | null

interface MutationState {
  status: Ref<string>
  error: Ref<unknown>
  submittedAt: Ref<number>
}

export function useSaveStatus(mutation: MutationState, fallback?: string) {
  const fresh = ref(false)
  let timer: ReturnType<typeof setTimeout> | undefined

  watch([mutation.status, mutation.submittedAt], ([status]) => {
    clearTimeout(timer)
    fresh.value = status === 'success'
    if (status === 'success') {
      timer = setTimeout(() => {
        fresh.value = false
      }, 2500)
    }
  })

  onBeforeUnmount(() => clearTimeout(timer))

  return computed<SaveStatus>(() => {
    if (mutation.status.value === 'pending') {
      return { label: i18n.global.t('webui.common.saving'), tone: 'mute' }
    }
    if (mutation.status.value === 'error') {
      return {
        label: getErrorMessage(mutation.error.value, fallback ?? i18n.global.t('webui.settings.status.not_saved')),
        tone: 'like',
      }
    }
    return fresh.value ? { label: i18n.global.t('webui.common.saved_status'), tone: 'mute' } : null
  })
}

export function useSettingsResource<T extends object, P extends object = Partial<T>>(options: {
  section: string
  fetch: () => Promise<T>
  update: (patch: P) => Promise<T>
  invalidateSession?: boolean
  onSaved?: (data: T) => void
}) {
  const queryClient = useQueryClient()
  const queryKey = keys.settings(options.section)

  const query = useQuery({
    queryKey,
    queryFn: options.fetch,
    staleTime: 60_000,
  })

  const mutation = useMutation({
    mutationFn: options.update,
    onMutate: async (patch: P) => {
      await queryClient.cancelQueries({ queryKey })
      const previous = queryClient.getQueryData<T>(queryKey)
      if (previous) {
        queryClient.setQueryData<T>(queryKey, { ...previous, ...patch })
      }
      return { previous }
    },
    onError: (_error, _patch, context) => {
      if (context?.previous) {
        queryClient.setQueryData<T>(queryKey, context.previous)
      }
    },
    onSuccess: (data) => {
      queryClient.setQueryData<T>(queryKey, data)
      if (options.invalidateSession) {
        queryClient.invalidateQueries({ queryKey: keys.session() })
      }
      options.onSaved?.(data)
    },
  })

  const status = useSaveStatus(mutation)

  return {
    query,
    data: computed(() => query.data.value),
    save: (patch: P) => mutation.mutate(patch),
    mutation,
    status,
  }
}

export function useSettingsList<T>(
  queryKey: MaybeRefOrGetter<readonly unknown[]>,
  fetchPage: (pageUrl: string | null) => Promise<Paginated<T>>,
  nextPage: (page: Paginated<T>) => string | null = (page) => page.next,
) {
  const queryClient = useQueryClient()

  const query = useInfiniteQuery({
    queryKey: computed(() => toValue(queryKey)),
    queryFn: ({ pageParam }) => fetchPage(pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => nextPage(lastPage),
    staleTime: 30_000,
  })

  const items = computed(() => query.data.value?.pages.flatMap((page) => page.data) ?? [])

  function removeWhere(predicate: (item: T) => boolean) {
    queryClient.setQueryData<InfiniteData<Paginated<T>, string | null>>(toValue(queryKey), (data) =>
      data
        ? {
            ...data,
            pages: data.pages.map((page) => ({ ...page, data: page.data.filter((item) => !predicate(item)) })),
          }
        : data,
    )
  }

  return {
    query,
    items,
    removeWhere,
  }
}
