import { BlobReader, BlobWriter, TextWriter, ZipReader, type Entry, type FileEntry } from '@zip.js/zip.js'
import { onBeforeUnmount, ref, shallowRef } from 'vue'
import { submitImportPosts, uploadImportMedia, type ImportConfig, type InstagramPost } from '@/api/import'
import { i18n } from '@/i18n'

const POST_INDEXES = [
  'content/posts_1.json',
  'your_instagram_activity/content/posts_1.json',
  'your_instagram_activity/media/posts_1.json',
]

const MEDIA_PREFIXES = ['media/posts/', 'media/other/']

const MIME_TYPES: Record<string, string> = {
  png: 'image/png',
  jpg: 'image/jpeg',
  jpeg: 'image/jpeg',
  webp: 'image/webp',
  mp4: 'video/mp4',
}

const UPLOAD_CHUNK = 10

export type ImportPhase = 'idle' | 'reading' | 'selecting' | 'uploading' | 'done'

export interface ImportCandidate {
  key: string
  post: InstagramPost
  preview: string | null
  isVideo: boolean
  takenAt: number | null
}

function extension(path: string): string {
  return path.split('.').pop()?.toLowerCase() ?? ''
}

function isFile(entry: Entry): entry is FileEntry {
  return !entry.directory
}

function fixEncoding(text: string): string {
  const replaced = text.replace(/\\u00([a-f0-9]{2})/g, (match) => String.fromCharCode(parseInt(match.slice(2), 16)))
  const bytes = Uint8Array.from(Array.from(replaced, (char) => char.charCodeAt(0) & 0xff))
  return new TextDecoder().decode(bytes)
}

export function safeImportFilename(path: string): string {
  const base = path.split('/').pop() ?? path
  const dot = base.lastIndexOf('.')
  const name = dot > 0 ? base.slice(0, dot) : base
  const ext = dot > 0 ? base.slice(dot + 1) : ''
  return `${name.replace(/[^a-zA-Z0-9_.-]/g, '_')}.${ext}`
}

