import { normalizeLanguage } from '@/lib/languages'

interface Detection {
  language: string
  reliable: boolean
}

interface Detector {
  detect(text: string): { language: string; isReliable(): boolean }
}

export const MIN_DETECT_LENGTH = 20

const IDLE_UNLOAD = 120_000
const MEMO_LIMIT = 300
const WIDE = /[\p{Script=Han}\p{Script=Hiragana}\p{Script=Katakana}\p{Script=Hangul}]/gu
const TRADITIONAL = /[這們個來時會說國與為對樣學後點開過還裡讓麼見從現發問經種實體間關長電頭東車機業書]/gu
const SIMPLIFIED = /[这们个来时会说国与为对样学后点开过还里让么见从现发问经种实体间关长电头东车机业书]/gu

const memo = new Map<string, string | null>()
const pending = new Map<number, (detection: Detection | null) => void>()

let worker: Worker | null = null
let workerFailed = false
let local: Promise<Detector> | null = null
let nextId = 0
let idleTimer: ReturnType<typeof setTimeout> | undefined

function stopWorker(): void {
  clearTimeout(idleTimer)
  worker?.terminate()
  worker = null
  for (const resolve of pending.values()) {
    resolve(null)
  }
  pending.clear()
}

function scheduleUnload(): void {
  clearTimeout(idleTimer)
  idleTimer = setTimeout(function check() {
    if (pending.size) {
      idleTimer = setTimeout(check, IDLE_UNLOAD)
    } else {
      stopWorker()
    }
  }, IDLE_UNLOAD)
}

function startWorker(): Worker | null {
  if (worker || workerFailed || typeof Worker === 'undefined') {
    return worker
  }
  try {
    worker = new Worker(new URL('../workers/detectLanguage.worker.ts', import.meta.url), { type: 'module' })
  } catch {
    workerFailed = true
    return null
  }
  worker.addEventListener('message', (event: MessageEvent<Detection & { id: number }>) => {
    pending.get(event.data.id)?.(event.data)
    pending.delete(event.data.id)
  })
  worker.addEventListener('error', () => {
    workerFailed = true
    stopWorker()
  })
  return worker
}

function detectHere(text: string): Promise<Detection | null> {
  local ??= import('eld/large').then((module) => module.eld)
  return local.then(
    (detector) => {
      const result = detector.detect(text)
      return { language: result.language, reliable: result.isReliable() }
    },
    () => {
      local = null
      return null
    },
  )
}

function ask(text: string): Promise<Detection | null> {
  const target = startWorker()
  if (!target) {
    return detectHere(text)
  }
  const id = ++nextId
  scheduleUnload()
  return new Promise<Detection | null>((resolve) => {
    pending.set(id, resolve)
    target.postMessage({ id, text })
  }).then((detection) => detection ?? (workerFailed ? detectHere(text) : null))
}

function chineseScript(text: string): string {
  const traditional = text.match(TRADITIONAL)?.length ?? 0
  const simplified = text.match(SIMPLIFIED)?.length ?? 0
  return traditional > simplified ? 'zh-TW' : 'zh'
}

export function detectableText(text: string): string {
  return text
    .replace(/https?:\/\/\S+/g, ' ')
    .replace(/(^|\s)@[\w.-]+(@[\w.-]+)?/g, ' ')
    .replace(/#[\p{L}\p{N}_]+/gu, ' ')
    .replace(/:[a-z0-9_]+:/gi, ' ')
    .replace(/[\p{Extended_Pictographic}\u{FE0F}\u{200D}]/gu, ' ')
    .replace(/\s+/g, ' ')
    .trim()
}

export function detectableLength(text: string): number {
  return text.length + (text.match(WIDE)?.length ?? 0) * 2
}

export function prepareLanguageDetection(): void {
  startWorker()
  scheduleUnload()
}

export async function detectLanguage(text: string, minLength = MIN_DETECT_LENGTH): Promise<string | null> {
  const clean = detectableText(text)
  if (detectableLength(clean) < minLength) {
    return null
  }
  if (memo.has(clean)) {
    return memo.get(clean) ?? null
  }

  const detection = await ask(clean)
  if (!detection) {
    return null
  }

  const code = detection.reliable ? normalizeLanguage(detection.language) : null
  const result = code === 'zh' ? chineseScript(clean) : code
  if (memo.size >= MEMO_LIMIT) {
    memo.delete(memo.keys().next().value as string)
  }
  memo.set(clean, result)
  return result
}
