import { computed, onScopeDispose, ref, watch, type ComputedRef, type Ref } from 'vue'
import { useSession } from '@/composables/useSession'
import { detectLanguage } from '@/lib/detectLanguage'
import { closeLanguages, localeLanguage, normalizeLanguage } from '@/lib/languages'

const QUIET_WAIT = 2500

export function postingLanguage(source: unknown): string {
  return normalizeLanguage(source) ?? localeLanguage(document.documentElement.lang) ?? 'en'
}

export function usePostingLanguage(): ComputedRef<string> {
  const { user } = useSession()
  return computed(() => postingLanguage(user.value?.source?.language))
}

export async function languageFor(text: string, fallback: string): Promise<string> {
  const code = await Promise.race([
    detectLanguage(text),
    new Promise<null>((resolve) => setTimeout(() => resolve(null), QUIET_WAIT)),
  ])
  return code && !closeLanguages(code, fallback) ? code : fallback
}

export function useQuietLanguage(): (text: string | null | undefined) => Promise<string | undefined> {
  const posting = usePostingLanguage()
  return async (text) => (text && text.trim() ? languageFor(text, posting.value) : undefined)
}

export function useDetectedLanguage(text: () => string, fallback: Ref<string>, delay = 500): Ref<string | null> {
  const detected = ref<string | null>(null)
  let timer: ReturnType<typeof setTimeout> | undefined
  let run = 0

  watch(
    [text, fallback],
    ([value, base]) => {
      clearTimeout(timer)
      const id = ++run
      timer = setTimeout(async () => {
        const code = await detectLanguage(value)
        if (id === run) {
          detected.value = code && !closeLanguages(code, base) ? code : null
        }
      }, delay)
    },
    { immediate: true },
  )

  onScopeDispose(() => {
    clearTimeout(timer)
    run++
  })

  return detected
}
