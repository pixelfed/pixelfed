import { computed, onBeforeUnmount, ref } from 'vue'
import { useGroupsConfig } from '@/composables/useGroups'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { readCameraExif } from '@/lib/exif'
import { getErrorMessage } from '@/lib/http'
import type { PhotoEdits } from '@/lib/photoEdits'
import { canFit, fitPhoto, fittedNotice, needsFit, tooLargeMessage } from '@/lib/photoFit'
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
  uploadableTypes,
  VideoTooLargeError,
  type VideoEdits,
  type VideoInfo,
} from '@/lib/videoTools'
import { GROUP_MAX_MEDIA, GROUP_PHOTO_TYPES, GROUP_PHOTO_TYPES_TEXT } from '@/utils/groups'

export interface GroupMediaDraft {
  key: string
  kind: 'image' | 'video'
  original: File
  file: File
  previewUrl: string
  originalUrl: string
  alt: string
  state: 'ready' | 'checking' | 'optimizing' | 'error'
  progress: number
  error: string
  photo: { edits: PhotoEdits | null; exif: Uint8Array | null | undefined; fitted: File | null } | null
  video: { info: VideoInfo | null; edits: VideoEdits | null; problem: 'too-long' | 'unsupported' | null } | null
}

interface Bounds {
  room?: () => number
  videoRoom?: () => number
}

let counter = 0

export function canEditDraft(draft: GroupMediaDraft): boolean {
  if (draft.video) {
    return !!draft.video.info && draft.state !== 'checking' && draft.video.problem !== 'unsupported'
  }
  return draft.original.type !== 'image/gif'
}

export function draftClock(draft: GroupMediaDraft): string {
  const info = draft.video?.info
  if (!info) {
    return ''
  }
  return formatClock((draft.video?.edits?.end ?? info.duration) - (draft.video?.edits?.start ?? 0))
}

