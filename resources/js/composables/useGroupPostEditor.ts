import { computed, onBeforeUnmount, ref } from 'vue'
import { useUpdateGroupPost } from '@/composables/useGroups'
import { useSiteConfig } from '@/composables/useSiteConfig'
import type { EditableMedia, MediaListEditor, RemovedMedia } from '@/composables/usePostEditor'
import { i18n } from '@/i18n'
import { readCameraExif } from '@/lib/exif'
import { getErrorMessage } from '@/lib/http'
import { canFit, fitPhoto, fittedNotice, tooLargeMessage } from '@/lib/photoFit'
import type { GroupPost } from '@/types/groups'
import { GROUP_PHOTO_TYPES, groupPhotoTypesText } from '@/utils/groups'
import { isVideo } from '@/utils/media'
import { decodeEntities } from '@/utils/statuses'

export const GROUP_MAX_MEDIA = 4
export const GROUP_TITLE_MAX = 200
const ACCEPT = GROUP_PHOTO_TYPES

export function useGroupPostEditor(post: GroupPost) {
  const { config } = useSiteConfig()
  const update = useUpdateGroupPost()

  const caption = ref(decodeEntities(post.content_text))
  const title = ref(post.title ?? '')
  const titleOpen = ref(!!post.title)
  const media = ref<EditableMedia[]>(
    post.media_attachments.map((item) => {
      const description = decodeEntities(item.description)
      return {
        id: item.id,
        kind: isVideo(item) ? 'video' : 'image',
        url: item.url,
        previewUrl: item.preview_url || item.url,
        description,
        original: description,
      }
    }),
  )
  const removed = ref<RemovedMedia[]>([])
  const selectedId = ref<string | null>(media.value[0]?.id ?? null)
  const files = new Map<string, File>()
  const fitting = new Map<string, AbortController>()
  const addError = ref('')
  const addNotice = ref('')
  let nextKey = 0

  const maxBytes = computed(() => (config.value?.uploader?.max_photo_size ?? 15000) * 1024)
  const fingerprint = computed(() =>
    JSON.stringify({
      caption: caption.value.trim(),
      title: titleOpen.value ? title.value.trim() : '',
      media: media.value.map((item) => [item.id, item.description.trim()]),
    }),
  )
  const baseline = fingerprint.value

  const selected = computed(() => media.value.find((item) => item.id === selectedId.value) ?? null)
  const selectedIndex = computed(() => media.value.findIndex((item) => item.id === selectedId.value))
  const dirty = computed(() => fingerprint.value !== baseline)
  const hasMedia = computed(() => media.value.length > 0 || removed.value.length > 0)
  const canAdd = computed(() => media.value.length < GROUP_MAX_MEDIA)
  const optimizing = computed(() => media.value.some((item) => item.optimizing))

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
    fitting.get(item.id)?.abort()
    if (files.has(item.id)) {
      files.delete(item.id)
      URL.revokeObjectURL(item.url)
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
    if (media.value.length >= GROUP_MAX_MEDIA) {
      removed.value.push(last)
      addError.value = i18n.global.t('webui.groups.use_group_post_editor.max_photos', { count: GROUP_MAX_MEDIA })
      return
    }
    media.value.splice(Math.min(last.index, media.value.length), 0, last.item)
    selectedId.value = last.item.id
  }

  async function fit(id: string, file: File) {
    const controller = new AbortController()
    fitting.set(id, controller)
    try {
      const exif = await readCameraExif(file)
      const fitted = await fitPhoto(
        file,
        { maxBytes: maxBytes.value, allowedTypes: ACCEPT },
        { exif, signal: controller.signal },
      )
      const item = media.value.find((entry) => entry.id === id)
      if (item && !controller.signal.aborted) {
        files.set(id, fitted.file)
        item.optimizing = false
        addNotice.value = fittedNotice(fitted, maxBytes.value)
      }
    } catch (error) {
      if (!controller.signal.aborted) {
        remove(id)
        addError.value = getErrorMessage(error, i18n.global.t('webui.groups.use_group_post_editor.photo_too_large'))
      }
    } finally {
      if (fitting.get(id) === controller) {
        fitting.delete(id)
      }
    }
  }

  function add(list: FileList | File[]) {
    addError.value = ''
    addNotice.value = ''
    for (const file of Array.from(list)) {
      if (media.value.length >= GROUP_MAX_MEDIA) {
        addError.value = i18n.global.t('webui.groups.use_group_post_editor.max_photos', { count: GROUP_MAX_MEDIA })
        break
      }
      if (!ACCEPT.includes(file.type)) {
        addError.value = i18n.global.t('webui.groups.use_group_post_editor.photo_types', {
          types: groupPhotoTypesText(),
        })
        continue
      }
      const oversized = file.size > maxBytes.value
      if (oversized && !canFit(file, ACCEPT)) {
        addError.value = tooLargeMessage(file, maxBytes.value)
        continue
      }
      const id = `new-${nextKey++}`
      const url = URL.createObjectURL(file)
      files.set(id, file)
      media.value.push({
        id,
        kind: 'image',
        url,
        previewUrl: url,
        description: '',
        original: '',
        optimizing: oversized,
      })
      selectedId.value = id
      if (oversized) {
        void fit(id, file)
      }
    }
  }

  function save(onSuccess: () => void) {
    const order: string[] = []
    const uploads: File[] = []
    const alt: Record<string, string> = {}
    for (const item of media.value) {
      const file = files.get(item.id)
      const token = file ? `n${uploads.length}` : item.id
      if (file) {
        uploads.push(file)
      }
      order.push(token)
      alt[token] = item.description.trim()
    }
    update.mutate(
      {
        post,
        input: {
          content: caption.value.trim(),
          title: titleOpen.value ? title.value.trim() : '',
          order,
          files: uploads,
          alt,
        },
      },
      { onSuccess },
    )
  }

  onBeforeUnmount(() => {
    fitting.forEach((controller) => controller.abort())
    for (const item of media.value) {
      if (files.has(item.id)) {
        URL.revokeObjectURL(item.url)
      }
    }
  })

  const list: MediaListEditor = { media, removed, selected, selectedId, selectedIndex, move, moveTo, remove, restore }

  return {
    caption,
    title,
    titleOpen,
    media,
    removed,
    selected,
    selectedIndex,
    dirty,
    hasMedia,
    canAdd,
    optimizing,
    addError,
    addNotice,
    list,
    add,
    save,
    update,
  }
}
