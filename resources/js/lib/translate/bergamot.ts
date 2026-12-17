import { http } from '@/lib/http'
import { baseLanguage } from '@/lib/languages'

const MOZILLA_RECORDS = 'https://firefox.settings.services.mozilla.com/v1/buckets/main/collections'
const MOZILLA_FILES = 'https://firefox-settings-attachments.cdn.mozilla.net/'
const WASM_MAJOR = 4
const MODEL_MAJOR = 3
const IDLE_MS = 90_000
const UNKEPT_IDLE_MS = 600_000
const WORKER_URL = '/bergamot/engine-worker.js'

export const MODEL_CACHE = 'pixelfed-translation-models-v1'

export type TranslationSource = 'server' | 'mozilla'
export type TranslationErrorCode = 'download' | 'storage' | 'engine'

export class TranslationError extends Error {
  constructor(
    message: string,
    readonly code?: TranslationErrorCode,
  ) {
    super(message)
  }
}

export class TranslationCancelled extends Error {}

interface RemoteRecord {
  id: string
  name: string
  version: string
  fileType?: string
  sourceLanguage?: string
  targetLanguage?: string
  variant?: string
  filter_expression?: string
  decompressedHash?: string
  decompressedSize?: number
  attachment: { hash: string; size: number; filename: string; location: string }
}

export interface ModelFile {
  name: string
  fileType: string
  urls: string[]
  hash: string
  size: number
  decompressedHash?: string
  decompressedSize?: number
}

export interface PairModel {
  from: string
  to: string
  modelName: string
  files: ModelFile[]
}

interface Catalog {
  wasm: ModelFile
  pairs: Map<string, PairModel>
}

export interface Progress {
  loaded: number
  total: number
  host: string | null
}

export function bergamotLanguage(code: string): string {
  const [primary, sub = ''] = code.split('-')
  const base = primary.toLowerCase()
  if (base === 'zh') {
    return ['TW', 'HK', 'MO', 'Hant'].includes(sub) ? 'zh-Hant' : 'zh-Hans'
  }
  if (base === 'no') {
    return 'nb'
  }
  if (base === 'fil') {
    return 'tl'
  }
  return base
}

export function fromBergamot(code: string): string {
  if (code === 'zh-Hans') {
    return 'zh'
  }
  if (code === 'zh-Hant') {
    return 'zh-TW'
  }
  return baseLanguage(code)
}

function compareVersions(a: string, b: string): number {
  const parse = (v: string) =>
    v.split('.').map((part) => {
      const m = part.match(/^(\d+)(.*)$/)
      return m ? [Number(m[1]), m[2] ? -1 : 0] : [0, 0]
    })
  const x = parse(a)
  const y = parse(b)
  for (let i = 0; i < Math.max(x.length, y.length); i++) {
    const [xn, xs] = x[i] ?? [0, 0]
    const [yn, ys] = y[i] ?? [0, 0]
    if (xn !== yn) {
      return xn - yn
    }
    if (xs !== ys) {
      return xs - ys
    }
  }
  return 0
}

const major = (v: string) => Number.parseInt(v, 10)

function isPhone(): boolean {
  return /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent)
}

