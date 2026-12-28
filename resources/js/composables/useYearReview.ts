import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import {
  buildYearReview,
  fetchYearReview,
  fetchYearReviews,
  hideYearReviewPhoto,
  unhideYearReviewPhoto,
} from '@/api/yearReviews'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import type { YearReview, YearReviewState } from '@/types/yearReview'

const POLL_MS = 1200
const HIDDEN_KEY = 'pf:every-color-hidden'

export const EVERY_COLOR_TAG = 'pixelfedeverycolor'

export function isBuilding(state: YearReviewState | undefined): boolean {
  return state === 'queued' || state === 'building'
}

function timezone(): string | null {
  try {
    return Intl.DateTimeFormat().resolvedOptions().timeZone || null
  } catch {
    return null
  }
}

export function useYearReviewConfig() {
  const { config, isLoading } = useSiteConfig()
  const enabled = computed(() => config.value?.features?.year_review?.enabled === true)
  const openYear = computed(() => (enabled.value ? (config.value?.features?.year_review?.year ?? null) : null))

  return { enabled, openYear, isLoading }
}

export function useYearReviews(enabled: MaybeRefOrGetter<boolean> = true) {
  const query = useQuery({
    queryKey: keys.yearReviews(),
    queryFn: fetchYearReviews,
    staleTime: 5 * 60_000,
    enabled: () => toValue(enabled),
  })

  return { query, years: computed(() => query.data.value ?? []) }
}

export function useYearReview(year: MaybeRefOrGetter<number | null>) {
  const queryClient = useQueryClient()
  const current = computed(() => toValue(year) ?? 0)

  const query = useQuery({
    queryKey: computed(() => keys.yearReview(current.value)),
    queryFn: () => fetchYearReview(current.value),
    enabled: () => current.value > 0,
    staleTime: 0,
    refetchInterval: (active) => (isBuilding(active.state.data?.state) ? POLL_MS : false),
  })

  function save(review: YearReview) {
    queryClient.setQueryData(keys.yearReview(review.year), review)
  }

  const build = useMutation({
    mutationFn: () => buildYearReview(current.value, timezone()),
    onSuccess: (review) => {
      save(review)
      void queryClient.invalidateQueries({ queryKey: keys.yearReviews() })
    },
  })

  const hide = useMutation({
    mutationFn: (id: string) => hideYearReviewPhoto(current.value, id),
    onSuccess: save,
  })

  const unhide = useMutation({
    mutationFn: (id: string) => unhideYearReviewPhoto(current.value, id),
    onSuccess: save,
  })

  return { query, build, hide, unhide }
}

function readHidden(): string[] {
  try {
    const value: unknown = JSON.parse(localStorage.getItem(HIDDEN_KEY) ?? '[]')
    return Array.isArray(value) ? value.filter((item): item is string => typeof item === 'string') : []
  } catch {
    return []
  }
}

const hidden = ref(readHidden())

export function useYearReviewInvite() {
  const { user } = useSession()
  const { openYear } = useYearReviewConfig()
  const key = computed(() => (user.value && openYear.value ? `${user.value.id}:${openYear.value}` : null))
  const wanted = computed(() => key.value !== null && !hidden.value.includes(key.value))
  const { query, years } = useYearReviews(wanted)

  const visible = computed(
    () =>
      wanted.value &&
      query.isSuccess.value &&
      !years.value.some((item) => item.year === openYear.value && item.state !== 'none'),
  )

  function dismiss() {
    if (!key.value) {
      return
    }
    hidden.value = [...hidden.value, key.value].slice(-20)
    try {
      localStorage.setItem(HIDDEN_KEY, JSON.stringify(hidden.value))
    } catch {}
  }

  return { year: openYear, visible, dismiss }
}
