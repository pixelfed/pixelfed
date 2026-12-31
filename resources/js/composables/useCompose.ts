import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, reactive, ref, shallowRef } from 'vue'
import {
  createMixedStatus,
  createStatus,
  type CircleAudience,
  type ComposeAudience,
  type ComposeCommentPolicy,
  type QuotePolicy,
} from '@/api/compose'
import { keys } from '@/api/keys'
import { readMediaCamera, updateMedia, uploadMedia } from '@/api/media'
import { createCameraEditor } from '@/composables/useCameraEditor'
import { addOwnPost, type OwnFeed } from '@/composables/useOwnPosts'
import { languageFor, usePostingLanguage } from '@/composables/usePostLanguage'
import { readCameraExif, toBase64 } from '@/lib/exif'
import { focusParam, sameFocus } from '@/lib/focus'
import { getErrorMessage } from '@/lib/http'
import type { PhotoEdits } from '@/lib/photoEdits'
import { fitPhoto, fittedNotice, needsFit } from '@/lib/photoFit'
import { findFilter } from '@/lib/photoFilters'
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
import type { Circle, MediaFocus, Place, Status } from '@/types/pixelfed'

export interface ComposeVideo {
  info: VideoInfo | null
  edits: VideoEdits | null
  optimized: { from: number; to: number; label: string } | null
  problem: 'too-long' | 'unsupported' | null
  maxDuration: number
  estimate: number
}

export interface ComposePhoto {
  originalUrl: string
  edits: PhotoEdits | null
  exif: Uint8Array | null | undefined
  focus: MediaFocus | null
  sentFocus: MediaFocus | null
  optimized: { file: File; from: number; to: number; width: number; height: number } | null
}

interface VideoSwap {
  from: string
  file: File
}

export interface ComposeItem {
  key: string
  file: File
  original: File
  previewUrl: string
  kind: 'image' | 'video'
  alt: string
  progress: number
  state: 'local' | 'checking' | 'optimizing' | 'uploading' | 'ready' | 'error'
  failedAt: 'prepare' | 'upload' | null
  mediaId: string | null
  error: string
  video: ComposeVideo | null
  photo: ComposePhoto | null
}

const MAX_COLLECTIONS = 3
const UPLOADS_AT_ONCE = 2

const isOpen = ref(false)
const sharing = ref(false)
const items = ref<ComposeItem[]>([])
const selectedKey = ref<string | null>(null)
const notice = ref('')
const swap = shallowRef<VideoSwap | null>(null)
const draft = reactive({
  caption: '',
  visibility: 'public' as ComposeAudience,
  sensitive: false,
  spoiler: '',
  comments: true,
  place: null as Place | null,
  collectionIds: [] as string[],
  camera: true,
  quote: null as Status | null,
  quotePolicy: 'default' as QuotePolicy,
  language: null as string | null,
  license: null as number | null,
  localOnly: false,
  protectComments: false,
  commentPolicy: 'followers' as ComposeCommentPolicy,
  hideNewAccounts: false,
  circle: null as Circle | null,
  circleAudience: 'members' as CircleAudience,
})
const camera = createCameraEditor()

