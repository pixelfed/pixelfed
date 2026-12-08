import { computed, nextTick, onBeforeUnmount, ref, type Ref } from 'vue'
import { suggestAccounts, suggestHashtags } from '@/api/compose'
import type { Account, CustomEmoji } from '@/types/pixelfed'
import { formatCount } from '@/utils/format'

export interface Suggestion {
  key: string
  value: string
  label: string
  sub: string
  emojis?: CustomEmoji[]
  avatar: string | null
  username: string
}

export interface AutocompleteToken {
  sigil: '@' | '#'
  term: string
  start: number
  end: number
}

export interface AutocompleteSources {
  accounts?: (term: string) => Promise<Account[]>
}

export function useAutocomplete(
  text: Ref<string>,
  input: Ref<HTMLTextAreaElement | null>,
  sources: AutocompleteSources = {},
) {
  const uid = `autocomplete-${Math.random().toString(36).slice(2, 8)}`
  const items = ref<Suggestion[]>([])
  const highlighted = ref(0)
  const token = ref<AutocompleteToken | null>(null)
  let timer: ReturnType<typeof setTimeout> | undefined
  let sequence = 0

  const open = computed(() => !!token.value && items.value.length > 0)
  const activeId = computed(() => (open.value ? `${uid}-option-${highlighted.value}` : undefined))

  function close() {
    clearTimeout(timer)
    sequence++
    token.value = null
    items.value = []
  }

  function detect() {
    const el = input.value
    if (!el || el.selectionStart !== el.selectionEnd) {
      close()
      return
    }
    const caret = el.selectionStart ?? 0
    const match = text.value.slice(0, caret).match(/(^|[\s(])([@#])([\p{L}\p{N}_.@-]{1,60})$/u)
    if (!match || (match[2] === '#' && match[3]?.includes('@'))) {
      close()
      return
    }
    const sigil = match[2] as '@' | '#'
    const term = match[3] ?? ''
    token.value = { sigil, term, start: caret - term.length - 1, end: caret }
    clearTimeout(timer)
    const id = ++sequence
    timer = setTimeout(async () => {
      const found =
        sigil === '@'
          ? (await (sources.accounts ?? suggestAccounts)(term).catch(() => [])).map<Suggestion>((account) => ({
              key: account.id,
              value: account.acct,
              label: account.acct,
              sub: account.display_name || '',
              emojis: account.emojis,
              avatar: account.avatar,
              username: account.username,
            }))
          : (await suggestHashtags(term).catch(() => [])).map<Suggestion>((tag) => ({
              key: tag.name,
              value: tag.name,
              label: `#${tag.name}`,
              sub: typeof tag.count === 'number' ? `${formatCount(tag.count)} posts` : '',
              avatar: null,
              username: tag.name,
            }))
      if (id === sequence && token.value) {
        items.value = found
        highlighted.value = 0
      }
    }, 180)
  }

  async function choose(item: Suggestion) {
    const current = token.value
    if (!current) {
      return
    }
    const inserted = `${current.sigil}${item.value} `
    text.value = text.value.slice(0, current.start) + inserted + text.value.slice(current.end)
    close()
    await nextTick()
    const el = input.value
    if (el) {
      const caret = current.start + inserted.length
      el.focus()
      el.setSelectionRange(caret, caret)
    }
  }

  function onKeydown(event: KeyboardEvent): boolean {
    if (!open.value) {
      return false
    }
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault()
      const step = event.key === 'ArrowDown' ? 1 : -1
      highlighted.value = (highlighted.value + step + items.value.length) % items.value.length
      return true
    }
    if (event.key === 'Enter' || event.key === 'Tab') {
      const item = items.value[highlighted.value]
      if (item) {
        event.preventDefault()
        choose(item)
        return true
      }
      return false
    }
    if (event.key === 'Escape') {
      event.preventDefault()
      event.stopPropagation()
      close()
      return true
    }
    return false
  }

  function onKeyup(event: KeyboardEvent) {
    if (event.key.startsWith('Arrow') && !open.value) {
      detect()
    }
  }

  function onBlur() {
    setTimeout(close, 120)
  }

  onBeforeUnmount(() => clearTimeout(timer))

  return { uid, items, highlighted, token, open, activeId, detect, choose, close, onKeydown, onKeyup, onBlur }
}

export type Autocomplete = ReturnType<typeof useAutocomplete>
