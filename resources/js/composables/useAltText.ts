import { useInfiniteQuery, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { fetchAltTextSquares, fetchAltTextSummary, fetchMissingAltText, saveAltText } from '@/api/altText'
import { keys } from '@/api/keys'
import { motionReduced } from '@/composables/useMotion'
import { patchStatus } from '@/composables/useStatusActions'
import { getErrorMessage, getErrorStatus } from '@/lib/http'
import type { AltTextCounts, AltTextLayout, AltTextPhoto, AltTextSquares } from '@/types/altText'
import { missingShare, squareOf } from '@/utils/altText'

const LAYOUT_KEY = 'pf:alt-text-layout'
const LAYOUTS: AltTextLayout[] = ['list', 'split', 'focus']
const PER_PAGE = 5
const ROLL_MS = 500

function readLayout(): AltTextLayout {
  try {
    const stored = localStorage.getItem(LAYOUT_KEY)
    return LAYOUTS.find((name) => name === stored) ?? 'list'
  } catch {
    return 'list'
  }
}

const layout = ref<AltTextLayout>(readLayout())
const drafts = reactive<Record<string, string>>({})

watch(layout, (value) => {
  try {
    localStorage.setItem(LAYOUT_KEY, value)
  } catch {}
})

export function useAltTextLayout() {
  return layout
}

export function useAltTextSummary() {
  return useQuery({
    queryKey: keys.altTextSummary(),
    queryFn: fetchAltTextSummary,
    staleTime: 60_000,
  })
}

export function useAltTextSquares(photo: () => AltTextPhoto | null) {
  const query = useQuery({
    queryKey: keys.altTextSquares(),
    queryFn: fetchAltTextSquares,
    staleTime: Infinity,
    gcTime: 0,
    refetchOnWindowFocus: false,
  })
  const squares = computed(() => query.data.value?.squares ?? [])

  return {
    squares,
    per: computed(() => query.data.value?.per ?? 1),
    current: computed(() => {
      const item = photo()
      return item ? squareOf(squares.value, item) : -1
    }),
  }
}

export function useMissingShare(counts: AltTextCounts) {
  const share = computed(() => missingShare(counts.missing, counts.total))
  const shown = ref(share.value)
  let frame = 0

  watch(share, (to) => {
    cancelAnimationFrame(frame)
    const from = shown.value
    if (from === 0 || motionReduced()) {
      shown.value = to
      return
    }
    const start = performance.now()
    const step = (now: number) => {
      const progress = Math.min(1, (now - start) / ROLL_MS)
      shown.value = progress < 1 ? from + (to - from) * (1 - (1 - progress) ** 3) : to
      if (progress < 1) {
        frame = requestAnimationFrame(step)
      }
    }
    frame = requestAnimationFrame(step)
  })

  onBeforeUnmount(() => cancelAnimationFrame(frame))

  return { share, shown }
}

export function useAltTextQueue() {
  const { t } = useI18n()
  const queryClient = useQueryClient()

  const counts = reactive<AltTextCounts>({ total: 0, missing: 0 })
  const saved = reactive<Record<string, string>>({})
  const saving = reactive<Record<string, boolean>>({})
  const errors = reactive<Record<string, string>>({})
  const page = ref(0)
  const currentId = ref<string | null>(null)
  const started = ref(0)

  const query = useInfiniteQuery({
    queryKey: keys.altTextMissing(),
    queryFn: ({ pageParam }) => fetchMissingAltText(pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (last) => last.meta.next_cursor,
    staleTime: Infinity,
    gcTime: 0,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })

  const loaded = computed(() => query.data.value?.pages.map((item) => item.data) ?? [])
  const photos = computed(() => loaded.value[page.value] ?? [])
  const pages = computed(() =>
    Math.max(1, loaded.value.length + (query.hasNextPage.value ? 1 : 0), Math.ceil(started.value / PER_PAGE)),
  )
  const current = computed(
    () =>
      photos.value.find((photo) => photo.id === currentId.value) ??
      photos.value.find((photo) => !isSaved(photo)) ??
      photos.value[0] ??
      null,
  )
  const cleared = computed(() => photos.value.length > 0 && photos.value.every(isSaved))

  watch(
    () => query.data.value?.pages[0]?.meta,
    (meta) => {
      if (meta && started.value === 0) {
        started.value = meta.missing
        setCounts(meta)
      }
    },
    { immediate: true },
  )

  watch(
    [page, () => loaded.value.length],
    () => {
      if (loaded.value.length > 0 && page.value >= loaded.value.length - 1 && query.hasNextPage.value) {
        void query.fetchNextPage()
      }
    },
    { immediate: true },
  )

  function setCounts({ total, missing }: AltTextCounts) {
    counts.total = total
    counts.missing = missing
    queryClient.setQueryData<AltTextCounts>(keys.altTextSummary(), { total, missing })
  }

  function isSaved(photo: AltTextPhoto): boolean {
    return photo.id in saved
  }

  function textOf(photo: AltTextPhoto): string {
    return drafts[photo.id] ?? saved[photo.id] ?? ''
  }

  function type(photo: AltTextPhoto, value: string) {
    drafts[photo.id] = value
    delete errors[photo.id]
  }

  function canSave(photo: AltTextPhoto): boolean {
    const text = textOf(photo).trim()
    return text !== '' && text !== saved[photo.id] && !saving[photo.id]
  }

  function select(photo: AltTextPhoto) {
    currentId.value = photo.id
  }

  async function save(photo: AltTextPhoto): Promise<boolean> {
    if (!canSave(photo)) {
      return false
    }
    const first = !isSaved(photo)
    saving[photo.id] = true
    delete errors[photo.id]
    try {
      const result = await saveAltText(photo.id, textOf(photo).trim())
      saved[photo.id] = result.description
      delete drafts[photo.id]
      setCounts(result)
      if (first) {
        fillSquare(photo)
      }
      patchStatus(queryClient, photo.status_id, (status) => ({
        ...status,
        media_attachments: status.media_attachments?.map((item) =>
          item.id === photo.id ? { ...item, description: result.description } : item,
        ),
      }))
      return true
    } catch (error) {
      const status = getErrorStatus(error)
      const fallback = t('webui.alt_text.failed')
      errors[photo.id] = status !== null && status < 500 ? getErrorMessage(error, fallback) : fallback
      return false
    } finally {
      delete saving[photo.id]
    }
  }

  function fillSquare(photo: AltTextPhoto) {
    queryClient.setQueryData<AltTextSquares>(keys.altTextSquares(), (data) => {
      const index = data ? squareOf(data.squares, photo) : -1
      return data && index >= 0
        ? {
            ...data,
            squares: data.squares.map((square, position) =>
              position === index ? { ...square, missing: Math.max(0, square.missing - 1) } : square,
            ),
          }
        : data
    })
  }

  async function turn(to: number): Promise<void> {
    if (to < 0 || to >= pages.value) {
      return
    }
    if (to >= loaded.value.length && query.hasNextPage.value) {
      await query.fetchNextPage()
    }
    if (loaded.value[to]) {
      page.value = to
      currentId.value = null
    }
  }

  async function advance(from: AltTextPhoto): Promise<void> {
    if (query.hasNextPage.value && photos.value.at(-1)?.id === from.id && page.value === loaded.value.length - 1) {
      await query.fetchNextPage()
    }
    const all = loaded.value.flat()
    const at = all.findIndex((photo) => photo.id === from.id)
    const next = [...all.slice(at + 1), ...all.slice(0, at)].find((photo) => !isSaved(photo))
    if (next) {
      page.value = loaded.value.findIndex((items) => items.includes(next))
      currentId.value = next.id
    }
  }

  return reactive({
    query,
    counts,
    saved,
    saving,
    errors,
    page,
    pages,
    photos,
    current,
    cleared,
    isSaved,
    textOf,
    type,
    canSave,
    select,
    save,
    turn,
    advance,
  })
}

export type AltTextQueue = ReturnType<typeof useAltTextQueue>
