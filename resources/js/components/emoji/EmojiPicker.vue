<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import { useEmojiCatalog } from '@/composables/useEmojiCatalog'
import { SUGGESTED_EMOJI, useEmojiPreferences } from '@/composables/useEmojiPreferences'
import { GROUPS, searchEmoji, TONES, withTone, type PickerCustomEmoji, type PickerEmoji } from '@/lib/emoji/data'
import type { IconName } from '@/utils/ionicons'

const CELL = 40
const HEADER = 32
const PAD = 8
const OVERSCAN = 200
const HAND = '✋'

interface Section {
  id: string
  label: string
  tab: string
  items: readonly PickerEmoji[]
}

interface Tab {
  id: string
  label: string
  icon: IconName | null
  image: string | null
}

type Row =
  | { kind: 'header'; key: string; index: number; top: number; label: string; section: number }
  | { kind: 'cells'; key: string; index: number; top: number; start: number; count: number; section: number }

const props = withDefaults(
  defineProps<{
    autofocus?: boolean
  }>(),
  {
    autofocus: true,
  },
)

const emit = defineEmits<{
  pick: [item: PickerEmoji, text: string]
  close: []
}>()

const { t } = useI18n()
const { catalog, failed, load, custom } = useEmojiCatalog()
const { frequent, tone, setTone, sync } = useEmojiPreferences()

const uid = `emoji-${Math.random().toString(36).slice(2, 8)}`
const query = ref('')
const scroller = ref<HTMLElement | null>(null)
const grid = ref<HTMLElement | null>(null)
const search = ref<HTMLInputElement | null>(null)
const width = ref(352)
const viewport = ref(300)
const scrollTop = ref(0)
const focusIndex = ref(0)
const hoverIndex = ref<number | null>(null)
const toneMenu = ref(false)
const variants = ref<{ index: number; top: number; left: number } | null>(null)

let frame = 0
let press: { timer: ReturnType<typeof setTimeout>; x: number; y: number } | null = null
let suppressClick = false
let observer: ResizeObserver | null = null

const searching = computed(() => query.value.trim().length > 0)
const columns = computed(() => Math.max(6, Math.floor((width.value - PAD * 2) / CELL)))
const inset = computed(() => Math.floor((width.value - columns.value * CELL) / 2))
const customByKey = computed(() => new Map(custom.value.map((item) => [item.key, item])))
const everything = computed<readonly PickerEmoji[]>(() => [...custom.value, ...(catalog.value?.system ?? [])])

function resolve(key: string): PickerEmoji | null {
  return key.startsWith(':') ? (customByKey.value.get(key) ?? null) : (catalog.value?.byKey.get(key) ?? null)
}

const learned = computed(() => frequent.value.map(resolve).filter((item): item is PickerEmoji => !!item))

const frequentItems = computed(() => {
  const limit = columns.value * 2
  const list = learned.value.slice(0, limit)
  const seen = new Set(list.map((item) => item.key))
  for (const key of SUGGESTED_EMOJI) {
    const item = list.length < limit ? resolve(key) : null
    if (item && !seen.has(item.key)) {
      list.push(item)
      seen.add(item.key)
    }
  }
  return list
})

const customSections = computed(() => {
  const byCategory = new Map<string, PickerCustomEmoji[]>()
  for (const item of custom.value) {
    byCategory.set(item.category, [...(byCategory.get(item.category) ?? []), item])
  }
  return [...byCategory]
})

function groupLabel(index: number): string {
  const group = GROUPS[index]
  return group ? t(group.label) : ''
}
const browseSections = computed<Section[]>(() => {
  const list: Section[] = [
    {
      id: 'frequent',
      label: learned.value.length ? t('webui.emoji.frequently_used') : t('webui.emoji.suggested'),
      tab: 'frequent',
      items: frequentItems.value,
    },
  ]
  catalog.value?.groups.forEach((items, index) => {
    if (items.length) {
      list.push({ id: `group-${index}`, label: groupLabel(index), tab: `group-${index}`, items })
    }
  })
  for (const [category, items] of customSections.value) {
    list.push({ id: `custom-${category}`, label: category, tab: 'custom', items })
  }
  return list
})