export function useGroupMediaDrafts(bounds: Bounds = {}) {
  const site = useSiteConfig()
  const groups = useGroupsConfig()

  const drafts = ref<GroupMediaDraft[]>([])
  const failure = ref('')
  const notice = ref('')
  const jobs = new Map<string, { run: number; abort: AbortController }>()

  const maxBytes = computed(
    () => (groups.data.value?.limits.photo ?? site.config.value?.uploader?.max_photo_size ?? 15000) * 1024,
  )
  const limit = computed(() => groups.data.value?.limits.media ?? GROUP_MAX_MEDIA)
  const videoLimit = computed(() => groups.data.value?.limits.videos ?? 0)
  const types = computed(() => groups.data.value?.media_types ?? GROUP_PHOTO_TYPES)
  const photoTypes = computed(() => types.value.filter((type) => type.startsWith('image/')))
  const videoTypes = computed(() =>
    videoLimit.value > 0 ? types.value.filter((type) => type.startsWith('video/')) : [],
  )
  const takesVideo = computed(() => videoTypes.value.length > 0)
  const accept = computed(() => [...photoTypes.value, ...uploadableTypes(videoTypes.value)])
  const nouns = computed(() => (takesVideo.value ? 'photos and videos' : 'photos'))

  const working = computed(
    () => drafts.value.find((draft) => draft.state === 'checking' || draft.state === 'optimizing') ?? null,
  )
  const busy = computed(() => working.value !== null)
  const failed = computed(() => drafts.value.find((draft) => draft.state === 'error') ?? null)
  const videoCount = computed(() => drafts.value.filter((draft) => draft.kind === 'video').length)
  const hasCamera = computed(() => drafts.value.some((draft) => !!draft.photo?.exif))

  function room(): number {
    return bounds.room?.() ?? limit.value
  }

  function videoRoom(): number {
    return bounds.videoRoom?.() ?? videoLimit.value
  }

  function find(key: string) {
    return drafts.value.find((draft) => draft.key === key)
  }

  function start(key: string): number {
    const previous = jobs.get(key)
    previous?.abort.abort()
    const run = (previous?.run ?? 0) + 1
    jobs.set(key, { run, abort: new AbortController() })
    return run
  }

  function stop(key: string) {
    jobs.get(key)?.abort.abort()
    jobs.delete(key)
  }

  function current(key: string, run: number): boolean {
    return jobs.get(key)?.run === run
  }

  function revoke(draft: GroupMediaDraft) {
    URL.revokeObjectURL(draft.previewUrl)
    if (draft.originalUrl !== draft.previewUrl) {
      URL.revokeObjectURL(draft.originalUrl)
    }
  }

  function playable(type: string): boolean {
    return uploadableTypes(videoTypes.value).includes(type)
  }

  function takes(file: File): boolean {
    return file.type.startsWith('video/') ? playable(file.type) : photoTypes.value.includes(file.type)
  }

  function videoRule(): string {
    const most = videoLimit.value
    return most === 1 ? 'A post can have one video.' : `A post can have up to ${most} videos.`
  }

  function add(files: File[]): string[] {
    failure.value = ''
    notice.value = ''
    const added: string[] = []

    for (const file of files) {
      const video = file.type.startsWith('video/')

      if (drafts.value.length >= room()) {
        failure.value = `A post can have up to ${limit.value} ${nouns.value}.`
        break
      }
      if (video && !takesVideo.value) {
        failure.value = 'Videos can’t be posted here.'
        continue
      }
      if (video && !playable(file.type)) {
        failure.value = CONVERTIBLE_VIDEO_TYPES.includes(file.type)
          ? 'This browser can’t convert that video. Try an MP4.'
          : 'Videos must be MP4.'
        continue
      }
      if (video && videoCount.value >= videoRoom()) {
        failure.value = videoRule()
        continue
      }
      if (!video && !photoTypes.value.includes(file.type)) {
        failure.value = `Photos must be ${GROUP_PHOTO_TYPES_TEXT}.`
        continue
      }

      const oversized = !video && needsFit(file, maxBytes.value)
      if (oversized && !canFit(file, photoTypes.value)) {
        failure.value = tooLargeMessage(file, maxBytes.value)
        continue
      }

      const url = URL.createObjectURL(file)
      const key = `draft-${++counter}`
      drafts.value.push({
        key,
        kind: video ? 'video' : 'image',
        original: file,
        file,
        previewUrl: url,
        originalUrl: url,
        alt: '',
        state: video ? 'checking' : oversized ? 'optimizing' : 'ready',
        progress: 0,
        error: '',
        photo: video ? null : { edits: null, exif: undefined, fitted: null },
        video: video ? { info: null, edits: null, problem: null } : null,
      })
      added.push(key)

      if (video) {
        void prepareVideo(key)
      } else if (oversized) {
        void fit(key)
      } else {
        void exif(key)
      }
    }

    return added
  }

  async function exif(key: string): Promise<Uint8Array | null> {
    const draft = find(key)
    if (!draft?.photo) {
      return null
    }
    if (draft.photo.exif !== undefined) {
      return draft.photo.exif
    }
    const block = await readCameraExif(draft.original)
    const fresh = find(key)
    if (fresh?.photo) {
      fresh.photo.exif = block
    }
    return block
  }

  async function fit(key: string) {
    const run = start(key)
    const signal = jobs.get(key)?.abort.signal as AbortSignal
    const draft = find(key)
    if (!draft?.photo) {
      return
    }

    draft.state = 'optimizing'
    draft.progress = 0
    draft.error = ''

    try {
      const block = await exif(key)
      const fitted = await fitPhoto(
        draft.original,
        { maxBytes: maxBytes.value, allowedTypes: photoTypes.value },
        {
          exif: block,
          signal,
          onProgress: (fraction) => {
            if (current(key, run)) {
              draft.progress = fraction
            }
          },
        },
      )
      if (!current(key, run) || !draft.photo) {
        return
      }
      draft.photo.fitted = fitted.file
      if (!draft.photo.edits) {
        draft.file = fitted.file
        notice.value = fittedNotice(fitted, maxBytes.value)
      }
      if (draft.state === 'optimizing') {
        draft.state = 'ready'
        draft.progress = 0
      }
    } catch (error) {
      if (signal.aborted || !current(key, run) || draft.state !== 'optimizing') {
        return
      }
      draft.state = 'error'
      draft.error = getErrorMessage(error, 'This photo could not be optimized.')
    }
  }

  function videoNotice(draft: GroupMediaDraft, info: VideoInfo, to: number): string {
    if (draft.original.size > maxBytes.value) {
      return `Your video was ${formatBytes(draft.original.size)}, so it was optimized to ${formatBytes(to)} to fit the ${formatBytes(maxBytes.value)} limit.`
    }
    if (!info.compatible || !videoTypes.value.includes(draft.original.type)) {
      return `Your video was converted to MP4 (${formatBytes(to)}) so it plays everywhere.`
    }
    return `Your video was optimized to ${formatBytes(to)}.`
  }

  async function prepareVideo(key: string) {
    const run = start(key)
    const signal = jobs.get(key)?.abort.signal as AbortSignal
    const draft = find(key)
    if (!draft?.video) {
      return
    }

    const fail = (problem: 'too-long' | 'unsupported' | null, message: string) => {
      draft.state = 'error'
      draft.error = message
      if (draft.video) {
        draft.video.problem = problem
      }
    }
    const keep = () => {
      draft.file = draft.original
      draft.state = 'ready'
      draft.progress = 0
    }

    draft.state = 'checking'
    draft.progress = 0
    draft.error = ''
    draft.video.problem = null

    const most = maxBytes.value
    const allowed = videoTypes.value

    try {
      const info = draft.video.info ?? (await inspectVideo(draft.original))
      if (!current(key, run) || !draft.video) {
        return
      }
      draft.video.info = info
      const chosen = draft.video.edits ?? defaultEdits(info)

      if (!needsEncode(draft.original, info, chosen, most, allowed)) {
        return keep()
      }

      if (!(await canOptimizeVideo())) {
        if (!current(key, run)) {
          return
        }
        if (
          allowed.includes(draft.original.type) &&
          info.compatible &&
          draft.original.size <= most &&
          !isEdited(info, chosen)
        ) {
          return keep()
        }
        return fail(
          'unsupported',
          draft.original.size > most
            ? `This video is ${formatBytes(draft.original.size)} and the limit is ${formatBytes(most)}. Try a recent Chrome, Edge, Safari or Firefox, or pick a smaller video.`
            : 'This browser can’t convert this video. Try a recent Chrome, Edge, Safari or Firefox.',
        )
      }

      const quality = draft.video.edits ? chosen.quality : autoQuality(info, chosen, most)
      const plan = quality ? planVideo(info, { ...chosen, quality }, quality, most) : null
      if (!plan || !plan.fits) {
        const smallest = planVideo(info, chosen, 'smaller', most)
        return fail(
          'too-long',
          `At the smallest size this video is about ${formatBytes(smallest.minBytes)}. Trim it to about ${formatClock(Math.floor(smallest.maxDuration))} or less to fit ${formatBytes(most)}.`,
        )
      }

      draft.state = 'optimizing'
      const output = await encodeVideo(
        draft.original,
        { ...chosen, quality: plan.quality },
        plan,
        most,
        (fraction) => {
          if (current(key, run)) {
            draft.progress = fraction
          }
        },
        signal,
      )
      if (!current(key, run) || !draft.video) {
        return
      }
      draft.file = output
      draft.state = 'ready'
      draft.progress = 0
      if (!draft.video.edits) {
        notice.value = videoNotice(draft, info, output.size)
      }
    } catch (error) {
      if (signal.aborted || !current(key, run)) {
        return
      }
      if (error instanceof VideoTooLargeError) {
        return fail('too-long', `This video is still over ${formatBytes(most)} after optimizing. Trim it shorter.`)
      }
      if (
        allowed.includes(draft.original.type) &&
        draft.video?.info?.compatible !== false &&
        draft.original.size <= most &&
        !draft.video?.edits
      ) {
        return keep()
      }
      fail(null, getErrorMessage(error, 'This video could not be prepared.'))
    }
  }

  function applyPhoto(key: string, edits: PhotoEdits | null, file: File | null) {
    const draft = find(key)
    const photo = draft?.photo
    if (!draft || !photo) {
      return
    }
    if (draft.previewUrl !== draft.originalUrl) {
      URL.revokeObjectURL(draft.previewUrl)
    }
    if (edits && file) {
      stop(key)
      draft.file = file
      draft.previewUrl = URL.createObjectURL(file)
      photo.edits = edits
    } else {
      draft.file = photo.fitted ?? draft.original
      draft.previewUrl = draft.originalUrl
      photo.edits = null
    }
    draft.state = 'ready'
    draft.progress = 0
    draft.error = ''
    if (!photo.edits && !photo.fitted && needsFit(draft.original, maxBytes.value)) {
      void fit(key)
    }
  }

  function applyVideo(key: string, edits: VideoEdits) {
    const draft = find(key)
    if (!draft?.video) {
      return
    }
    draft.video.edits = { ...edits }
    void prepareVideo(key)
  }

  function retry(key: string) {
    const draft = find(key)
    if (draft?.video) {
      void prepareVideo(key)
    } else if (draft?.photo) {
      void fit(key)
    }
  }

  function move(from: number, to: number) {
    const list = [...drafts.value]
    if (from < 0 || from >= list.length || to < 0 || to >= list.length || from === to) {
      return
    }
    const [draft] = list.splice(from, 1)
    list.splice(to, 0, draft)
    drafts.value = list
  }

  function remove(key: string) {
    const draft = find(key)
    if (!draft) {
      return
    }
    stop(key)
    revoke(draft)
    drafts.value = drafts.value.filter((item) => item.key !== key)
  }

  function reset() {
    drafts.value.forEach((draft) => {
      stop(draft.key)
      revoke(draft)
    })
    drafts.value = []
    failure.value = ''
    notice.value = ''
  }

  onBeforeUnmount(reset)

  return {
    drafts,
    failure,
    notice,
    busy,
    working,
    failed,
    hasCamera,
    maxBytes,
    limit,
    videoLimit,
    photoTypes,
    videoTypes,
    takesVideo,
    accept,
    nouns,
    find,
    takes,
    add,
    exif,
    applyPhoto,
    applyVideo,
    retry,
    move,
    remove,
    reset,
  }
}

export type GroupMediaDrafts = ReturnType<typeof useGroupMediaDrafts>