let counter = 0
let maxBytes = 15000 * 1024
let allowedTypes: string[] = []
const jobs = new Map<string, { run: number; abort: AbortController }>()
const reading = new Set<string>()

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

  const filter = findFilter(target.photo?.edits?.filter)
  const fields: Record<string, string> = filter && target.photo?.edits?.strength ? { filter_name: filter.name } : {}
  const focus = target.photo?.focus ?? null
  if (focus) {
    fields.focus = focusParam(focus)
  }

  try {
    const media = await uploadMedia(
      target.file,
      (fraction) => {
        const current = find(key)
        if (current && isCurrent(key, run)) {
          current.progress = fraction
        }
      },
      fields,
    )
    const current = find(key)
    if (current && isCurrent(key, run)) {
      current.mediaId = media.id
      current.state = 'ready'
      current.progress = 1
      if (current.photo) {
        current.photo.sentFocus = focus
      }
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
  if (!info.compatible) {
    return `Your video was converted to a format every browser can play (${formatBytes(to)}, ${label}).`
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
      if (
        allowedTypes.includes(item.original.type) &&
        info.compatible &&
        item.original.size <= maxBytes &&
        !isEdited(info, chosen)
      ) {
        item.file = item.original
        return upload(key, run)
      }
      return failVideo(
        item,
        'unsupported',
        item.original.size > maxBytes
          ? `This video is ${formatBytes(item.original.size)} and the limit is ${formatBytes(maxBytes)}. Try a recent Chrome, Edge, Safari or Firefox, or pick a smaller video.`
          : info.compatible
            ? 'This browser can’t convert this video. Try a recent Chrome, Edge, Safari or Firefox.'
            : 'Some browsers can’t play this video’s format, and this browser can’t convert it. Try a recent Chrome, Edge, Safari or Firefox.',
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
    if (
      allowedTypes.includes(item.original.type) &&
      item.video.info?.compatible !== false &&
      item.original.size <= maxBytes &&
      !item.video.edits
    ) {
      item.file = item.original
      return upload(key, run)
    }
    failVideo(item, null, getErrorMessage(error, 'This video could not be prepared.'))
  }
}

function createItem(file: File): ComposeItem {
  const isVideo = file.type.startsWith('video/')
  const oversized = !isVideo && needsFit(file, maxBytes)
  const previewUrl = URL.createObjectURL(file)
  return {
    key: `item-${++counter}`,
    file,
    original: file,
    previewUrl,
    kind: isVideo ? 'video' : 'image',
    alt: '',
    progress: 0,
    state: isVideo ? 'checking' : oversized ? 'optimizing' : 'local',
    failedAt: null,
    mediaId: null,
    error: '',
    video: isVideo ? { info: null, edits: null, optimized: null, problem: null, maxDuration: 0, estimate: 0 } : null,
    photo: isVideo
      ? null
      : { originalUrl: previewUrl, edits: null, exif: undefined, focus: null, sentFocus: null, optimized: null },
  }
}

function insertItem(file: File, index = items.value.length): string {
  const item = createItem(file)
  items.value.splice(index, 0, item)
  if (item.kind === 'video') {
    void processVideo(item.key)
  } else if (item.state === 'optimizing') {
    void fitOversized(item.key)
  }
  return item.key
}

function addFiles(
  files: File[],
  limit: number,
  mimeTypes: string[],
  maxUploadBytes: number | undefined,
  videoLimit: number,
) {
  notice.value = ''
  swap.value = null
  allowedTypes = mimeTypes
  if (maxUploadBytes) {
    maxBytes = maxUploadBytes
  }
  const room = Math.max(0, limit - items.value.length)
  const allowed = files.filter((file) => mimeTypes.includes(file.type) || convertible(file.type))
  const videos = items.value.filter((item) => item.kind === 'video')
  const extra: File[] = []
  let videoRoom = Math.max(0, videoLimit - videos.length)
  const accepted = allowed.filter((file) => {
    if (!file.type.startsWith('video/') || videoRoom-- > 0) {
      return true
    }
    extra.push(file)
    return false
  })

  if (extra.length > 0) {
    if (videoLimit === 1 && videos.length === 1) {
      swap.value = { from: videos[0].key, file: extra[0] }
    } else {
      notice.value =
        videoLimit === 1
          ? 'A post can have one video, so only the first one was added.'
          : `A post can have up to ${videoLimit} videos.`
    }
  }
  if (allowed.length < files.length) {
    notice.value = 'Some files were skipped because their type is not supported here.'
  }
  if (accepted.length > room) {
    notice.value =
      room > 0
        ? `Added the first ${room} of ${accepted.length}. A post holds up to ${limit}.`
        : `A post can hold up to ${limit} ${limit === 1 ? 'file' : 'files'}.`
  }

  for (const file of accepted.slice(0, room)) {
    const key = insertItem(file)
    selectedKey.value ??= key
  }
}

function takeSwap() {
  const pending = swap.value
  swap.value = null
  const index = items.value.findIndex((item) => item.key === pending?.from)
  if (!pending || index < 0) {
    return
  }
  removeItem(pending.from)
  selectedKey.value = insertItem(pending.file, index)
}

function dropSwap() {
  swap.value = null
}

async function fitOversized(key: string) {
  const run = startJob(key)
  const signal = jobs.get(key)?.abort.signal as AbortSignal
  const item = find(key)
  if (!item?.photo) {
    return
  }

  item.state = 'optimizing'
  item.progress = 0
  item.error = ''
  item.failedAt = null
  item.mediaId = null

  try {
    const exif = await photoExif(key)
    const fitted = await fitPhoto(
      item.original,
      { maxBytes, allowedTypes },
      {
        exif,
        signal,
        onProgress: (fraction) => {
          if (isCurrent(key, run)) {
            item.progress = fraction
          }
        },
      },
    )
    if (!isCurrent(key, run) || !item.photo) {
      return
    }
    item.photo.optimized = {
      file: fitted.file,
      from: fitted.from,
      to: fitted.to,
      width: fitted.width,
      height: fitted.height,
    }
    if (!item.photo.edits) {
      item.file = fitted.file
      notice.value = fittedNotice(fitted, maxBytes)
    }
    if (item.state === 'optimizing') {
      item.state = 'local'
      item.progress = 0
    }
  } catch (error) {
    if (signal.aborted || !isCurrent(key, run) || item.state !== 'optimizing') {
      return
    }
    item.state = 'error'
    item.failedAt = 'prepare'
    item.error = getErrorMessage(error, 'This photo could not be optimized.')
  }
}

async function photoExif(key: string): Promise<Uint8Array | null> {
  const item = find(key)
  if (!item?.photo) {
    return null
  }
  if (item.photo.exif === undefined) {
    const exif = await readCameraExif(item.original)
    const current = find(key)
    if (current?.photo) {
      current.photo.exif = exif
    }
    return exif
  }
  return item.photo.exif
}

async function readCameras(keys: string[]) {
  const wanted = keys.filter((key) => !camera.entries[key] && !reading.has(key))
  if (!wanted.length) {
    return
  }
  wanted.forEach((key) => reading.add(key))
  try {
    const blocks = await Promise.all(wanted.map(photoExif))
    const exif = blocks.map((block) => (block ? toBase64(block) : null))
    const result = exif.some(Boolean) ? await readMediaCamera(exif).catch(() => null) : { data: exif.map(() => null) }
    if (!result) {
      return
    }
    wanted.forEach((key, index) => {
      if (find(key)) {
        camera.seed(key, result.data[index] ?? null)
      }
    })
  } finally {
    wanted.forEach((key) => reading.delete(key))
  }
}

function applyPhotoEdits(key: string, edits: PhotoEdits | null, file: File | null) {
  const item = find(key)
  const photo = item?.photo
  if (!item || !photo || item.state === 'uploading') {
    return
  }
  if (item.previewUrl !== photo.originalUrl) {
    URL.revokeObjectURL(item.previewUrl)
  }
  if (edits && file) {
    item.file = file
    item.previewUrl = URL.createObjectURL(file)
    photo.edits = edits
  } else {
    item.file = photo.optimized?.file ?? item.original
    item.previewUrl = photo.originalUrl
    photo.edits = null
  }
  item.mediaId = null
  item.state = 'local'
  item.progress = 0
  item.error = ''
  item.failedAt = null
  if (!photo.edits && !photo.optimized && needsFit(item.original, maxBytes)) {
    void fitOversized(key)
  }
}

function setPhotoFocus(key: string, focus: MediaFocus | null) {
  const photo = find(key)?.photo
  if (photo) {
    photo.focus = focus
  }
}

async function uploadPending() {
  const queue = items.value.filter((item) => item.state === 'local').map((item) => item.key)
  const worker = async () => {
    for (let key = queue.shift(); key; key = queue.shift()) {
      await upload(key)
    }
  }
  await Promise.all(Array.from({ length: Math.min(UPLOADS_AT_ONCE, queue.length) }, worker))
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
  } else if (item?.photo && item.failedAt === 'prepare') {
    void fitOversized(key)
  } else {
    void upload(key)
  }
}

function moveItem(from: number, to: number) {
  const list = [...items.value]
  if (from < 0 || from >= list.length || to < 0 || to >= list.length || from === to) {
    return
  }
  const [item] = list.splice(from, 1)
  list.splice(to, 0, item)
  items.value = list
}

function removeItem(key: string) {
  const index = items.value.findIndex((item) => item.key === key)
  if (index < 0) {
    return
  }
  stopJob(key)
  if (swap.value?.from === key) {
    swap.value = null
  }
  revoke(items.value[index])
  camera.drop(key)
  items.value.splice(index, 1)
  if (selectedKey.value === key) {
    selectedKey.value = items.value[Math.min(index, items.value.length - 1)]?.key ?? null
  }
}

function revoke(item: ComposeItem) {
  URL.revokeObjectURL(item.previewUrl)
  if (item.photo && item.photo.originalUrl !== item.previewUrl) {
    URL.revokeObjectURL(item.photo.originalUrl)
  }
}

function reset() {
  items.value.forEach((item) => {
    stopJob(item.key)
    revoke(item)
  })
  items.value = []
  selectedKey.value = null
  notice.value = ''
  swap.value = null
  draft.caption = ''
  draft.visibility = 'public'
  draft.sensitive = false
  draft.spoiler = ''
  draft.comments = true
  draft.place = null
  draft.collectionIds = []
  draft.camera = true
  draft.quote = null
  draft.quotePolicy = 'default'
  draft.language = null
  draft.license = null
  draft.localOnly = false
  draft.protectComments = false
  draft.commentPolicy = 'followers'
  draft.hideNewAccounts = false
  draft.circle = null
  draft.circleAudience = 'members'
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
    openQuote: (status: Status) => {
      draft.quote = status.reblog ?? status
      isOpen.value = true
    },
    openCircle: (circle: Circle) => {
      draft.visibility = 'circle'
      draft.circle = circle
      isOpen.value = true
    },
    close: () => {
      isOpen.value = false
    },
  }
}