const results = computed(() => (searching.value ? searchEmoji(everything.value, query.value) : []))

const sections = computed<Section[]>(() => {
  if (!searching.value) {
    return browseSections.value
  }
  const own = results.value.filter((item) => item.kind === 'custom')
  const system = results.value.filter((item) => item.kind === 'system')
  return [
    { id: 'custom-results', label: t('webui.emoji.custom'), tab: '', items: own },
    {
      id: 'system-results',
      label: own.length ? t('webui.emoji.label') : t('webui.emoji.results'),
      tab: '',
      items: system,
    },
  ].filter((section) => section.items.length)
})

const tabs = computed<Tab[]>(() => [
  {
    id: 'frequent',
    label: browseSections.value[0]?.label ?? t('webui.emoji.frequently_used'),
    icon: 'time-outline',
    image: null,
  },
  ...GROUPS.map((group, index) => ({
    id: `group-${index}`,
    label: t(group.label),
    icon: group.icon,
    image: null,
  })).filter((tab) => browseSections.value.some((section) => section.tab === tab.id)),
  ...(custom.value[0]
    ? [{ id: 'custom', label: t('webui.emoji.custom_emoji'), icon: null, image: custom.value[0].url }]
    : []),
])

const layout = computed(() => {
  const rows: Row[] = []
  const items: PickerEmoji[] = []
  const itemRow: number[] = []
  const cols = columns.value
  let top = 0
  sections.value.forEach((section, index) => {
    rows.push({ kind: 'header', key: `h-${section.id}`, index: rows.length, top, label: section.label, section: index })
    top += HEADER
    for (let offset = 0; offset < section.items.length; offset += cols) {
      const count = Math.min(cols, section.items.length - offset)
      const start = items.length
      for (let cell = 0; cell < count; cell++) {
        items.push(section.items[offset + cell] as PickerEmoji)
        itemRow.push(rows.length)
      }
      rows.push({
        kind: 'cells',
        key: `r-${section.id}-${offset}`,
        index: rows.length,
        top,
        start,
        count,
        section: index,
      })
      top += CELL
    }
  })
  return { rows, items, itemRow, height: top + PAD }
})

function rowHeight(row: Row): number {
  return row.kind === 'header' ? HEADER : CELL
}

const visibleRows = computed(() => {
  const { rows } = layout.value
  const from = scrollTop.value - OVERSCAN
  const to = scrollTop.value + viewport.value + OVERSCAN
  let low = 0
  let high = rows.length
  while (low < high) {
    const mid = (low + high) >> 1
    const row = rows[mid] as Row
    if (row.top + rowHeight(row) < from) {
      low = mid + 1
    } else {
      high = mid
    }
  }
  const out: Row[] = []
  for (let index = low; index < rows.length && (rows[index] as Row).top < to; index++) {
    out.push(rows[index] as Row)
  }
  return out
})

const activeTab = computed(() => {
  if (searching.value) {
    return null
  }
  const { rows } = layout.value
  let current: Row | null = null
  for (const row of rows) {
    if (row.top > scrollTop.value + 4) {
      break
    }
    current = row
  }
  return sections.value[current?.section ?? 0]?.tab ?? null
})

const preview = computed(() => layout.value.items[hoverIndex.value ?? focusIndex.value] ?? null)
const loading = computed(() => !catalog.value && !failed.value)

function cells(row: Row): { index: number; item: PickerEmoji }[] {
  if (row.kind !== 'cells') {
    return []
  }
  return Array.from({ length: row.count }, (_, offset) => ({
    index: row.start + offset,
    item: layout.value.items[row.start + offset] as PickerEmoji,
  }))
}

function glyph(item: PickerEmoji): string {
  return item.kind === 'system' ? withTone(item, tone.value) : item.emoji
}

function shortcodeOf(item: PickerEmoji): string {
  return item.shortcode ? `:${item.shortcode}:` : ''
}

function toneGlyph(value: number): string {
  return value > 0 ? HAND + TONES[value - 1] : HAND
}

function indexOf(target: EventTarget | null): number | null {
  const cell = target instanceof Element ? target.closest<HTMLElement>('[data-i]') : null
  const index = cell ? Number(cell.dataset.i) : NaN
  return Number.isInteger(index) ? index : null
}