function applies(expr: string | undefined): boolean {
  if (!expr) {
    return true
  }
  if (/env\.appinfo\.OS\s*==\s*['"]Android['"]/.test(expr)) {
    return isPhone()
  }
  if (/env\.appinfo\.OS\s*!=\s*['"]Android['"]/.test(expr)) {
    return !isPhone()
  }
  return false
}

function toFile(record: RemoteRecord, server: boolean): ModelFile {
  return {
    name: record.attachment.filename || record.name,
    fileType: record.fileType ?? 'wasm',
    urls: [
      ...(server ? [`/api/v1.2/translation/files/${record.attachment.hash}`] : []),
      `${MOZILLA_FILES}${record.attachment.location}`,
    ],
    hash: record.attachment.hash,
    size: record.attachment.size,
    decompressedHash: record.decompressedHash,
    decompressedSize: record.decompressedSize,
  }
}

function buildCatalog(wasmRecords: RemoteRecord[], modelRecords: RemoteRecord[], server: boolean): Catalog {
  const wasm = wasmRecords
    .filter((r) => r.name === 'bergamot-translator' && major(r.version) === WASM_MAJOR && applies(r.filter_expression))
    .toSorted((a, b) => compareVersions(b.version, a.version))[0]
  if (!wasm) {
    throw new TranslationError('No compatible translation engine is published', 'download')
  }

  const groups = new Map<string, RemoteRecord[]>()
  for (const record of modelRecords) {
    if (!record.sourceLanguage || !record.targetLanguage || record.variant) {
      continue
    }
    if (major(record.version) !== MODEL_MAJOR || !applies(record.filter_expression)) {
      continue
    }
    const key = `${record.sourceLanguage}>${record.targetLanguage}`
    groups.set(key, [...(groups.get(key) ?? []), record])
  }

  const pairs = new Map<string, PairModel>()
  for (const [key, records] of groups) {
    const model = records
      .filter((r) => r.fileType === 'model')
      .toSorted((a, b) => compareVersions(b.version, a.version))[0]
    if (model?.sourceLanguage && model.targetLanguage) {
      pairs.set(key, {
        from: model.sourceLanguage,
        to: model.targetLanguage,
        modelName: model.name,
        files: records.filter((r) => r.version === model.version).map((r) => toFile(r, server)),
      })
    }
  }
  return { wasm: toFile(wasm, server), pairs }
}

async function mozillaJson<T>(url: string): Promise<T> {
  const res = await fetch(url, { credentials: 'omit', referrerPolicy: 'no-referrer' })
  if (!res.ok) {
    throw new TranslationError(`HTTP ${res.status}`, 'download')
  }
  return (await res.json()) as T
}

let source: TranslationSource = 'server'
let catalog: Promise<Catalog> | null = null

export function setTranslationSource(next: TranslationSource): void {
  if (next !== source) {
    source = next
    catalog = null
  }
}

export function loadCatalog(): Promise<Catalog> {
  catalog ??= (async () => {
    if (source === 'server') {
      const fromServer = await http
        .get<{ wasm: RemoteRecord[]; models: RemoteRecord[] }>('/api/v1.2/translation/catalog')
        .then(({ data }) => buildCatalog(data.wasm, data.models, true))
        .catch(() => null)
      if (fromServer) {
        return fromServer
      }
    }
    const [wasm, models] = await Promise.all([
      mozillaJson<{ data: RemoteRecord[] }>(`${MOZILLA_RECORDS}/translations-wasm-v2/records`),
      mozillaJson<{ data: RemoteRecord[] }>(`${MOZILLA_RECORDS}/translations-models-v2/records`),
    ])
    return buildCatalog(wasm.data, models.data, false)
  })()
  catalog.catch(() => {
    catalog = null
  })
  return catalog
}

export const routeKey = (route: PairModel[]) => route.map((p) => `${p.from}>${p.to}`).join('|')

export async function bergamotRoute(from: string, to: string): Promise<PairModel[] | null> {
  let cat: Catalog
  try {
    cat = await loadCatalog()
  } catch {
    return null
  }
  const s = bergamotLanguage(from)
  const t = bergamotLanguage(to)
  if (s === t) {
    return null
  }
  const direct = cat.pairs.get(`${s}>${t}`)
  if (direct) {
    return [direct]
  }
  const first = cat.pairs.get(`${s}>en`)
  const second = cat.pairs.get(`en>${t}`)
  return s !== 'en' && t !== 'en' && first && second ? [first, second] : null
}

const cacheKey = (hash: string) => `${location.origin}/__translation-models/${hash}`

export async function bytesToDownload(route: PairModel[]): Promise<number> {
  if (loadedRoute === routeKey(route)) {
    return 0
  }
  const cat = await loadCatalog()
  if (typeof caches === 'undefined') {
    return [cat.wasm, ...route.flatMap((p) => p.files)].reduce((sum, f) => sum + f.size, 0)
  }
  const cache = await caches.open(MODEL_CACHE)
  let total = 0
  for (const file of [cat.wasm, ...route.flatMap((p) => p.files)]) {
    if (!(await cache.match(cacheKey(file.hash)))) {
      total += file.size
    }
  }
  return total
}

interface Pending {
  resolve: (value: unknown) => void
  reject: (error: Error) => void
  onProgress?: (progress: Progress) => void
}

interface WorkerReply {
  id: number
  type: 'progress' | 'done' | 'error' | 'unkept'
  result?: unknown
  message?: string
  code?: TranslationErrorCode
  loaded?: number
  total?: number
  host?: string
}

let worker: Worker | null = null
let loadedRoute = ''
let unkept = false
let seq = 0
const pending = new Map<number, Pending>()
let idleTimer: ReturnType<typeof setTimeout> | null = null

function stopWorker(reason: Error): void {
  worker?.terminate()
  worker = null
  loadedRoute = ''
  for (const p of pending.values()) {
    p.reject(reason)
  }
  pending.clear()
}

export function cancelTranslation(): void {
  stopWorker(new TranslationCancelled('Cancelled'))
}

function armIdle(): void {
  if (idleTimer) {
    clearTimeout(idleTimer)
  }
  idleTimer = setTimeout(
    () => {
      if (!pending.size) {
        stopWorker(new TranslationCancelled('Idle'))
      }
    },
    unkept ? UNKEPT_IDLE_MS : IDLE_MS,
  )
}

function call<T>(message: Record<string, unknown>, onProgress?: Pending['onProgress']): Promise<T> {
  if (!worker) {
    worker = new Worker(WORKER_URL)
    worker.onmessage = (event: MessageEvent<WorkerReply>) => {
      const p = pending.get(event.data.id)
      if (event.data.type === 'unkept') {
        unkept = true
        return
      }
      if (!p) {
        return
      }
      if (event.data.type === 'progress') {
        p.onProgress?.({ loaded: event.data.loaded ?? 0, total: event.data.total ?? 0, host: event.data.host ?? null })
        return
      }
      pending.delete(event.data.id)
      if (event.data.type === 'done') {
        p.resolve(event.data.result)
      } else {
        p.reject(new TranslationError(event.data.message || 'Translation failed', event.data.code))
      }
    }
    worker.onerror = () => stopWorker(new TranslationError('The translation engine stopped', 'engine'))
  }
  const id = ++seq
  const target = worker
  return new Promise<T>((resolve, reject) => {
    pending.set(id, { resolve: resolve as (value: unknown) => void, reject, onProgress })
    target.postMessage({ id, ...message })
  })
}

export async function bergamotTranslate(
  route: PairModel[],
  texts: string[],
  onProgress?: (progress: Progress) => void,
): Promise<string[]> {
  const key = routeKey(route)
  if (idleTimer) {
    clearTimeout(idleTimer)
  }
  try {
    if (loadedRoute !== key) {
      const cat = await loadCatalog()
      await call(
        {
          type: 'load',
          wasm: { ...cat.wasm, urls: [...cat.wasm.urls] },
          route: route.map((p) => ({ ...p, files: p.files.map((f) => ({ ...f, urls: [...f.urls] })) })),
        },
        onProgress,
      )
      loadedRoute = key
    }
    return await call<string[]>({ type: 'translate', texts })
  } finally {
    armIdle()
  }
}

export interface DownloadedModel {
  key: string
  from?: string
  to?: string
  bytes: number
  hashes: string[]
  downloadedAt: string | null
}

export async function listDownloads(): Promise<DownloadedModel[]> {
  if (typeof caches === 'undefined') {
    return []
  }
  const cache = await caches.open(MODEL_CACHE)
  const requests = await cache.keys()
  if (!requests.length) {
    return []
  }
  let cat: Catalog | null = null
  try {
    cat = await loadCatalog()
  } catch {
    cat = null
  }
  const byHash = new Map<string, { key: string; from?: string; to?: string }>()
  if (cat) {
    byHash.set(cat.wasm.hash, { key: 'engine' })
    for (const [key, p] of cat.pairs) {
      for (const f of p.files) {
        byHash.set(f.hash, { key, from: fromBergamot(p.from), to: fromBergamot(p.to) })
      }
    }
  }
  const groups = new Map<string, DownloadedModel>()
  for (const request of requests) {
    const hash = request.url.split('/').pop() ?? ''
    const res = await cache.match(request)
    const bytes = Number(res?.headers.get('content-length')) || 0
    const at = res?.headers.get('x-downloaded-at') ?? null
    const owner = byHash.get(hash) ?? { key: 'other' }
    const group = groups.get(owner.key) ?? { ...owner, bytes: 0, hashes: [], downloadedAt: null }
    group.bytes += bytes
    group.hashes.push(hash)
    if (at && (!group.downloadedAt || at > group.downloadedAt)) {
      group.downloadedAt = at
    }
    groups.set(owner.key, group)
  }
  return [...groups.values()].toSorted((a, b) =>
    a.key === 'engine' ? 1 : b.key === 'engine' ? -1 : a.key.localeCompare(b.key),
  )
}

export async function deleteDownloads(hashes: string[]): Promise<void> {
  const cache = await caches.open(MODEL_CACHE)
  await Promise.all(hashes.map((hash) => cache.delete(cacheKey(hash))))
  stopWorker(new TranslationCancelled('Deleted'))
}

export async function deleteAllDownloads(): Promise<void> {
  if (typeof caches !== 'undefined') {
    await caches.delete(MODEL_CACHE)
  }
  stopWorker(new TranslationCancelled('Deleted'))
}
