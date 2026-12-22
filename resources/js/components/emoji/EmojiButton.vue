<script setup lang="ts">
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import { emojiCatalog, loadCatalog, useCustomEmojis } from '@/composables/useEmojiCatalog'
import { SUGGESTED_EMOJI, useEmojiPreferences } from '@/composables/useEmojiPreferences'
import { useLayout } from '@/composables/useLayout'
import { withTone, type PickerEmoji } from '@/lib/emoji/data'
import { insertEmoji, type EmojiField } from '@/lib/emoji/insert'

const EmojiPicker = defineAsyncComponent(() => import('@/components/emoji/EmojiPicker.vue'))

const GAP = 8
const MARGIN = 8
const HEIGHT = 420

interface QuickItem {
  key: string
  text: string
  label: string
  url: string | null
}

const props = withDefaults(
  defineProps<{
    field: EmojiField | null
    quick?: boolean
    size?: number
    label?: string
    buttonClass?: string
    activeClass?: string
    idleClass?: string
    disabled?: boolean
  }>(),
  {
    quick: false,
    size: 20,
    buttonClass: 'size-9 rounded-full',
    activeClass: 'bg-hover text-ink',
    idleClass: 'text-mute hover:bg-hover hover:text-ink',
    disabled: false,
  },
)

const emit = defineEmits<{
  open: []
  close: []
  pick: [text: string]
}>()

const { t } = useI18n()
const { isCompact } = useLayout()
const preferences = useEmojiPreferences()
const mode = ref<'quick' | 'full' | null>(null)
const trigger = ref<HTMLButtonElement | null>(null)
const panel = ref<HTMLElement | null>(null)
const position = ref<{ top: number; left: number; height: number } | null>(null)
const custom = useCustomEmojis(() => mode.value !== null)

const sheet = computed(() => mode.value === 'full' && isCompact.value)
const panelStyle = computed(() => ({
  top: `${position.value?.top ?? 0}px`,
  left: `${position.value?.left ?? 0}px`,
  height: mode.value === 'full' && position.value ? `${position.value.height}px` : undefined,
  visibility: position.value ? ('visible' as const) : ('hidden' as const),
}))

const quickItems = computed<QuickItem[]>(() => {
  const limit = isCompact.value ? 7 : 8
  const catalog = emojiCatalog.value
  const byKey = new Map(custom.value.map((item) => [item.key, item]))
  const seen = new Set<string>()
  const out: QuickItem[] = []
  for (const key of [...preferences.frequent.value, ...SUGGESTED_EMOJI]) {
    if (out.length >= limit || seen.has(key)) {
      continue
    }
    if (key.startsWith(':')) {
      const item = byKey.get(key)
      if (item) {
        out.push({ key, text: key, label: key, url: item.url })
        seen.add(key)
      }
      continue
    }
    const item = catalog?.byKey.get(key)
    if (catalog && !item) {
      continue
    }
    out.push({ key, text: item ? withTone(item, preferences.tone.value) : key, label: item?.name ?? key, url: null })
    seen.add(key)
  }
  return out
})

function place() {
  const rect = trigger.value?.getBoundingClientRect()
  const el = panel.value
  if (!rect || !el || sheet.value) {
    return
  }
  const viewportWidth = document.documentElement.clientWidth
  const viewportHeight = window.innerHeight
  const height = mode.value === 'full' ? Math.min(HEIGHT, viewportHeight - MARGIN * 2) : el.offsetHeight
  const width = el.offsetWidth
  const below = viewportHeight - rect.bottom - GAP - MARGIN
  const above = rect.top - GAP - MARGIN
  const under = mode.value === 'quick' ? above < height && below > above : below >= height || below >= above
  const top = under ? rect.bottom + GAP : rect.top - GAP - height
  const left = rect.left + rect.width / 2 > viewportWidth / 2 ? rect.right - width : rect.left
  position.value = {
    top: Math.min(Math.max(MARGIN, top), viewportHeight - MARGIN - height),
    left: Math.min(Math.max(MARGIN, left), Math.max(MARGIN, viewportWidth - MARGIN - width)),
    height,
  }
}

function onPointerDown(event: PointerEvent) {
  const target = event.target as Node
  if (!panel.value?.contains(target) && !trigger.value?.contains(target)) {
    close(false)
  }
}

function onWindowKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape' && !panel.value?.contains(event.target as Node)) {
    event.preventDefault()
    event.stopPropagation()
    close('field')
  }
}

function onScroll(event: Event) {
  if (!(event.target instanceof Node && panel.value?.contains(event.target))) {
    place()
  }
}

function listen(active: boolean) {
  const method = active ? 'addEventListener' : 'removeEventListener'
  document[method]('pointerdown', onPointerDown as EventListener, true)
  window[method]('keydown', onWindowKeydown as EventListener, true)
  window[method]('resize', place)
  window[method]('scroll', onScroll, true)
}

async function open(next: 'quick' | 'full', keyboard = false) {
  const opening = mode.value === null
  mode.value = next
  position.value = null
  if (opening) {
    listen(true)
    emit('open')
    void preferences.sync()
  }
  void loadCatalog()
  if (next === 'full' && isCompact.value && document.activeElement instanceof HTMLElement) {
    document.activeElement.blur()
  }
  await nextTick()
  place()
  if (next === 'quick' && keyboard) {
    panel.value?.querySelector<HTMLElement>('button')?.focus({ preventScroll: true })
  }
}