function measure() {
  const el = scroller.value
  if (el) {
    width.value = el.clientWidth
    viewport.value = el.clientHeight
  }
}

function onScroll() {
  cancelAnimationFrame(frame)
  frame = requestAnimationFrame(() => {
    const el = scroller.value
    if (!el) {
      return
    }
    scrollTop.value = el.scrollTop
    variants.value = null
    if (!grid.value?.contains(document.activeElement)) {
      const first = visibleRows.value.find((row) => row.kind === 'cells' && row.top >= el.scrollTop)
      if (first?.kind === 'cells') {
        focusIndex.value = first.start
      }
    }
  })
}

function scrollToTop(top: number) {
  const el = scroller.value
  if (el) {
    el.scrollTop = top
    scrollTop.value = el.scrollTop
  }
}

function jump(tab: string) {
  query.value = ''
  nextTick(() => {
    const index = sections.value.findIndex((section) => section.tab === tab)
    const header = layout.value.rows.find((row) => row.kind === 'header' && row.section === index)
    if (header) {
      scrollToTop(header.top)
      const next = layout.value.rows[header.index + 1]
      if (next?.kind === 'cells') {
        focusIndex.value = next.start
      }
    }
  })
}

function choose(index: number, variant?: string) {
  const item = layout.value.items[index]
  if (item) {
    focusIndex.value = index
    emit('pick', item, variant ?? glyph(item))
  }
}

function openVariants(index: number) {
  const item = layout.value.items[index]
  const row = layout.value.rows[layout.value.itemRow[index] ?? -1]
  if (!item || item.kind !== 'system' || !item.skins || row?.kind !== 'cells') {
    return
  }
  const column = index - row.start
  const left = Math.min(Math.max(PAD, inset.value + column * CELL - CELL * 2.5), width.value - PAD - CELL * 6 - 12)
  const above = row.top - CELL - 18
  variants.value = { index, top: above >= scrollTop.value + 2 ? above : row.top + CELL + 4, left }
}

function variantList(index: number): string[] {
  const item = layout.value.items[index]
  return item?.kind === 'system' && item.skins ? [item.emoji, ...item.skins] : []
}

function chooseVariant(text: string) {
  const current = variants.value
  variants.value = null
  if (current) {
    choose(current.index, text)
    focusCell(current.index)
  }
}

function onGridClick(event: MouseEvent) {
  if (suppressClick) {
    suppressClick = false
    return
  }
  const index = indexOf(event.target)
  if (index !== null) {
    choose(index)
  }
}

function onPointerOver(event: PointerEvent) {
  if (event.pointerType === 'mouse') {
    hoverIndex.value = indexOf(event.target)
  }
}

function cancelPress() {
  if (press) {
    clearTimeout(press.timer)
    press = null
  }
}

function onPointerDown(event: PointerEvent) {
  cancelPress()
  const index = indexOf(event.target)
  if (index === null || event.pointerType === 'mouse') {
    return
  }
  press = {
    x: event.clientX,
    y: event.clientY,
    timer: setTimeout(() => {
      press = null
      suppressClick = true
      openVariants(index)
    }, 450),
  }
}

function onPointerMove(event: PointerEvent) {
  if (press && Math.hypot(event.clientX - press.x, event.clientY - press.y) > 10) {
    cancelPress()
  }
}

function onContextMenu(event: MouseEvent) {
  const index = indexOf(event.target)
  const item = index === null ? null : layout.value.items[index]
  if (index !== null && item?.kind === 'system' && item.skins) {
    event.preventDefault()
    cancelPress()
    openVariants(index)
  }
}

function ensureVisible(index: number) {
  const row = layout.value.rows[layout.value.itemRow[index] ?? -1]
  const el = scroller.value
  if (!row || !el) {
    return
  }
  if (row.top - HEADER < el.scrollTop) {
    scrollToTop(Math.max(0, row.top - HEADER))
  } else if (row.top + CELL > el.scrollTop + viewport.value) {
    scrollToTop(row.top + CELL - viewport.value + PAD)
  }
}

