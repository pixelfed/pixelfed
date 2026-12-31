import { useMutation, useQuery, useQueryClient, type InfiniteData, type QueryClient } from '@tanstack/vue-query'
import { computed, ref, toValue, type ComputedRef, type MaybeRefOrGetter, type Ref } from 'vue'
import { keys } from '@/api/keys'
import { updateMedia } from '@/api/media'
import { fetchStatus, fetchStatusHistory, updatePost, updateStatus } from '@/api/statuses'
import { createCameraEditor } from '@/composables/useCameraEditor'
import { updateOwnPost } from '@/composables/useOwnPosts'
import { patchStatus } from '@/composables/useStatusActions'
import { focusParam, mediaFocus, sameFocus } from '@/lib/focus'
import { getErrorMessage } from '@/lib/http'
import type { Paginated } from '@/lib/pagination'
import type { MediaFocus, Place, Status } from '@/types/pixelfed'
import { licenseIdOf } from '@/utils/licenses'
import { isVideo } from '@/utils/media'
import { decodeEntities } from '@/utils/statuses'

export interface EditableMedia {
  id: string
  kind: 'image' | 'video'
  url: string
  previewUrl: string
  description: string
  original: string
  focus?: MediaFocus | null
  originalFocus?: MediaFocus | null
  optimizing?: boolean
}

export interface RemovedMedia {
  item: EditableMedia
  index: number
}

export interface MediaListEditor {
  media: Ref<EditableMedia[]>
  removed: Ref<RemovedMedia[]>
  selected: ComputedRef<EditableMedia | null>
  selectedId: Ref<string | null>
  selectedIndex: ComputedRef<number>
  move: (id: string, offset: number) => void
  moveTo: (from: number, to: number) => void
  remove: (id: string) => void
  restore: () => void
}

type StatusPages = InfiniteData<Paginated<Status>, unknown>

const EDITED_FIELDS = [
  'content',
  'content_text',
  'spoiler_text',
  'sensitive',
  'media_attachments',
  'place',
  'edited_at',
  'pf_type',
  'tags',
  'mentions',
] as const

function applyEdit(queryClient: QueryClient, updated: Status) {
  const fields = Object.fromEntries(
    EDITED_FIELDS.filter((field) => field in updated).map((field) => [field, updated[field]]),
  ) as Partial<Status>
  const patch = (status: Status): Status => ({ ...status, ...fields })

  patchStatus(queryClient, updated.id, patch)
  updateOwnPost(updated)

  queryClient.setQueriesData<StatusPages>({ queryKey: keys.accountStatuses(updated.account.id) }, (old) =>
    old
      ? {
          ...old,
          pages: old.pages.map((page) => ({
            ...page,
            data: page.data.map((item) => (item.id === updated.id ? patch(item) : item)),
          })),
        }
      : old,
  )

  queryClient.invalidateQueries({
    queryKey: keys.collections(),
    predicate: (query) => query.queryKey.includes('items'),
  })
  queryClient.invalidateQueries({ queryKey: keys.statusHistory(updated.id) })
}

function toEditable(status: Status): EditableMedia[] {
  return (status.media_attachments ?? []).map((media) => {
    const description = decodeEntities(media.description)
    const focus = mediaFocus(media)
    return {
      id: media.id,
      kind: isVideo(media) ? 'video' : 'image',
      url: media.url,
      previewUrl: media.preview_url || media.url,
      description,
      original: description,
      focus,
      originalFocus: focus,
    }
  })
}

