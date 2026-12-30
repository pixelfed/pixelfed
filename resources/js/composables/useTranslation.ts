import { useQuery } from '@tanstack/vue-query'
import { computed, reactive, ref, shallowRef, watch } from 'vue'
import { keys } from '@/api/keys'
import { fetchTranslationConfig, type TranslationAuto, type TranslationConfig } from '@/api/translation'
import { useSession } from '@/composables/useSession'
import { detectLanguage } from '@/lib/detectLanguage'
import { closeLanguages, languageName, normalizeLanguage } from '@/lib/languages'
import {
  bergamotRoute,
  bergamotTranslate,
  bytesToDownload,
  cancelTranslation,
  routeKey,
  setTranslationSource,
  TranslationCancelled,
  TranslationError,
  type PairModel,
  type Progress,
} from '@/lib/translate/bergamot'
import { plainText, prepareHtml, prepareText } from '@/lib/translate/segments'
import type { Status } from '@/types/pixelfed'

export type TranslationKind = 'caption' | 'comment' | 'alt' | 'bio' | 'message' | 'group'

export interface TranslatableSource {
  kind: TranslationKind
  id: string
  html?: string | null
  text?: string | null
  language?: string | null
  guess?: string | null
  mine?: boolean
}

interface Plan {
  from: string
  detected: boolean
  to: string
  route: PairModel[]
}

interface Result {
  from: string
  to: string
  value: string
}

const results = reactive(new Map<string, Result>())
const showing = reactive(new Set<string>())
const busy = reactive(new Set<string>())
const failed = reactive(new Map<string, string>())
const dismissed = new Set<string>()
const plans = new Map<string, Promise<Plan | null>>()
const agreed = new Set<string>()
const opening = new Set<string>()

export const downloadPrompt = reactive({
  open: false,
  state: 'ask' as 'ask' | 'progress' | 'fail',
  language: '',
  bytes: 0,
  loaded: 0,
  total: 0,
  host: null as string | null,
  error: '',
})

let promptAnswer: ((ok: boolean) => void) | null = null
let promptRetry: (() => void) | null = null

export function answerDownload(ok: boolean): void {
  const answer = promptAnswer
  promptAnswer = null
  if (!ok) {
    downloadPrompt.open = false
  }
  answer?.(ok)
}

export function cancelDownload(): void {
  cancelTranslation()
  downloadPrompt.open = false
}

export function retryDownload(): void {
  promptRetry?.()
}

export function closeDownloadPrompt(): void {
  if (downloadPrompt.state === 'ask') {
    answerDownload(false)
    return
  }
  if (downloadPrompt.state === 'progress') {
    cancelDownload()
    return
  }
  downloadPrompt.open = false
}

function askDownload(language: string, bytes: number): Promise<boolean> {
  promptAnswer?.(false)
  Object.assign(downloadPrompt, {
    open: true,
    state: 'ask',
    language,
    bytes,
    loaded: 0,
    total: bytes,
    host: null,
    error: '',
  })
  return new Promise((resolve) => {
    promptAnswer = resolve
  })
}

export function sourceHost(host: string | null, source: TranslationConfig['source']): string {
  if (host === 'mozilla' || (!host && source === 'mozilla')) {
    return 'Mozilla'
  }
  return host ?? location.host
}

function failureMessage(error: unknown, plan: Plan, source: TranslationConfig['source']): string {
  const name = languageName(plan.from)
  const code = error instanceof TranslationError ? error.code : undefined
  if (code === 'storage') {
    return "This browser won't keep downloads, so translation can't run here. Private browsing can cause this."
  }
  if (code === 'engine') {
    return "The translation engine couldn't start on this device. It may be short on memory."
  }
  const from = source === 'server' ? `from ${location.host} or from Mozilla` : 'from Mozilla'
  return `The ${name} model didn't download ${from}. Check your connection, then try again.`
}

function hash(value: string): string {
  let h = 5381
  for (let i = 0; i < value.length; i++) {
    h = ((h << 5) + h + value.charCodeAt(i)) | 0
  }
  return (h >>> 0).toString(36)
}

function autoApplies(auto: TranslationAuto, kind: TranslationKind): boolean {
  return auto === 'everywhere' || (auto === 'captions' && kind === 'caption')
}

async function makePlan(source: TranslatableSource, config: TranslationConfig): Promise<Plan | null> {
  const plain = source.html?.trim() ? plainText(source.html) : (source.text ?? '').trim()
  if (!/\p{L}/u.test(plain)) {
    return null
  }
  let from = normalizeLanguage(source.language)
  let detected = false
  if (!from) {
    from = (await detectLanguage(plain)) ?? normalizeLanguage(source.guess)
    detected = true
  }
  if (!from) {
    return null
  }
  const read = [config.interface, ...config.languages]
  if (read.some((code) => closeLanguages(code, from))) {
    return null
  }
  for (const to of read) {
    const route = await bergamotRoute(from, to)
    if (route) {
      return { from, detected, to, route }
    }
  }
  return null
}

function planFor(key: string, source: TranslatableSource, config: TranslationConfig): Promise<Plan | null> {
  const cacheKey = `${key}|${config.interface}|${config.languages.join(',')}|${config.source}`
  let plan = plans.get(cacheKey)
  if (!plan) {
    plan = makePlan(source, config).catch(() => null)
    plans.set(cacheKey, plan)
  }
  return plan
}

