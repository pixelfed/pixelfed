import { computed, ref, watch } from 'vue'
import { useCameraView } from '@/composables/useCameraView'
import { useGroupMediaDrafts } from '@/composables/useGroupMediaDrafts'
import { useUpdateGroupPost } from '@/composables/useGroups'
import type { EditableMedia, MediaListEditor, RemovedMedia } from '@/composables/usePostEditor'
import type { GroupPost } from '@/types/groups'
import { hasCamera } from '@/utils/camera'
import { isVideo, posterUrl } from '@/utils/media'
import { decodeEntities } from '@/utils/statuses'

export const GROUP_TITLE_MAX = 200

export function useGroupPostEditor(post: GroupPost) {
  const update = useUpdateGroupPost()
  const { settings: mediaSettings } = useCameraView()

  const caption = ref(decodeEntities(post.content_text))
  const title = ref(post.title ?? '')
  const titleOpen = ref(!!post.title)
  const media = ref<EditableMedia[]>(
    post.media_attachments.map((item) => {
      const description = decodeEntities(item.description)
      const video = isVideo(item)
      return {
        id: item.id,
        kind: video ? 'video' : 'image',
        url: item.url,
        previewUrl: video ? (posterUrl(item) ?? item.url) : item.preview_url || item.url,
        description,
        original: description,
      }
    }),
  )
  const removed = ref<RemovedMedia[]>([])
  const selectedId = ref<string | null>(media.value[0]?.id ?? null)
  const progress = ref(0)

  const drafts = useGroupMediaDrafts({
    room: () => drafts.limit.value - saved().length,
    videoRoom: () => drafts.videoLimit.value - saved().filter((item) => item.kind === 'video').length,
  })

  const cameraBaseline = !post.media_attachments.some((item) => item.camera_hidden === true)
  const cameraShown = ref(cameraBaseline)
  const cameraOn = computed(
    () => (mediaSettings.value?.camera_mode ?? 'off') !== 'off' && !!mediaSettings.value?.camera_details,
  )
  const cameraKept = computed(() => {
    const kept = new Set(saved().map((item) => item.id))
    return post.media_attachments.some(
      (item) => kept.has(item.id) && (hasCamera(item.camera) || item.camera_hidden === true),
    )
  })
  const showCamera = computed(() => cameraOn.value && (cameraKept.value || drafts.hasCamera.value))

  const fingerprint = computed(() =>
    JSON.stringify({
      caption: caption.value.trim(),
      title: titleOpen.value ? title.value.trim() : '',
      media: media.value.map((item) => [item.id, item.description.trim()]),
      camera: showCamera.value && cameraKept.value ? cameraShown.value : cameraBaseline,
    }),
  )
  const baseline = fingerprint.value

  const selected = computed(() => media.value.find((item) => item.id === selectedId.value) ?? null)
  const selectedIndex = computed(() => media.value.findIndex((item) => item.id === selectedId.value))
  const selectedDraft = computed(() => (selectedId.value ? (drafts.find(selectedId.value) ?? null) : null))
  const dirty = computed(() => fingerprint.value !== baseline)
  const hasMedia = computed(() => media.value.length > 0 || removed.value.length > 0)
  const canAdd = computed(() => media.value.length < drafts.limit.value)
  const optimizing = computed(() => drafts.busy.value)

  function saved(): EditableMedia[] {
    return media.value.filter((item) => !drafts.find(item.id))
  }

  watch(
    () => drafts.drafts.value.map((draft) => `${draft.key}:${draft.previewUrl}:${draft.state}`).join('|'),
    () => {
      for (const item of media.value) {
        const draft = drafts.find(item.id)
        if (draft) {
          item.url = draft.previewUrl
          item.previewUrl = draft.previewUrl
          item.optimizing = draft.state === 'checking' || draft.state === 'optimizing'
        }
      }
    },
  )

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
    if (index < 0) {
      return
    }
    const [item] = media.value.splice(index, 1)
    if (drafts.find(item.id)) {
      drafts.remove(item.id)
    } else {
      removed.value.push({ item, index })
    }
    if (selectedId.value === id) {
      selectedId.value = media.value[Math.min(index, media.value.length - 1)]?.id ?? null
    }
  }

  function restore() {
    const last = removed.value.pop()
    if (!last) {
      return
    }
    const videos = media.value.filter((item) => item.kind === 'video').length
    if (media.value.length >= drafts.limit.value || (last.item.kind === 'video' && videos >= drafts.videoLimit.value)) {
      removed.value.push(last)
      drafts.failure.value =
        last.item.kind === 'video' && media.value.length < drafts.limit.value
          ? 'Remove a video first to bring that one back.'
          : `A post can have up to ${drafts.limit.value} ${drafts.nouns.value}.`
      return
    }
    media.value.splice(Math.min(last.index, media.value.length), 0, last.item)
    selectedId.value = last.item.id
  }

  function add(list: FileList | File[]) {
    for (const key of drafts.add(Array.from(list))) {
      const draft = drafts.find(key)
      if (!draft) {
        continue
      }
      media.value.push({
        id: draft.key,
        kind: draft.kind,
        url: draft.previewUrl,
        previewUrl: draft.previewUrl,
        description: '',
        original: '',
        optimizing: draft.state === 'checking' || draft.state === 'optimizing',
      })
      selectedId.value = draft.key
    }
  }

  function save(onSuccess: () => void) {
    const order: string[] = []
    const uploads: File[] = []
    const alt: Record<string, string> = {}
    for (const item of media.value) {
      const draft = drafts.find(item.id)
      const token = draft ? `n${uploads.length}` : item.id
      if (draft) {
        uploads.push(draft.file)
      }
      order.push(token)
      alt[token] = item.description.trim()
    }
    progress.value = 0
    update.mutate(
      {
        post,
        input: {
          content: caption.value.trim(),
          title: titleOpen.value ? title.value.trim() : '',
          order,
          files: uploads,
          alt,
          ...(showCamera.value ? { camera: cameraShown.value } : {}),
          onProgress: (fraction) => {
            progress.value = fraction
          },
        },
      },
      { onSuccess },
    )
  }

  const list: MediaListEditor = { media, removed, selected, selectedId, selectedIndex, move, moveTo, remove, restore }

  return {
    caption,
    title,
    titleOpen,
    media,
    removed,
    selected,
    selectedIndex,
    selectedDraft,
    dirty,
    hasMedia,
    canAdd,
    optimizing,
    progress,
    cameraShown,
    showCamera,
    drafts,
    list,
    add,
    save,
    update,
  }
}
