import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, reactive, ref } from 'vue'
import { createStatus, type Visibility } from '@/api/compose'
import { keys } from '@/api/keys'
import { updateMediaDescription, uploadMedia } from '@/api/media'
import { createCameraEditor } from '@/composables/useCameraEditor'
import { getErrorMessage } from '@/lib/http'
import {
  autoQuality,
  canOptimizeVideo,
  CONVERTIBLE_VIDEO_TYPES,
  defaultEdits,
  encodeVideo,
  formatBytes,
  formatClock,
  inspectVideo,
  isEdited,
  needsEncode,
  planVideo,
  resolutionLabel,
  VideoTooLargeError,
  type VideoEdits,
  type VideoInfo,
} from '@/lib/videoTools'
import type { Place } from '@/types/pixelfed'

export interface ComposeVideo {
  info: VideoInfo | null
  edits: VideoEdits | null
  optimized: { from: number; to: number; label: string } | null
  problem: 'too-long' | 'unsupported' | null
  maxDuration: number
  estimate: number
}

export interface ComposeItem {
  key: string
  file: File
  original: File
  previewUrl: string
  kind: 'image' | 'video'
  alt: string
  progress: number
  state: 'checking' | 'optimizing' | 'uploading' | 'ready' | 'error'
  failedAt: 'prepare' | 'upload' | null
  mediaId: string | null
  error: string
  video: ComposeVideo | null
}

const MAX_COLLECTIONS = 3

const isOpen = ref(false)
const items = ref<ComposeItem[]>([])
const selectedKey = ref<string | null>(null)
const notice = ref('')
const draft = reactive({
  caption: '',
  visibility: 'public' as Visibility,
  sensitive: false,
  spoiler: '',
  comments: true,
  place: null as Place | null,
  collectionIds: [] as string[],
  camera: true,
})
const camera = createCameraEditor()

let counter = 0
let maxBytes = 15000 * 1024
let allowedTypes: string[] = []
const jobs = new Map<string, { run: number; abort: AbortController }>()

function find(key: string) {
  return items.value.find((item) => item.key === key)
}

function startJob(key: string): number {
  const previous = jobs.get(key)
  previous?.abort.abort()
  const run = (previous?.run ?? 0) + 1
  jobs.set(key, { run, abort: new AbortController() })
  return run
}

function stopJob(key: string) {
  jobs.get(key)?.abort.abort()
  jobs.delete(key)
}

function isCurrent(key: string, run: number | undefined): boolean {
  return run === undefined || jobs.get(key)?.run === run
}

function convertible(type: string): boolean {
  return allowedTypes.includes('video/mp4') && CONVERTIBLE_VIDEO_TYPES.includes(type)
}

async function upload(key: string, run?: number) {
  const target = find(key)
  if (!target || !isCurrent(key, run)) {
    return
  }

  target.state = 'uploading'
  target.progress = 0
  target.error = ''
  target.failedAt = null

  try {
    const media = await uploadMedia(target.file, (fraction) => {
      const current = find(key)
      if (current && isCurrent(key, run)) {
        current.progress = fraction
      }
    })
    const current = find(key)
    if (current && isCurrent(key, run)) {
      current.mediaId = media.id
      current.state = 'ready'
      current.progress = 1
    }
  } catch (error) {
    const current = find(key)
    if (current && isCurrent(key, run)) {
      current.state = 'error'
      current.failedAt = 'upload'
      current.error = getErrorMessage(error, 'The upload failed.')
    }
  }
}

function failVideo(item: ComposeItem, problem: ComposeVideo['problem'], message: string) {
  item.state = 'error'
  item.failedAt = 'prepare'
  item.error = message
  if (item.video) {
    item.video.problem = problem
  }
}

function optimizedNotice(item: ComposeItem, info: VideoInfo, to: number, label: string) {
  const from = formatBytes(item.original.size)
  if (item.original.size > maxBytes) {
    return `Your video was ${from}, so it was optimized to ${formatBytes(to)} at ${label} to fit the ${formatBytes(maxBytes)} limit.`
  }
  if (!allowedTypes.includes(item.original.type)) {
    return `Your video was converted to MP4 (${formatBytes(to)}, ${label}) so it can be uploaded.`
  }
  return `Your ${resolutionLabel(info.width, info.height)} video was optimized to ${label} (${formatBytes(to)}).`
}