export function useCompose() {
  const queryClient = useQueryClient()
  const posting = usePostingLanguage()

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
      sharing.value = true
      try {
        return await share()
      } finally {
        sharing.value = false
      }
    },
    onSuccess: (status) => {
      const quoted = draft.quote?.id ?? null
      reset()
      if (quoted) {
        queryClient.invalidateQueries({ queryKey: keys.quotes(quoted) })
      }
      const added = addOwnPost(queryClient, status)
      queryClient.invalidateQueries({
        queryKey: keys.timelines(),
        predicate: (query) => !added.includes(query.queryKey[keys.timelines().length] as OwnFeed),
      })
      queryClient.invalidateQueries({ queryKey: keys.accounts() })
      queryClient.invalidateQueries({ queryKey: keys.collections() })
      queryClient.invalidateQueries({ queryKey: keys.recentHashtags() })
      if (status.circle) {
        queryClient.invalidateQueries({ queryKey: keys.circleList() })
      }
    },
  })

  async function share() {
    await uploadPending()
    if (items.value.some((item) => item.state === 'error')) {
      throw new Error('A photo could not be uploaded. Try again or remove it.')
    }

    const ready = items.value.filter((item) => item.state === 'ready' && item.mediaId)

    await Promise.all(
      ready.flatMap((item) => {
        const fields: { description?: string; focus?: string } = {}
        if (item.alt.trim()) {
          fields.description = item.alt.trim()
        }
        if (item.photo && !sameFocus(item.photo.focus, item.photo.sentFocus)) {
          fields.focus = focusParam(item.photo.focus)
        }
        return Object.keys(fields).length ? [updateMedia(item.mediaId as string, fields)] : []
      }),
    )

    const photos = ready.filter((item) => item.kind === 'image')
    const keyOf = new Map(photos.map((item) => [item.mediaId as string, item.key]))
    await camera.save(
      photos.map((item) => item.mediaId as string),
      draft.camera ? null : true,
      (id) => keyOf.get(id) ?? id,
    )

    const create = ready.length > 1 && photos.length < ready.length ? createMixedStatus : createStatus
    const language = draft.language ?? (await languageFor(draft.caption, posting.value))

    const base = {
      status: draft.caption.trim(),
      media_ids: ready.map((item) => item.mediaId as string),
      sensitive: draft.sensitive,
      ...(draft.sensitive && draft.spoiler.trim() ? { spoiler_text: draft.spoiler.trim() } : {}),
      comments_disabled: !draft.comments,
      ...(draft.place ? { place_id: draft.place.id } : {}),
      ...(draft.license && ready.length ? { license: draft.license } : {}),
      language,
    }

    if (draft.visibility === 'circle' && draft.circle) {
      return create({
        ...base,
        visibility: 'circle',
        circle_id: draft.circle.id,
        circle_audience: draft.circleAudience,
      })
    }

    const circlePolicy = draft.commentPolicy === 'circle'

    return create({
      ...base,
      visibility: draft.visibility,
      ...(draft.collectionIds.length > 0 ? { collection_ids: [...draft.collectionIds] } : {}),
      ...(draft.quote ? { quoted_status_id: draft.quote.id } : {}),
      ...(draft.quotePolicy !== 'default' ? { quote_approval_policy: draft.quotePolicy } : {}),
      ...(draft.localOnly || draft.quote?.local_only ? { local_only: true } : {}),
      ...(draft.protectComments && draft.visibility !== 'private'
        ? {
            protected_comments: true,
            comment_policy: draft.commentPolicy,
            hide_new_accounts: draft.hideNewAccounts,
            ...(circlePolicy && draft.circle ? { circle_id: draft.circle.id } : {}),
          }
        : {}),
    })
  }

  return {
    items,
    selected,
    selectedIndex,
    selectedKey,
    draft,
    notice,
    swap,
    isEmpty,
    isUploading,
    isOptimizing,
    hasFailed,
    maxCollections: MAX_COLLECTIONS,
    addFiles,
    takeSwap,
    dropSwap,
    moveItem,
    removeItem,
    retry,
    applyVideoEdits,
    applyPhotoEdits,
    setPhotoFocus,
    photoExif,
    readCameras,
    sharing,
    uploadRules: () => ({ maxBytes, allowedTypes }),
    reset,
    toggleCollection,
    publish,
    camera,
  }
}