export function useTranslationConfig() {
  const { isAuthenticated } = useSession()
  return useQuery({
    queryKey: keys.translation(),
    queryFn: fetchTranslationConfig,
    staleTime: 10 * 60_000,
    enabled: isAuthenticated,
  })
}

export function useTranslatable(read: () => TranslatableSource | null) {
  const config = useTranslationConfig()
  const active = ref(false)
  const plan = shallowRef<Plan | null>(null)

  const key = computed(() => {
    const source = read()
    const content = source?.html?.trim() || source?.text?.trim() || ''
    return source && content ? `${source.kind}:${source.id}:${hash(content)}` : null
  })

  async function run(k: string, source: TranslatableSource, p: Plan, onProgress?: (progress: Progress) => void) {
    busy.add(k)
    failed.delete(k)
    try {
      const prepared = source.html?.trim() ? prepareHtml(source.html) : prepareText(source.text ?? '')
      const out = await bergamotTranslate(p.route, prepared.texts, onProgress)
      results.set(k, { from: p.from, to: p.to, value: prepared.apply(out) })
      showing.add(k)
      dismissed.delete(k)
      return null
    } catch (error) {
      if (error instanceof TranslationCancelled) {
        return null
      }
      const message = failureMessage(error, p, config.data.value?.source ?? 'server')
      failed.set(k, message)
      return message
    } finally {
      busy.delete(k)
    }
  }

  async function runWithPrompt(k: string, source: TranslatableSource, p: Plan) {
    Object.assign(downloadPrompt, { open: true, state: 'progress', language: p.from, loaded: 0, host: null, error: '' })
    promptRetry = () => void runWithPrompt(k, source, p)
    const error = await run(k, source, p, (progress) => {
      downloadPrompt.loaded = progress.loaded
      downloadPrompt.total = progress.total || downloadPrompt.total
      downloadPrompt.host = progress.host
    })
    if (!downloadPrompt.open) {
      return
    }
    if (error) {
      Object.assign(downloadPrompt, { state: 'fail', error })
    } else {
      downloadPrompt.open = false
    }
  }

  async function translate() {
    const k = key.value
    const source = read()
    const p = plan.value
    if (!k || !source || !p || busy.has(k) || opening.has(k)) {
      return
    }
    if (results.has(k)) {
      showing.add(k)
      dismissed.delete(k)
      return
    }
    opening.add(k)
    const bytes = await bytesToDownload(p.route)
      .catch(() => 0)
      .finally(() => opening.delete(k))
    if (bytes > 0) {
      const routeId = routeKey(p.route)
      if (!agreed.has(routeId)) {
        const ok = await askDownload(p.from, bytes)
        if (!ok) {
          return
        }
        agreed.add(routeId)
      }
      downloadPrompt.total = bytes
      await runWithPrompt(k, source, p)
      return
    }
    await run(k, source, p)
  }

  function showOriginal() {
    const k = key.value
    if (k) {
      showing.delete(k)
      dismissed.add(k)
    }
  }

  async function auto(k: string, source: TranslatableSource, p: Plan) {
    if (results.has(k)) {
      if (!dismissed.has(k)) {
        showing.add(k)
      }
      return
    }
    if (busy.has(k) || failed.has(k) || dismissed.has(k)) {
      return
    }
    const bytes = await bytesToDownload(p.route).catch(() => 1)
    if (bytes === 0 && key.value === k) {
      await run(k, source, p)
    }
  }

  watch(
    [key, () => config.data.value, active],
    async ([k, cfg, isActive]) => {
      plan.value = null
      const source = read()
      if (!k || !source || !cfg?.enabled || source.mine || !isActive) {
        return
      }
      setTranslationSource(cfg.source)
      const p = await planFor(k, source, cfg)
      if (key.value !== k) {
        return
      }
      plan.value = p
      if (p && autoApplies(cfg.auto, source.kind)) {
        await auto(k, source, p)
      }
    },
    { immediate: true },
  )

  const state = computed(() => {
    const k = key.value
    if (!k) {
      return 'offer'
    }
    if (busy.has(k)) {
      return 'busy'
    }
    if (showing.has(k)) {
      return 'shown'
    }
    if (failed.has(k)) {
      return 'failed'
    }
    return 'offer'
  })

  const translated = computed(() => {
    const k = key.value
    return k && showing.has(k) ? (results.get(k)?.value ?? null) : null
  })

  return {
    available: computed(() => plan.value !== null),
    from: computed(() => plan.value?.from ?? null),
    detected: computed(() => plan.value?.detected ?? false),
    state,
    error: computed(() => (key.value ? (failed.get(key.value) ?? null) : null)),
    html: computed(() => (read()?.html?.trim() ? translated.value : null)),
    text: computed(() => (read()?.html?.trim() ? null : translated.value)),
    translate,
    showOriginal,
    activate: () => {
      active.value = true
    },
  }
}

export type Translatable = ReturnType<typeof useTranslatable>

export function useStatusTranslation(read: () => Status | null | undefined, kind: TranslationKind = 'caption') {
  const { user } = useSession()
  return useTranslatable(() => {
    const status = read()
    return status
      ? {
          kind,
          id: status.id,
          html: status.content,
          text: status.content_text,
          language: status.language,
          mine: !!user.value && user.value.id === status.account?.id,
        }
      : null
  })
}