async function processVideo(key: string) {
  const run = startJob(key)
  const signal = jobs.get(key)?.abort.signal as AbortSignal
  const item = find(key)
  if (!item?.video) {
    return
  }

  item.state = 'checking'
  item.progress = 0
  item.error = ''
  item.failedAt = null
  item.mediaId = null
  item.video.problem = null

  try {
    const info = item.video.info ?? (await inspectVideo(item.original))
    if (!isCurrent(key, run)) {
      return
    }
    item.video.info = info
    const chosen = item.video.edits ?? defaultEdits(info)

    if (!needsEncode(item.original, info, chosen, maxBytes, allowedTypes)) {
      item.file = item.original
      item.video.optimized = null
      return upload(key, run)
    }

    if (!(await canOptimizeVideo())) {
      if (!isCurrent(key, run)) {
        return
      }
      if (allowedTypes.includes(item.original.type) && item.original.size <= maxBytes && !isEdited(info, chosen)) {
        item.file = item.original
        return upload(key, run)
      }
      return failVideo(
        item,
        'unsupported',
        item.original.size > maxBytes
          ? `This video is ${formatBytes(item.original.size)} and the limit is ${formatBytes(maxBytes)}. Try a recent Chrome, Edge, Safari or Firefox, or pick a smaller video.`
          : 'This browser can’t convert this video. Try a recent Chrome, Edge, Safari or Firefox.',
      )
    }

    const quality = item.video.edits ? chosen.quality : autoQuality(info, chosen, maxBytes)
    const plan = quality ? planVideo(info, { ...chosen, quality }, quality, maxBytes) : null
    if (!plan || !plan.fits) {
      const smallest = planVideo(info, chosen, 'smaller', maxBytes)
      item.video.maxDuration = smallest.maxDuration
      return failVideo(
        item,
        'too-long',
        `At the smallest size this video is about ${formatBytes(smallest.minBytes)}. Trim it to about ${formatClock(Math.floor(smallest.maxDuration))} or less to fit ${formatBytes(maxBytes)}.`,
      )
    }

    item.state = 'optimizing'
    item.video.estimate = plan.bytes
    const edits = { ...chosen, quality: plan.quality }
    const output = await encodeVideo(
      item.original,
      edits,
      plan,
      maxBytes,
      (fraction) => {
        if (isCurrent(key, run)) {
          item.progress = fraction
        }
      },
      signal,
    )
    if (!isCurrent(key, run)) {
      return
    }
    const label = resolutionLabel(plan.width, plan.height)
    item.file = output
    item.video.optimized = { from: item.original.size, to: output.size, label }
    if (!item.video.edits) {
      notice.value = optimizedNotice(item, info, output.size, label)
    }
    return upload(key, run)
  } catch (error) {
    if (signal.aborted || !isCurrent(key, run)) {
      return
    }
    if (error instanceof VideoTooLargeError) {
      return failVideo(
        item,
        'too-long',
        `This video is still over ${formatBytes(maxBytes)} after optimizing. Trim it shorter.`,
      )
    }
    if (allowedTypes.includes(item.original.type) && item.original.size <= maxBytes && !item.video.edits) {
      item.file = item.original
      return upload(key, run)
    }
    failVideo(item, null, getErrorMessage(error, 'This video could not be prepared.'))
  }
}

function addFiles(files: File[], limit: number, mimeTypes: string[], maxUploadBytes?: number) {
  notice.value = ''
  allowedTypes = mimeTypes
  if (maxUploadBytes) {
    maxBytes = maxUploadBytes
  }
  const room = Math.max(0, limit - items.value.length)
  const accepted = files.filter((file) => mimeTypes.includes(file.type) || convertible(file.type))

  if (accepted.length < files.length) {
    notice.value = 'Some files were skipped because their type is not supported here.'
  }
  if (accepted.length > room) {
    notice.value = `A post can hold up to ${limit} ${limit === 1 ? 'file' : 'files'}.`
  }

  for (const file of accepted.slice(0, room)) {
    const key = `item-${++counter}`
    const isVideo = file.type.startsWith('video/')
    items.value.push({
      key,
      file,
      original: file,
      previewUrl: URL.createObjectURL(file),
      kind: isVideo ? 'video' : 'image',
      alt: '',
      progress: 0,
      state: isVideo ? 'checking' : 'uploading',
      failedAt: null,
      mediaId: null,
      error: '',
      video: isVideo ? { info: null, edits: null, optimized: null, problem: null, maxDuration: 0, estimate: 0 } : null,
    })
    selectedKey.value ??= key
    if (isVideo) {
      void processVideo(key)
    } else {
      void upload(key)
    }
  }
}