function focusCell(index: number) {
  const count = layout.value.items.length
  if (!count) {
    return
  }
  const next = Math.min(Math.max(0, index), count - 1)
  focusIndex.value = next
  ensureVisible(next)
  nextTick(() => grid.value?.querySelector<HTMLElement>(`[data-i="${next}"]`)?.focus({ preventScroll: true }))
}

function vertical(index: number, step: number): number {
  const { rows, itemRow } = layout.value
  const rowIndex = itemRow[index] ?? 0
  const row = rows[rowIndex]
  if (row?.kind !== 'cells') {
    return index
  }
  const column = index - row.start
  for (let next = rowIndex + step; next >= 0 && next < rows.length; next += step) {
    const candidate = rows[next]
    if (candidate?.kind === 'cells') {
      return candidate.start + Math.min(column, candidate.count - 1)
    }
  }
  return index
}

function onGridKeydown(event: KeyboardEvent) {
  const index = focusIndex.value
  const row = layout.value.rows[layout.value.itemRow[index] ?? -1]
  const page = Math.max(1, Math.floor(viewport.value / CELL) - 1)
  let next: number | null = null

  if (event.key === 'ArrowRight') {
    next = index + 1
  } else if (event.key === 'ArrowLeft') {
    next = index - 1
  } else if (event.key === 'ArrowDown') {
    next = vertical(index, 1)
  } else if (event.key === 'ArrowUp') {
    if (vertical(index, -1) === index) {
      event.preventDefault()
      search.value?.focus()
      return
    }
    next = vertical(index, -1)
  } else if (event.key === 'PageDown' || event.key === 'PageUp') {
    next = index
    for (let step = 0; step < page; step++) {
      next = vertical(next, event.key === 'PageDown' ? 1 : -1)
    }
  } else if (event.key === 'Home') {
    next = event.ctrlKey || event.metaKey || row?.kind !== 'cells' ? 0 : row.start
  } else if (event.key === 'End') {
    next =
      event.ctrlKey || event.metaKey || row?.kind !== 'cells'
        ? layout.value.items.length - 1
        : row.start + row.count - 1
  } else if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault()
    choose(index)
    return
  } else if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
    search.value?.focus()
    return
  }

  if (next !== null) {
    event.preventDefault()
    focusCell(next)
  }
}

function onSearchKeydown(event: KeyboardEvent) {
  if (event.key === 'ArrowDown') {
    event.preventDefault()
    focusCell(searching.value ? 0 : focusIndex.value)
  } else if (event.key === 'Enter') {
    event.preventDefault()
    if (searching.value && layout.value.items.length) {
      choose(0)
    }
  }
}

function onKeydown(event: KeyboardEvent) {
  if (event.key !== 'Escape') {
    return
  }
  event.preventDefault()
  event.stopPropagation()
  if (variants.value) {
    const index = variants.value.index
    variants.value = null
    focusCell(index)
  } else if (toneMenu.value) {
    toneMenu.value = false
  } else if (query.value) {
    query.value = ''
    search.value?.focus()
  } else {
    emit('close')
  }
}

function pickTone(value: number) {
  setTone(value)
  toneMenu.value = false
}

watch(query, () => {
  focusIndex.value = 0
  hoverIndex.value = null
  variants.value = null
  scrollToTop(0)
})

onMounted(() => {
  void load()
  void sync()
  measure()
  if (scroller.value && typeof ResizeObserver !== 'undefined') {
    observer = new ResizeObserver(measure)
    observer.observe(scroller.value)
  }
  if (props.autofocus) {
    search.value?.focus({ preventScroll: true })
  }
})

onBeforeUnmount(() => {
  cancelAnimationFrame(frame)
  cancelPress()
  observer?.disconnect()
})