export function useInstagramImport() {
  const phase = ref<ImportPhase>('idle')
  const error = ref('')
  const fileName = ref('')
  const candidates = shallowRef<ImportCandidate[]>([])
  const selected = ref<Set<string>>(new Set())
  const progress = ref({ done: 0, total: 0 })
  const result = ref<{ message: string; errors: string[] } | null>(null)

  let reader: ZipReader<Blob> | null = null
  let files = new Map<string, FileEntry>()
  let previews: string[] = []

  function releasePreviews() {
    previews.forEach((url) => URL.revokeObjectURL(url))
    previews = []
  }

  async function closeReader() {
    if (reader) {
      await reader.close().catch(() => undefined)
      reader = null
    }
  }

  async function reset() {
    releasePreviews()
    await closeReader()
    files = new Map()
    candidates.value = []
    selected.value = new Set()
    progress.value = { done: 0, total: 0 }
    result.value = null
    error.value = ''
    fileName.value = ''
    phase.value = 'idle'
  }

  async function read(file: File, config: ImportConfig, existing: string[]) {
    await reset()
    fileName.value = file.name
    phase.value = 'reading'

    try {
      reader = new ZipReader(new BlobReader(file))
      const entries = (await reader.getEntries()).filter(isFile)
      files = new Map(entries.map((entry) => [entry.filename, entry]))

      const index = POST_INDEXES.map((path) => files.get(path)).find(Boolean)
      if (!index) {
        throw new Error(i18n.global.t('webui.settings.import.not_instagram_export'))
      }

      const raw = await index.getData(new TextWriter())
      let posts = JSON.parse(fixEncoding(raw)) as InstagramPost | InstagramPost[]
      if (!Array.isArray(posts)) {
        posts = [posts]
      }

      const allowed = ['png', 'jpg', 'jpeg']
      if (config.allow_image_webp) {
        allowed.push('webp')
      }
      if (config.allow_video_posts) {
        allowed.push('mp4')
      }
      const done = new Set(existing)

      const usable = posts
        .map((post) => {
          const media = (post.media ?? []).filter(
            (item) =>
              typeof item.uri === 'string' &&
              allowed.includes(extension(item.uri)) &&
              MEDIA_PREFIXES.some((prefix) => item.uri.startsWith(prefix)) &&
              files.has(item.uri),
          )
          if (media.length === 1 && (post.media?.length ?? 0) > 1 && post.title && !media[0].title) {
            media[0] = { ...media[0], title: post.title }
          }
          return { ...post, media }
        })
        .filter((post) => post.media.length > 0 && !done.has(post.media[0].uri))

      candidates.value = usable.map((post) => ({
        key: post.media[0].uri,
        post,
        preview: null,
        isVideo: extension(post.media[0].uri) === 'mp4',
        takenAt: post.media[0].creation_timestamp ?? post.creation_timestamp ?? null,
      }))
      phase.value = 'selecting'
      loadPreviews()
    } catch (cause) {
      await closeReader()
      error.value =
        cause instanceof Error && cause.message ? cause.message : i18n.global.t('webui.settings.import.read_failed')
      phase.value = 'idle'
    }
  }

  async function loadPreviews() {
    const list = candidates.value
    for (let index = 0; index < list.length; index++) {
      const candidate = list[index]
      if (candidate.isVideo || phase.value !== 'selecting' || candidates.value !== list) {
        continue
      }
      const entry = files.get(candidate.key)
      if (!entry) {
        continue
      }
      try {
        const blob = await entry.getData(new BlobWriter(MIME_TYPES[extension(candidate.key)]))
        const url = URL.createObjectURL(blob)
        previews.push(url)
        if (candidates.value !== list) {
          return
        }
        const next = [...candidates.value]
        next[index] = { ...candidate, preview: url }
        candidates.value = next
      } catch {
        continue
      }
    }
  }

  function toggle(key: string, limit: number): boolean {
    const next = new Set(selected.value)
    if (next.has(key)) {
      next.delete(key)
    } else {
      if (next.size >= limit) {
        return false
      }
      next.add(key)
    }
    selected.value = next
    return true
  }

  function selectFirst(limit: number) {
    selected.value = new Set(candidates.value.slice(0, limit).map((candidate) => candidate.key))
  }

  function clear() {
    selected.value = new Set()
  }

  async function start() {
    const chosen = candidates.value.filter((candidate) => selected.value.has(candidate.key))
    const media = chosen.flatMap((candidate) => candidate.post.media.map((item) => item.uri))
    if (!chosen.length) {
      return
    }

    phase.value = 'uploading'
    error.value = ''
    progress.value = { done: 0, total: media.length }

    try {
      for (let offset = 0; offset < media.length; offset += UPLOAD_CHUNK) {
        const batch: File[] = []
        for (const uri of media.slice(offset, offset + UPLOAD_CHUNK)) {
          const entry = files.get(uri)
          if (!entry) {
            continue
          }
          const blob = await entry.getData(new BlobWriter(MIME_TYPES[extension(uri)]))
          const name = safeImportFilename(uri)
          batch.push(new File([blob], name, { type: blob.type }))
        }
        if (batch.length) {
          await uploadImportMedia(batch)
        }
        progress.value = { done: Math.min(media.length, offset + UPLOAD_CHUNK), total: media.length }
      }

      const response = await submitImportPosts(
        chosen.map(({ post }) => ({
          title: post.title ?? undefined,
          creation_timestamp: post.creation_timestamp ?? undefined,
          uri: post.uri ?? undefined,
          media: post.media,
        })),
      )
      result.value = { message: response.msg, errors: response.errors ?? [] }
      releasePreviews()
      await closeReader()
      phase.value = 'done'
    } catch (cause) {
      error.value = cause instanceof Error ? cause.message : i18n.global.t('webui.settings.import.did_not_finish_short')
      phase.value = 'selecting'
      throw cause
    }
  }

  onBeforeUnmount(() => {
    releasePreviews()
    closeReader()
  })

  return {
    phase,
    error,
    fileName,
    candidates,
    selected,
    progress,
    result,
    read,
    toggle,
    selectFirst,
    clear,
    start,
    reset,
  }
}