export function usePostEditor(source: Status) {
  const queryClient = useQueryClient()

  const state = ref<'loading' | 'ready' | 'error'>('loading')
  const loadError = ref('')
  const caption = ref('')
  const sensitive = ref(false)
  const spoiler = ref('')
  const place = ref<Place | null>(null)
  const license = ref<number | null>(null)
  const originalLicense = ref<number | null>(null)
  const media = ref<EditableMedia[]>([])
  const removed = ref<RemovedMedia[]>([])
  const selectedId = ref<string | null>(null)
  const baseline = ref('')
  const camera = createCameraEditor()
  const cameraShown = ref(true)
  const cameraBaseline = ref(true)
  const cameraReady = ref(false)

  const fingerprint = computed(() =>
    JSON.stringify({
      caption: caption.value.trim(),
      sensitive: sensitive.value,
      spoiler: sensitive.value ? spoiler.value.trim() : '',
      place: place.value ? String(place.value.id) : null,
      license: license.value,
      media: media.value.map((item) => [item.id, item.description.trim(), focusParam(item.focus)]),
    }),
  )

  const selected = computed(() => media.value.find((item) => item.id === selectedId.value) ?? null)
  const selectedIndex = computed(() => media.value.findIndex((item) => item.id === selectedId.value))
  const photoIds = computed(() => media.value.filter((item) => item.kind === 'image').map((item) => item.id))
  const cameraDirty = computed(
    () =>
      cameraReady.value &&
      (cameraShown.value !== cameraBaseline.value || photoIds.value.some((id) => camera.changed(id))),
  )
  const dirty = computed(() => state.value === 'ready' && (fingerprint.value !== baseline.value || cameraDirty.value))
  const hasMedia = computed(() => media.value.length > 0 || removed.value.length > 0)

  function init(status: Status) {
    caption.value = decodeEntities(status.content_text)
    sensitive.value = !!status.sensitive
    spoiler.value = decodeEntities(status.spoiler_text)
    place.value = status.place?.id ? status.place : null
    license.value = licenseIdOf(status.media_attachments ?? [])
    originalLicense.value = license.value
    media.value = toEditable(status)
    removed.value = []
    selectedId.value = media.value[0]?.id ?? null
    baseline.value = fingerprint.value
    state.value = 'ready'
  }

  async function load() {
    state.value = 'loading'
    loadError.value = ''
    try {
      init(await fetchStatus(source.id))
    } catch (error) {
      loadError.value = getErrorMessage(error, 'This post could not be loaded.')
      state.value = 'error'
    }
  }

  async function loadCamera() {
    const ids = photoIds.value
    if (!ids.length || cameraReady.value) {
      return
    }
    await camera.load(ids)
    cameraShown.value = !ids.every((id) => camera.entries[id]?.hidden)
    cameraBaseline.value = cameraShown.value
    cameraReady.value = true
  }

  function moveTo(from: number, to: number) {
    const list = [...media.value]
    if (from < 0 || from >= list.length || to < 0 || to >= list.length || from === to) {
      return
    }
    const [item] = list.splice(from, 1)
    list.splice(to, 0, item)
    media.value = list
  }

  function move(id: string, offset: number) {
    const index = media.value.findIndex((item) => item.id === id)
    moveTo(index, index + offset)
  }

  function remove(id: string) {
    const index = media.value.findIndex((item) => item.id === id)
    if (index < 0 || media.value.length <= 1) {
      return
    }
    const [item] = media.value.splice(index, 1)
    removed.value.push({ item, index })
    if (selectedId.value === id) {
      selectedId.value = media.value[Math.min(index, media.value.length - 1)]?.id ?? null
    }
  }

  function restore() {
    const last = removed.value.pop()
    if (!last) {
      return
    }
    media.value.splice(Math.min(last.index, media.value.length), 0, last.item)
    selectedId.value = last.item.id
  }

  const save = useMutation({
    mutationFn: async () => {
      for (const item of media.value) {
        const fields: { description?: string; focus?: string } = {}
        if (item.description.trim() !== item.original.trim()) {
          fields.description = item.description.trim()
        }
        if (!sameFocus(item.focus, item.originalFocus)) {
          fields.focus = focusParam(item.focus)
        }
        if (Object.keys(fields).length) {
          await updateMedia(item.id, fields)
        }
      }

      if (cameraReady.value) {
        await camera.save(photoIds.value, cameraShown.value !== cameraBaseline.value ? !cameraShown.value : null)
      }

      return updatePost(source.id, {
        status: caption.value.trim(),
        spoiler_text: sensitive.value ? spoiler.value.trim() : '',
        sensitive: sensitive.value,
        ...(media.value.length > 0 ? { media_ids: media.value.map((item) => item.id) } : {}),
        ...(license.value !== null && license.value !== originalLicense.value ? { license: license.value } : {}),
        location: place.value
          ? { id: place.value.id, name: place.value.name, country: place.value.country ?? null }
          : null,
      })
    },
    onSuccess: (updated) => {
      applyEdit(queryClient, updated)
    },
  })

  return {
    state,
    loadError,
    caption,
    sensitive,
    spoiler,
    place,
    license,
    media,
    removed,
    selected,
    selectedId,
    selectedIndex,
    dirty,
    hasMedia,
    camera,
    cameraShown,
    cameraReady,
    loadCamera,
    load,
    move,
    moveTo,
    remove,
    restore,
    save,
  }
}

export type PostEditor = ReturnType<typeof usePostEditor>

export interface CommentEditInput {
  text: string
  spoiler: string | null
  alt?: { id: string; description: string } | null
}

/**
 * Saves an inline comment edit: text, content warning and the photo's alt
 * text. The comment's media and place are kept as they are.
 */
export function useCommentEdit(comment: () => Status) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: async (input: CommentEditInput) => {
      const source = comment()
      if (input.alt) {
        await updateMedia(input.alt.id, { description: input.alt.description })
      }
      const media = source.media_attachments ?? []
      return updateStatus(source.id, {
        status: input.text,
        spoiler_text: input.spoiler ?? '',
        sensitive: input.spoiler !== null,
        ...(media.length > 0 ? { media_ids: media.map((item) => item.id) } : {}),
        location: source.place?.id
          ? { id: source.place.id, name: source.place.name, country: source.place.country ?? null }
          : null,
      })
    },
    onSuccess: (updated) => {
      applyEdit(queryClient, updated)
    },
  })
}

export function useStatusHistory(id: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: computed(() => keys.statusHistory(toValue(id))),
    queryFn: () => fetchStatusHistory(toValue(id)),
    enabled: computed(() => toValue(enabled)),
    staleTime: 60_000,
  })
}