defineExpose({ focus: () => search.value?.focus({ preventScroll: true }) })
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col text-ink" data-emoji-picker @keydown="onKeydown">
    <div class="px-3 pt-3">
      <label class="flex h-10 items-center gap-2 rounded-xl bg-tile px-3 focus-within:ring-2 focus-within:ring-accent">
        <span class="shrink-0 text-mute">
          <AppIcon name="search-outline" :size="18" />
        </span>
        <input
          ref="search"
          v-model="query"
          type="search"
          :placeholder="t('webui.emoji.search')"
          :aria-label="t('webui.emoji.search')"
          :aria-controls="`${uid}-grid`"
          autocomplete="off"
          spellcheck="false"
          enterkeyhint="done"
          class="min-w-0 flex-1 bg-transparent text-[15px] outline-none placeholder:text-mute [&::-webkit-search-cancel-button]:hidden"
          @keydown="onSearchKeydown"
        />
        <button
          v-if="query"
          type="button"
          :aria-label="t('webui.common.clear_search')"
          class="flex size-6 shrink-0 items-center justify-center text-mute hover:text-ink"
          @click="query = ''"
        >
          <AppIcon name="close-circle" :size="18" />
        </button>
      </label>
    </div>

    <div class="flex shrink-0 border-b border-line px-1.5 pt-1">
      <button
        v-for="tab in tabs"
        :key="tab.id"
        type="button"
        :aria-label="tab.label"
        :title="tab.label"
        :aria-current="activeTab === tab.id ? 'true' : undefined"
        class="flex h-[38px] min-w-0 flex-1 items-center justify-center"
        :class="activeTab === tab.id ? 'text-ink shadow-[inset_0_-2px_0_var(--color-ink)]' : 'text-mute hover:text-ink'"
        data-emoji-tab
        @click="jump(tab.id)"
      >
        <img v-if="tab.image" :src="tab.image" alt="" class="size-5 object-contain" draggable="false" />
        <AppIcon v-else-if="tab.icon" :name="tab.icon" :size="19" />
      </button>
    </div>

    <div
      ref="scroller"
      class="relative min-h-0 flex-1 overflow-y-auto overscroll-contain select-none [-webkit-touch-callout:none]"
      @scroll.passive="onScroll"
    >
      <div v-if="loading" class="grid grid-cols-8 gap-0.5 p-3" aria-hidden="true">
        <span v-for="n in 24" :key="n" class="size-10 rounded-[10px] bg-tile" />
      </div>
      <div
        v-else-if="failed && !layout.items.length"
        class="flex h-full flex-col items-center justify-center gap-2 px-6 text-center text-small text-mute"
      >
        {{ t('webui.emoji.load_failed') }}
        <button type="button" class="font-semibold text-accent" @click="load">{{ t('webui.common.try_again') }}</button>
      </div>
      <div
        v-else-if="searching && !layout.items.length"
        role="status"
        class="flex h-full flex-col items-center justify-center gap-1.5 px-6 pb-4 text-center text-[14px] text-mute"
      >
        <span class="font-emoji text-[30px] leading-none" aria-hidden="true">&#x1F50D;</span>
        {{ t('webui.emoji.no_match', { query: query.trim() }) }}
      </div>
      <div
        v-else
        :id="`${uid}-grid`"
        ref="grid"
        role="grid"
        :aria-label="searching ? t('webui.emoji.search_results') : t('webui.emoji.label')"
        :aria-rowcount="layout.rows.length"
        class="relative w-full"
        :style="{ height: `${layout.height}px` }"
        @click="onGridClick"
        @pointerover="onPointerOver"
        @pointerleave="hoverIndex = null"
        @pointerdown="onPointerDown"
        @pointermove="onPointerMove"
        @pointerup="cancelPress"
        @pointercancel="cancelPress"
        @contextmenu="onContextMenu"
        @keydown="onGridKeydown"
      >
        <div
          v-for="row in visibleRows"
          :key="row.key"
          role="row"
          :aria-rowindex="row.index + 1"
          class="absolute top-0 flex items-end"
          :style="{
            transform: `translateY(${row.top}px)`,
            height: `${row.kind === 'header' ? HEADER : CELL}px`,
            left: `${inset}px`,
            right: `${inset}px`,
          }"
        >
          <span
            v-if="row.kind === 'header'"
            role="rowheader"
            class="truncate px-1 pb-1.5 text-caption font-semibold tracking-[0.02em] text-mute"
          >
            {{ row.label }}
          </span>
          <template v-else>
            <span
              v-for="cell in cells(row)"
              :key="cell.item.key"
              role="gridcell"
              :data-i="cell.index"
              :tabindex="cell.index === focusIndex ? 0 : -1"
              :aria-label="cell.item.kind === 'custom' ? shortcodeOf(cell.item) : cell.item.name"
              class="flex size-10 shrink-0 cursor-pointer items-center justify-center rounded-[10px] outline-none hover:bg-tile focus-visible:ring-2 focus-visible:ring-accent"
              :class="cell.index === hoverIndex ? 'bg-tile' : ''"
            >
              <img
                v-if="cell.item.kind === 'custom'"
                :src="cell.item.url"
                alt=""
                class="size-7 object-contain"
                loading="lazy"
                decoding="async"
                draggable="false"
              />
              <span v-else class="font-emoji text-[26px] leading-none" aria-hidden="true">{{ glyph(cell.item) }}</span>
            </span>
          </template>
        </div>

        <div
          v-if="variants"
          role="group"
          :aria-label="t('webui.emoji.skin_tones')"
          class="absolute z-10 flex gap-0.5 rounded-2xl border border-line bg-surface p-1.5 shadow-dock"
          :style="{ top: `${variants.top}px`, left: `${variants.left}px` }"
          data-emoji-variants
        >
          <button
            v-for="(text, position) in variantList(variants.index)"
            :key="text"
            type="button"
            :aria-label="
              position === 0 ? t('webui.emoji.no_skin_tone') : t('webui.emoji.skin_tone_number', { number: position })
            "
            class="flex size-10 items-center justify-center rounded-[10px] hover:bg-tile focus-visible:ring-2 focus-visible:ring-accent focus-visible:outline-none"
            @click.stop="chooseVariant(text)"
          >
            <span class="font-emoji text-[26px] leading-none" aria-hidden="true">{{ text }}</span>
          </button>
        </div>
      </div>
    </div>

    <div class="flex h-[58px] shrink-0 items-center gap-2.5 border-t border-line px-3.5">
      <template v-if="toneMenu">
        <span class="text-caption font-semibold text-mute">{{ t('webui.emoji.skin_tone') }}</span>
        <span class="ml-auto flex gap-0.5">
          <button
            v-for="value in 6"
            :key="value"
            type="button"
            :aria-label="
              value === 1 ? t('webui.emoji.no_skin_tone') : t('webui.emoji.skin_tone_number', { number: value - 1 })
            "
            :aria-pressed="tone === value - 1"
            class="flex size-9 items-center justify-center rounded-[10px] hover:bg-tile"
            :class="tone === value - 1 ? 'bg-tile' : ''"
            @click="pickTone(value - 1)"
          >
            <span class="font-emoji text-[22px] leading-none" aria-hidden="true">{{ toneGlyph(value - 1) }}</span>
          </button>
        </span>
      </template>
      <template v-else>
        <template v-if="preview">
          <img
            v-if="preview.kind === 'custom'"
            :src="preview.url"
            alt=""
            class="size-[30px] shrink-0 object-contain"
            draggable="false"
          />
          <span v-else class="font-emoji text-[30px] leading-none" aria-hidden="true">{{ glyph(preview) }}</span>
          <span class="flex min-w-0 flex-col leading-[1.25]">
            <b class="truncate text-[14px]">{{ preview.kind === 'custom' ? preview.shortcode : preview.name }}</b>
            <span class="truncate text-caption text-mute">
              {{
                preview.kind === 'custom'
                  ? t('webui.emoji.custom_shortcode', { shortcode: shortcodeOf(preview) })
                  : shortcodeOf(preview)
              }}
            </span>
          </span>
        </template>
        <button
          type="button"
          :aria-expanded="toneMenu"
          :aria-label="
            tone === 0 ? t('webui.emoji.skin_tone_current_none') : t('webui.emoji.skin_tone_current', { number: tone })
          "
          class="ml-auto flex h-9 shrink-0 items-center gap-1.5 rounded-full pr-1.5 pl-2.5 text-caption text-mute hover:bg-tile hover:text-ink"
          @click="toneMenu = true"
        >
          {{ t('webui.emoji.skin_tone') }}
          <span class="font-emoji text-[20px] leading-none" aria-hidden="true">{{ toneGlyph(tone) }}</span>
        </button>
      </template>
    </div>
  </div>
</template>
