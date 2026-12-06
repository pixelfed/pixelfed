import { computed, onBeforeUnmount, ref } from 'vue'
import { useUpdateGroupPost } from '@/composables/useGroups'
import { useSiteConfig } from '@/composables/useSiteConfig'
import type { EditableMedia, MediaListEditor, RemovedMedia } from '@/composables/usePostEditor'
import type { GroupPost } from '@/types/groups'
import { decodeEntities } from '@/utils/statuses'

export const GROUP_MAX_MEDIA = 4
export const GROUP_TITLE_MAX = 200
const ACCEPT = ['image/jpeg', 'image/png']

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
        kind: 'image',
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
  const addError = ref('')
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
      addError.value = `A post can have up to ${GROUP_MAX_MEDIA} photos.`
      return
    }
    media.value.splice(Math.min(last.index, media.value.length), 0, last.item)
    selectedId.value = last.item.id
  }

  function add(list: FileList | File[]) {
    addError.value = ''
    for (const file of Array.from(list)) {
      if (media.value.length >= GROUP_MAX_MEDIA) {
        addError.value = `A post can have up to ${GROUP_MAX_MEDIA} photos.`
        break
      }
      if (!ACCEPT.includes(file.type)) {
        addError.value = 'Photos must be JPEG or PNG.'
        continue
      }
      if (file.size > maxBytes.value) {
        addError.value = 'One of those photos is too large.'
        continue
      }
      const id = `new-${nextKey++}`
      const url = URL.createObjectURL(file)
      files.set(id, file)
      media.value.push({ id, kind: 'image', url, previewUrl: url, description: '', original: '' })
      selectedId.value = id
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
    addError,
    list,
    add,
    save,
    update,
  }
}