function applyVideoEdits(key: string, edits: VideoEdits) {
  const item = find(key)
  if (!item?.video) {
    return
  }
  item.video.edits = { ...edits }
  void processVideo(key)
}

function retry(key: string) {
  const item = find(key)
  if (item?.video && item.failedAt !== 'upload') {
    void processVideo(key)
  } else {
    void upload(key)
  }
}

function removeItem(key: string) {
  const index = items.value.findIndex((item) => item.key === key)
  if (index < 0) {
    return
  }
  stopJob(key)
  URL.revokeObjectURL(items.value[index].previewUrl)
  items.value.splice(index, 1)
  if (selectedKey.value === key) {
    selectedKey.value = items.value[Math.min(index, items.value.length - 1)]?.key ?? null
  }
}

function reset() {
  items.value.forEach((item) => {
    stopJob(item.key)
    URL.revokeObjectURL(item.previewUrl)
  })
  items.value = []
  selectedKey.value = null
  notice.value = ''
  draft.caption = ''
  draft.visibility = 'public'
  draft.sensitive = false
  draft.spoiler = ''
  draft.comments = true
  draft.place = null
  draft.collectionIds = []
  draft.camera = true
  camera.clear()
}

function toggleCollection(id: string) {
  const index = draft.collectionIds.indexOf(id)
  if (index >= 0) {
    draft.collectionIds.splice(index, 1)
  } else if (draft.collectionIds.length < MAX_COLLECTIONS) {
    draft.collectionIds.push(id)
  }
}

export function useComposeModal() {
  return {
    isOpen,
    open: () => {
      isOpen.value = true
    },
    close: () => {
      isOpen.value = false
    },
  }
}

export function useCompose() {
  const queryClient = useQueryClient()

  const selected = computed(() => items.value.find((item) => item.key === selectedKey.value) ?? null)
  const selectedIndex = computed(() => items.value.findIndex((item) => item.key === selectedKey.value))
  const isUploading = computed(() =>
    items.value.some((item) => item.state === 'uploading' || item.state === 'checking' || item.state === 'optimizing'),
  )
  const isOptimizing = computed(() =>
    items.value.some((item) => item.state === 'checking' || item.state === 'optimizing'),
  )
  const hasFailed = computed(() => items.value.some((item) => item.state === 'error'))
  const isEmpty = computed(() => items.value.length === 0)

  const publish = useMutation({
    mutationFn: async () => {
      const ready = items.value.filter((item) => item.state === 'ready' && item.mediaId)

      await Promise.all(
        ready
          .filter((item) => item.alt.trim())
          .map((item) => updateMediaDescription(item.mediaId as string, item.alt.trim())),
      )

      const photos = ready.filter((item) => item.kind === 'image').map((item) => item.mediaId as string)
      await camera.save(photos, draft.camera ? null : true)

      return createStatus({
        status: draft.caption.trim(),
        media_ids: ready.map((item) => item.mediaId as string),
        visibility: draft.visibility,
        sensitive: draft.sensitive,
        ...(draft.sensitive && draft.spoiler.trim() ? { spoiler_text: draft.spoiler.trim() } : {}),
        comments_disabled: !draft.comments,
        ...(draft.place ? { place_id: draft.place.id } : {}),
        ...(draft.collectionIds.length > 0 ? { collection_ids: [...draft.collectionIds] } : {}),
      })
    },
    onSuccess: () => {
      reset()
      queryClient.invalidateQueries({ queryKey: keys.timelines() })
      queryClient.invalidateQueries({ queryKey: keys.accounts() })
      queryClient.invalidateQueries({ queryKey: keys.collections() })
    },
  })

  return {
    items,
    selected,
    selectedIndex,
    selectedKey,
    draft,
    notice,
    isEmpty,
    isUploading,
    isOptimizing,
    hasFailed,
    maxCollections: MAX_COLLECTIONS,
    addFiles,
    removeItem,
    retry,
    applyVideoEdits,
    uploadRules: () => ({ maxBytes, allowedTypes }),
    reset,
    toggleCollection,
    publish,
    camera,
  }
}