function close(restore: 'field' | 'trigger' | false = 'field') {
  if (mode.value === null) {
    return
  }
  mode.value = null
  position.value = null
  listen(false)
  emit('close')
  if (restore === 'field' && props.field) {
    props.field.focus({ preventScroll: true })
  } else if (restore === 'trigger') {
    trigger.value?.focus()
  }
}

function toggle(event: MouseEvent) {
  if (mode.value) {
    close(event.detail === 0 ? 'trigger' : 'field')
  } else {
    void open(props.quick ? 'quick' : 'full', event.detail === 0)
  }
}

function insert(key: string, text: string): boolean {
  if (props.field && !insertEmoji(props.field, text, false)) {
    return false
  }
  preferences.record(key)
  emit('pick', text)
  return true
}

function pickQuick(item: QuickItem) {
  if (insert(item.key, item.text)) {
    close('field')
  }
}

function onPick(item: PickerEmoji, text: string) {
  if (insert(item.key, text) && isCompact.value) {
    close('field')
  }
}

function onPanelKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape') {
    event.preventDefault()
    close('field')
  } else if (mode.value === 'quick' && (event.key === 'ArrowRight' || event.key === 'ArrowLeft')) {
    const buttons = Array.from(panel.value?.querySelectorAll<HTMLElement>('button') ?? [])
    const index = buttons.indexOf(document.activeElement as HTMLElement)
    const step = event.key === 'ArrowRight' ? 1 : -1
    buttons[(index + step + buttons.length) % buttons.length]?.focus()
    event.preventDefault()
  }
  event.stopPropagation()
}

onBeforeUnmount(() => {
  if (mode.value) {
    listen(false)
    emit('close')
  }
})

defineExpose({ open, close })
</script>

<template>
  <button
    ref="trigger"
    type="button"
    :aria-label="label ?? t('webui.emoji.add')"
    aria-haspopup="dialog"
    :aria-expanded="mode !== null"
    :disabled="disabled"
    class="flex shrink-0 items-center justify-center disabled:opacity-40"
    :class="[buttonClass, mode ? activeClass : idleClass]"
    data-emoji-button
    @mousedown.prevent
    @click="toggle"
  >
    <slot><AppIcon name="happy-outline" :size="size" /></slot>
  </button>

  <Teleport v-if="mode" to="body">
    <div
      v-if="sheet"
      class="fixed inset-0 z-[70] flex flex-col justify-end bg-black/40 text-ink"
      data-emoji-sheet
      @click.self="close(false)"
    >
      <div
        ref="panel"
        role="dialog"
        :aria-label="t('webui.emoji.label')"
        class="flex h-[min(62dvh,480px)] flex-col overflow-hidden rounded-t-tile bg-surface pb-[env(safe-area-inset-bottom)] shadow-dock"
        @keydown="onPanelKeydown"
      >
        <span aria-hidden="true" class="mx-auto mt-2 h-1 w-9 shrink-0 rounded-full bg-edge" />
        <EmojiPicker :autofocus="false" @pick="onPick" @close="close('field')" />
      </div>
    </div>
    <div
      v-else-if="mode === 'full'"
      ref="panel"
      role="dialog"
      :aria-label="t('webui.emoji.label')"
      class="fixed z-[70] flex w-[352px] max-w-[calc(100vw-16px)] flex-col overflow-hidden rounded-[20px] border border-line bg-surface text-ink shadow-dock"
      :style="panelStyle"
      data-emoji-popover
      @keydown="onPanelKeydown"
    >
      <EmojiPicker @pick="onPick" @close="close('field')" />
    </div>
    <div
      v-else
      ref="panel"
      role="dialog"
      :aria-label="t('webui.emoji.frequently_used_emoji')"
      class="fixed z-[70] flex items-center gap-0.5 rounded-full border border-line bg-surface p-1.5 text-ink shadow-dock"
      :style="panelStyle"
      data-emoji-quick
      @keydown="onPanelKeydown"
    >
      <button
        v-for="item in quickItems"
        :key="item.key"
        type="button"
        :aria-label="item.label"
        :title="item.label"
        class="flex size-10 items-center justify-center rounded-full hover:bg-tile focus-visible:ring-2 focus-visible:ring-accent focus-visible:outline-none"
        @mousedown.prevent
        @click="pickQuick(item)"
      >
        <img v-if="item.url" :src="item.url" alt="" class="size-7 object-contain" draggable="false" />
        <span v-else class="font-emoji text-[24px] leading-none" aria-hidden="true">{{ item.text }}</span>
      </button>
      <button
        type="button"
        :aria-label="t('webui.emoji.more_emoji')"
        class="flex size-10 items-center justify-center rounded-full bg-tile hover:bg-hover-strong focus-visible:ring-2 focus-visible:ring-accent focus-visible:outline-none"
        data-emoji-more
        @mousedown.prevent
        @click="open('full', $event.detail === 0)"
      >
        <AppIcon name="add" :size="22" />
      </button>
    </div>
  </Teleport>
</template>
