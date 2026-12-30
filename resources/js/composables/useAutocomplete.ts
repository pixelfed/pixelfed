import { computed, nextTick, onBeforeUnmount, ref, type Ref } from 'vue'
import { suggestAccounts, suggestHashtags } from '@/api/compose'
import { searchGroups } from '@/api/groups'
import { loadCatalog, useCustomEmojis } from '@/composables/useEmojiCatalog'
import { useEmojiPreferences } from '@/composables/useEmojiPreferences'
import { searchEmoji, withTone, type PickerEmoji } from '@/lib/emoji/data'
import type { Group } from '@/types/groups'
import type { Account, CustomEmoji } from '@/types/pixelfed'
import { formatCount, pluralize } from '@/utils/format'

export interface Suggestion {
  key: string
  value: string
  label: string
  sub: string
  emojis?: CustomEmoji[]
  avatar: string | null
  username: string
  glyph?: string
  image?: string
  insert?: string
}

export interface AutocompleteToken {
  sigil: '@' | '#' | ':' | '!'
  term: string
  start: number
  end: number
}

export interface AutocompleteSources {
  accounts?: (term: string) => Promise<Account[]>
  groups?: (term: string) => Promise<{ remote: Group | null; groups: Group[] }>
}

const GROUP_TERM = /^[\p{L}\p{N}_][\p{L}\p{N}_.-]*(?:@[\p{L}\p{N}.-]*)?$/u
const REMOTE_TERM = /^[\p{L}\p{N}_.-]+@[\p{L}\p{N}-]+(?:\.[\p{L}\p{N}-]+)*\.[\p{L}]{2,}$/u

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
  const emojiWanted = ref(false)
  const customEmojis = useCustomEmojis(emojiWanted)
  const preferences = useEmojiPreferences()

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
    const match = text.value.slice(0, caret).match(/(^|[\s(])([@#:!])([\p{L}\p{N}_.@+-]{1,60})$/u)
    if (
      !match ||
      (match[2] === '#' && match[3]?.includes('@')) ||
      (match[2] === ':' && !/^[\p{L}\p{N}_+-]{2,40}$/u.test(match[3] ?? '')) ||
      (match[2] === '!' && !GROUP_TERM.test(match[3] ?? ''))
    ) {
      close()
      return
    }
    const sigil = match[2] as AutocompleteToken['sigil']
    const term = match[3] ?? ''
    token.value = { sigil, term, start: caret - term.length - 1, end: caret }
    clearTimeout(timer)
    const id = ++sequence
    if (sigil === ':') {
      emojiWanted.value = true
    }
    timer = setTimeout(
      async () => {
        const found =
          sigil === ':'
            ? await emojiSuggestions(term)
            : sigil === '!'
              ? await groupSuggestions(term)
              : sigil === '@'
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
      },
      sigil === ':' ? 40 : sigil === '!' && term.includes('@') ? 500 : 180,
    )
  }

  async function groupSuggestions(term: string): Promise<Suggestion[]> {
    if (term.length < 2 || (term.includes('@') && !REMOTE_TERM.test(term))) {
      return []
    }
    const result = await (sources.groups ?? searchGroups)(term).catch(() => ({ remote: null, groups: [] }))
    const seen = new Set<string>()
    return [result.remote, ...result.groups]
      .filter((group): group is Group => !!group && !seen.has(group.id) && !!seen.add(group.id))
      .map((group) => ({ group, value: group.remote ? group.acct : group.handle }))
      .filter((entry): entry is { group: Group; value: string } => !!entry.value)
      .toSorted((a, b) => Number(!!b.group.self?.is_member) - Number(!!a.group.self?.is_member))
      .slice(0, 8)
      .map(({ group, value }) => ({
        key: group.id,
        value,
        label: `!${value}`,
        sub: `${group.name} · ${pluralize(group.member_count, 'member', 'members')}`,
        avatar: group.avatar,
        username: group.name,
      }))
  }

  async function emojiSuggestions(term: string): Promise<Suggestion[]> {
    const catalog = await loadCatalog()
    const list: PickerEmoji[] = [...customEmojis.value, ...(catalog?.system ?? [])]
    return searchEmoji(list, term, 8).map((item) =>
      item.kind === 'custom'
        ? {
            key: item.key,
            value: item.key,
            label: item.key,
            sub: 'Custom',
            avatar: null,
            username: item.shortcode,
            image: item.url,
            insert: `${item.key} `,
          }
        : {
            key: item.key,
            value: item.key,
            label: item.shortcode ? `:${item.shortcode}:` : item.name,
            sub: item.shortcode ? item.name : '',
            avatar: null,
            username: item.name,
            glyph: withTone(item, preferences.tone.value),
            insert: withTone(item, preferences.tone.value),
          },
    )
  }

  async function choose(item: Suggestion) {
    const current = token.value
    if (!current) {
      return
    }
    if (current.sigil === ':') {
      preferences.record(item.value)
    }
    const inserted = item.insert ?? `${current.sigil}${item.value} `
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
