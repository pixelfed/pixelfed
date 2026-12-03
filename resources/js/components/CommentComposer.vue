<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { suggestAccounts, suggestHashtags, type Visibility } from '@/api/compose'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import type { ReplyForm } from '@/composables/useReplyForm'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { formatCount } from '@/utils/format'
import type { IconName } from '@/utils/ionicons'

const MAX_HEIGHT = 140

interface Suggestion {
  key: string
  value: string
  label: string
  sub: string
  avatar: string | null
  username: string
}

const props = withDefaults(
  defineProps<{
    form: ReplyForm
    placeholder?: string
  }>(),
  {
    placeholder: 'Add a comment',
  },
)

const { user } = useSession()
const { limits } = useSiteConfig()
const {
  text,
  target,
  input,
  error,
  pending,
  spoiler,
  visibility,
  options,
  attachment,
  uploading,
  remaining,
  canSubmit,
  submit,
  toggleWarning,
  attach,
  removeAttachment,
  setAlt,
} = props.form

const VISIBILITY: Record<Visibility, { label: string; short: string; hint: string; icon: IconName }> = {
  public: { label: 'Public', short: 'Public', hint: 'Anyone, in public feeds too', icon: 'earth-outline' },
  unlisted: {
    label: 'Unlisted',
    short: 'Unlisted',
    hint: 'Anyone, but kept out of public feeds',
    icon: 'link-outline',
  },
  private: {
    label: 'Followers only',
    short: 'Followers',
    hint: 'Only people who follow you',
    icon: 'lock-closed-outline',
  },
}

const uid = `composer-${Math.random().toString(36).slice(2, 8)}`
const form = ref<HTMLFormElement | null>(null)
const picker = ref<HTMLInputElement | null>(null)
const focused = ref(false)
const menuOpen = ref(false)
const editingAlt = ref(false)
const items = ref<Suggestion[]>([])
const highlighted = ref(0)
const token = ref<{ sigil: '@' | '#'; term: string; start: number; end: number } | null>(null)
let timer: ReturnType<typeof setTimeout> | undefined
let sequence = 0

const active = computed(
  () => focused.value || menuOpen.value || !!text.value || !!attachment.value || spoiler.value !== null,
)
const imageTypes = computed(() => limits.value.mimeTypes.filter((type) => type.startsWith('image/')))
const listOpen = computed(() => !!token.value && items.value.length > 0)
const altText = computed({
  get: () => attachment.value?.alt ?? '',
  set: (value: string) => setAlt(value),
})

function resize() {
  const el = input.value
  if (!el) {
    return
  }
  el.style.height = 'auto'
  el.style.height = `${Math.min(el.scrollHeight, MAX_HEIGHT)}px`
}

watch(text, () => nextTick(resize))

function closeList() {
  clearTimeout(timer)
  sequence++
  token.value = null
  items.value = []
}

function detect() {
  const el = input.value
  if (!el || el.selectionStart !== el.selectionEnd) {
    closeList()
    return
  }
  const caret = el.selectionStart ?? 0
  const match = text.value.slice(0, caret).match(/(^|[\s(])([@#])([\p{L}\p{N}_.@-]{1,60})$/u)
  if (!match || (match[2] === '#' && match[3]?.includes('@'))) {
    closeList()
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
        ? (await suggestAccounts(term).catch(() => [])).map<Suggestion>((account) => ({
            key: account.id,
            value: account.acct,
            label: account.acct,
            sub: account.display_name || '',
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
  closeList()
  await nextTick()
  const el = input.value
  if (el) {
    const caret = current.start + inserted.length
    el.focus()
    el.setSelectionRange(caret, caret)
  }
}

function onKeydown(event: KeyboardEvent) {
  if (listOpen.value) {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault()
      const step = event.key === 'ArrowDown' ? 1 : -1
      highlighted.value = (highlighted.value + step + items.value.length) % items.value.length
      return
    }
    if (event.key === 'Enter' || event.key === 'Tab') {
      const item = items.value[highlighted.value]
      if (item) {
        event.preventDefault()
        choose(item)
      }
      return
    }
    if (event.key === 'Escape') {
      event.preventDefault()
      event.stopPropagation()
      closeList()
      return
    }
  }
  if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
    event.preventDefault()
    submit()
  }
}

function onFocusOut(event: FocusEvent) {
  const next = event.relatedTarget
  if (next instanceof Node && form.value?.contains(next)) {
    return
  }
  focused.value = false
  setTimeout(closeList, 120)
}

function pick() {
  picker.value?.click()
}

function onFile(event: Event) {
  const el = event.target as HTMLInputElement
  const file = el.files?.[0]
  el.value = ''
  if (file) {
    editingAlt.value = false
    attach(file)
  }
}

function onRemove() {
  removeAttachment()
  editingAlt.value = false
}

function setVisibility(option: Visibility, close: () => void) {
  visibility.value = option
  close()
}

function setInput(el: unknown) {
  input.value = el instanceof HTMLTextAreaElement ? el : null
}

onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <form
    ref="form"
    class="relative flex flex-col py-2.5"
    @submit.prevent="submit"
    @focusin="focused = true"
    @focusout="onFocusOut"
  >
    <p v-if="target" class="flex items-center justify-between pb-1.5 text-caption text-mute">
      Replying to {{ target.account.acct }}
      <button
        type="button"
        aria-label="Cancel reply"
        class="flex size-6 items-center justify-center"
        @click="target = null"
      >
        <AppIcon name="close" :size="14" />
      </button>
    </p>
    <p v-if="error" role="alert" class="pb-1.5 text-caption text-like">{{ error }}</p>

    <label v-if="spoiler !== null" class="mb-2 ml-9 flex h-9 items-center gap-2 rounded-[10px] bg-tile px-2.5">
      <span class="shrink-0 text-mute">
        <AppIcon name="warning-outline" :size="15" />
      </span>
      <input
        v-model="spoiler"
        type="text"
        maxlength="140"
        placeholder="What is this about?"
        aria-label="Content warning"
        class="min-w-0 flex-1 bg-transparent text-[14px] font-semibold outline-none placeholder:font-normal placeholder:text-mute"
      />
    </label>

    <div class="flex items-start gap-2">
      <Avatar v-if="user" :src="user.avatar" :name="user.username" :size="28" />
      <div class="relative min-w-0 flex-1">
        <textarea
          :ref="setInput"
          v-model="text"
          rows="1"
          role="combobox"
          aria-multiline="true"
          aria-autocomplete="list"
          :aria-expanded="listOpen"
          :aria-controls="`${uid}-list`"
          :aria-activedescendant="listOpen ? `${uid}-option-${highlighted}` : undefined"
          :aria-describedby="`${uid}-keys`"
          :placeholder="placeholder"
          :aria-label="placeholder"
          class="block max-h-[140px] w-full resize-none overflow-y-auto bg-transparent py-[3px] text-[15px] leading-[22px] outline-none placeholder:text-mute"
          @input="detect"
          @click="detect"
          @keyup="(event) => (event.key.startsWith('Arrow') && !listOpen ? detect() : undefined)"
          @keydown="onKeydown"
        />
        <span :id="`${uid}-keys`" class="sr-only">Enter adds a new line. Control or Command and Enter posts.</span>

        <ul
          v-show="listOpen"
          :id="`${uid}-list`"
          role="listbox"
          :aria-label="token?.sigil === '#' ? 'Suggested hashtags' : 'Suggested people'"
          class="absolute bottom-full left-0 z-30 mb-2 flex w-[300px] max-w-[calc(100vw-2rem)] flex-col rounded-2xl border border-line bg-surface p-1.5 shadow-dock"
        >
          <li
            v-for="(item, position) in items"
            :id="`${uid}-option-${position}`"
            :key="item.key"
            role="option"
            :aria-selected="position === highlighted"
            class="flex min-h-12 cursor-pointer items-center gap-2.5 rounded-[10px] px-2.5"
            :class="position === highlighted ? 'bg-tile' : 'hover:bg-tile'"
            @mousedown.prevent="choose(item)"
            @mouseenter="highlighted = position"
          >
            <Avatar v-if="token?.sigil === '@'" :src="item.avatar" :name="item.username" :size="32" />
            <span
              v-else
              aria-hidden="true"
              class="flex size-8 shrink-0 items-center justify-center rounded-full bg-tile font-bold text-mute"
            >
              #
            </span>
            <span class="flex min-w-0 flex-col">
              <span class="truncate font-semibold">{{ item.label }}</span>
              <span v-if="item.sub" class="truncate text-caption text-mute">{{ item.sub }}</span>
            </span>
          </li>
        </ul>
      </div>
      <button v-if="!active" type="submit" disabled class="min-h-[28px] px-2 text-small font-semibold text-mute">
        Post
      </button>
    </div>

    <div v-if="attachment" class="mt-2 ml-9 flex flex-col gap-2">
      <div class="relative size-[76px] overflow-hidden rounded-[10px] bg-tile">
        <img :src="attachment.preview" :alt="attachment.alt" class="size-full object-cover" />
        <span
          v-if="uploading"
          role="status"
          :aria-label="`Uploading, ${Math.round(attachment.progress * 100)}%`"
          class="absolute inset-0 flex items-center justify-center bg-black/45 text-caption font-semibold text-white"
        >
          {{ Math.round(attachment.progress * 100) }}%
        </span>
        <span
          v-else-if="attachment.failed"
          class="absolute inset-0 flex items-center justify-center bg-black/55 text-caption font-semibold text-white"
        >
          Failed
        </span>
        <button
          type="button"
          aria-label="Remove photo"
          class="absolute top-1 right-1 flex size-[22px] items-center justify-center rounded-full bg-black/60 text-white"
          @click="onRemove"
        >
          <AppIcon name="close" :size="13" />
        </button>
        <button
          v-if="!attachment.failed"
          type="button"
          :aria-expanded="editingAlt"
          class="absolute bottom-1 left-1 flex h-[18px] items-center rounded-[5px] bg-black/60 px-1.5 text-[10px] font-bold tracking-[0.04em] text-white"
          @click="editingAlt = !editingAlt"
        >
          {{ attachment.alt ? 'ALT' : '+ ALT' }}
        </button>
      </div>
      <input
        v-if="editingAlt"
        v-model="altText"
        type="text"
        :maxlength="limits.altTextLength"
        placeholder="Describe this photo for people who can't see it"
        aria-label="Alt text"
        class="h-9 rounded-[10px] border border-edge bg-transparent px-3 text-[14px] outline-none focus:border-ink"
        @keydown.enter.prevent="editingAlt = false"
      />
    </div>

    <div v-if="active" class="mt-2 ml-[30px] flex items-center gap-0.5">
      <input
        ref="picker"
        type="file"
        class="hidden"
        :accept="imageTypes.join(',')"
        tabindex="-1"
        aria-hidden="true"
        @change="onFile"
      />
      <button
        type="button"
        aria-label="Add a photo"
        class="flex size-9 items-center justify-center rounded-full hover:bg-hover"
        :class="attachment ? 'bg-hover text-ink' : 'text-mute hover:text-ink'"
        @click="pick"
      >
        <AppIcon name="image-outline" :size="20" />
      </button>
      <button
        type="button"
        aria-label="Content warning"
        :aria-pressed="spoiler !== null"
        class="flex size-9 items-center justify-center rounded-full hover:bg-hover"
        :class="spoiler !== null ? 'bg-hover text-ink' : 'text-mute hover:text-ink'"
        @click="toggleWarning"
      >
        <AppIcon name="warning-outline" :size="20" />
      </button>

      <span class="ml-1 flex">
        <DropdownMenu
          label="Who can see it"
          align="start"
          :width="280"
          @open="menuOpen = true"
          @close="menuOpen = false"
        >
          <template #trigger="{ toggle, expanded }">
            <button
              type="button"
              aria-haspopup="menu"
              :aria-expanded="expanded"
              :aria-label="`Who can see it: ${VISIBILITY[visibility].label}`"
              class="flex h-[30px] items-center gap-1.5 rounded-full pr-2.5 pl-2 text-small font-semibold"
              :class="expanded ? 'bg-hover' : 'bg-tile hover:bg-hover'"
              @click="toggle"
            >
              <AppIcon :name="VISIBILITY[visibility].icon" :size="15" />
              {{ VISIBILITY[visibility].short }}
              <AppIcon name="chevron-down" :size="13" />
            </button>
          </template>
          <template #default="{ close }">
            <button
              v-for="option in options"
              :key="option"
              type="button"
              role="menuitemradio"
              :aria-checked="visibility === option"
              class="flex min-h-[52px] w-full items-center gap-3 rounded-[10px] px-3 py-1 text-left hover:bg-tile focus-visible:bg-tile focus-visible:outline-none"
              :class="visibility === option ? 'bg-tile' : ''"
              @click="setVisibility(option, close)"
            >
              <AppIcon :name="VISIBILITY[option].icon" :size="20" />
              <span class="flex min-w-0 flex-1 flex-col">
                <span class="text-[15px]">{{ VISIBILITY[option].label }}</span>
                <span class="text-caption text-mute">{{ VISIBILITY[option].hint }}</span>
              </span>
              <AppIcon v-if="visibility === option" name="checkmark" :size="16" />
            </button>
          </template>
        </DropdownMenu>
      </span>

      <span class="flex-1" />
      <span class="mr-2.5 text-caption" :class="remaining < 0 ? 'font-semibold text-like' : 'text-mute'">
        {{ remaining }}
      </span>
      <button
        type="submit"
        :disabled="!canSubmit"
        class="h-8 rounded-full px-4 text-small font-semibold"
        :class="canSubmit ? 'bg-accent text-on-accent' : 'bg-tile text-mute'"
      >
        {{ pending ? 'Posting' : 'Post' }}
      </button>
    </div>
  </form>
</template>
