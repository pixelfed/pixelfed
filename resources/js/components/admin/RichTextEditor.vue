<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

withDefaults(
  defineProps<{
    label: string
    placeholder?: string
    minHeight?: number
  }>(),
  {
    placeholder: '',
    minHeight: 320,
  },
)

const { t } = useI18n()
const model = defineModel<string>({ required: true })

type Tool = { key: string; label: string; d: string; run: () => void; active?: () => boolean }

const editor = ref<HTMLElement | null>(null)
const mode = ref<'visual' | 'html'>('visual')
const linking = ref(false)
const linkUrl = ref('')
const linkError = ref('')
const states = ref<Record<string, boolean>>({})
let savedRange: Range | null = null

function exec(command: string, value?: string) {
  editor.value?.focus()
  document.execCommand(command, false, value)
  sync()
}

function block(tag: string) {
  const current = (document.queryCommandValue('formatBlock') || '').toLowerCase()
  exec('formatBlock', current === tag ? 'p' : tag)
}

const tools = computed<Tool[]>(() => [
  {
    key: 'bold',
    label: t('webui.admin.rich_text_editor.tool_bold'),
    d: 'M7 5h6a3.5 3.5 0 0 1 0 7H7zM7 12h7a3.5 3.5 0 0 1 0 7H7z',
    run: () => exec('bold'),
    active: () => document.queryCommandState('bold') && !isBlock('h2') && !isBlock('h3'),
  },
  {
    key: 'italic',
    label: t('webui.admin.rich_text_editor.tool_italic'),
    d: 'M10 5h8M6 19h8M14 5l-4 14',
    run: () => exec('italic'),
    active: () => document.queryCommandState('italic'),
  },
  {
    key: 'h2',
    label: t('webui.admin.rich_text_editor.tool_heading'),
    d: 'M6 5v14M18 5v14M6 12h12',
    run: () => block('h2'),
    active: () => isBlock('h2'),
  },
  {
    key: 'h3',
    label: t('webui.admin.rich_text_editor.tool_subheading'),
    d: 'M8 9v10M16 9v10M8 14h8',
    run: () => block('h3'),
    active: () => isBlock('h3'),
  },
  {
    key: 'ul',
    label: t('webui.admin.rich_text_editor.tool_bulleted_list'),
    d: 'M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01',
    run: () => exec('insertUnorderedList'),
    active: () => document.queryCommandState('insertUnorderedList'),
  },
  {
    key: 'ol',
    label: t('webui.admin.rich_text_editor.tool_numbered_list'),
    d: 'M10 6h10M10 12h10M10 18h10M4 4.5h1.5V9M3.5 9h3M3.5 14.5c.4-.7 2.8-.9 2.8.6 0 1.3-2.8 2-2.8 3.4h3',
    run: () => exec('insertOrderedList'),
    active: () => document.queryCommandState('insertOrderedList'),
  },
  {
    key: 'quote',
    label: t('webui.admin.rich_text_editor.tool_quote'),
    d: 'M6 7h5v5H8c0 3-1 4-2 5M14 7h5v5h-3c0 3-1 4-2 5',
    run: () => block('blockquote'),
    active: () => isBlock('blockquote'),
  },
  {
    key: 'link',
    label: t('webui.admin.rich_text_editor.tool_link'),
    d: 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1',
    run: () => openLink(),
  },
])

function isBlock(tag: string): boolean {
  return (document.queryCommandValue('formatBlock') || '').toLowerCase() === tag
}

function refreshStates() {
  if (mode.value !== 'visual' || !editor.value || !editor.value.contains(document.getSelection()?.anchorNode ?? null)) {
    return
  }
  const next: Record<string, boolean> = {}
  for (const tool of tools.value) {
    next[tool.key] = tool.active ? tool.active() : false
  }
  states.value = next
}

function sync() {
  if (editor.value) {
    const html = editor.value.innerHTML
    model.value = html === '<br>' || html === '<p><br></p>' ? '' : html
  }
  refreshStates()
}

function openLink() {
  const selection = document.getSelection()
  savedRange = selection && selection.rangeCount ? selection.getRangeAt(0).cloneRange() : null
  linkUrl.value = 'https://'
  linkError.value = ''
  linking.value = true
}

function applyLink() {
  const url = linkUrl.value.trim()
  if (!/^(https?:\/\/[^\s]+|mailto:[^\s]+)$/i.test(url)) {
    linkError.value = t('webui.admin.rich_text_editor.link_invalid')
    return
  }
  editor.value?.focus()
  const selection = document.getSelection()
  if (savedRange && selection) {
    selection.removeAllRanges()
    selection.addRange(savedRange)
  }
  if (selection && selection.isCollapsed) {
    exec('insertHTML', `<a href="${url.replace(/"/g, '&quot;')}">${url.replace(/</g, '&lt;')}</a>`)
  } else {
    exec('createLink', url)
  }
  linking.value = false
}

function paste(event: ClipboardEvent) {
  event.preventDefault()
  const text = event.clipboardData?.getData('text/plain') ?? ''
  document.execCommand('insertText', false, text)
  sync()
}

function load(html: string) {
  if (editor.value && editor.value.innerHTML !== html) {
    editor.value.innerHTML = html
  }
}

function setMode(next: 'visual' | 'html') {
  mode.value = next
  if (next === 'visual') {
    void nextTick(() => load(model.value))
  }
}

watch(model, (value) => {
  if (mode.value === 'visual' && editor.value && document.activeElement !== editor.value) {
    load(value)
  }
})

onMounted(() => {
  load(model.value)
  document.addEventListener('selectionchange', refreshStates)
  document.execCommand('defaultParagraphSeparator', false, 'p')
})

onBeforeUnmount(() => document.removeEventListener('selectionchange', refreshStates))
</script>

<template>
  <div class="flex flex-col overflow-hidden rounded-[18px] border border-edge bg-surface focus-within:border-ink">
    <div class="flex items-center gap-1 border-b border-line px-2 py-1.5">
      <div
        role="toolbar"
        :aria-label="t('webui.admin.rich_text_editor.formatting_label', { label })"
        class="flex min-w-0 flex-1 [scrollbar-width:none] items-center gap-0.5 overflow-x-auto"
      >
        <button
          v-for="tool in tools"
          :key="tool.key"
          type="button"
          :aria-label="tool.label"
          :title="tool.label"
          :aria-pressed="tool.active ? !!states[tool.key] : undefined"
          :disabled="mode === 'html'"
          class="inline-flex size-9 shrink-0 items-center justify-center rounded-[10px] hover:bg-tile disabled:opacity-30"
          :class="states[tool.key] ? 'bg-tile' : ''"
          @mousedown.prevent
          @click="tool.run"
        >
          <svg
            width="18"
            height="18"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
            stroke-linejoin="round"
            aria-hidden="true"
          >
            <path :d="tool.d" />
          </svg>
        </button>
      </div>
      <div
        role="radiogroup"
        :aria-label="t('webui.admin.rich_text_editor.view_label', { label })"
        class="flex shrink-0 gap-0.5 rounded-full bg-tile p-0.5"
      >
        <button
          v-for="option in ['visual', 'html'] as const"
          :key="option"
          type="button"
          role="radio"
          :aria-checked="mode === option"
          class="h-8 rounded-full px-3 text-caption font-semibold"
          :class="mode === option ? 'bg-surface text-ink shadow-sm' : 'text-mute'"
          @click="setMode(option)"
        >
          {{ option === 'visual' ? t('webui.common.edit') : t('webui.admin.rich_text_editor.html') }}
        </button>
      </div>
    </div>
    <form
      v-if="linking"
      class="flex flex-wrap items-center gap-2 border-b border-line px-3 py-2"
      @submit.prevent="applyLink"
    >
      <label :for="`${label}-link`" class="text-small font-semibold">
        {{ t('webui.admin.rich_text_editor.link_to') }}
      </label>
      <input
        :id="`${label}-link`"
        v-model="linkUrl"
        type="url"
        class="h-9 min-w-0 flex-1 rounded-[10px] border border-edge bg-surface px-3 text-[14px] outline-none focus-visible:border-ink"
      />
      <button type="submit" class="h-9 rounded-full bg-ink px-4 text-small font-semibold text-bg">
        {{ t('webui.admin.rich_text_editor.add_link') }}
      </button>
      <button type="button" class="h-9 rounded-full px-3 text-small font-semibold" @click="linking = false">
        {{ t('webui.common.cancel') }}
      </button>
      <span v-if="linkError" class="basis-full text-caption text-like" role="alert">{{ linkError }}</span>
    </form>
    <div
      v-show="mode === 'visual'"
      ref="editor"
      contenteditable="true"
      role="textbox"
      aria-multiline="true"
      :aria-label="label"
      :data-placeholder="placeholder"
      class="rte-content overflow-y-auto px-5 py-4 outline-none"
      :style="{ minHeight: `${minHeight}px`, maxHeight: '70vh' }"
      @input="sync"
      @blur="sync"
      @paste="paste"
    />
    <textarea
      v-if="mode === 'html'"
      v-model="model"
      :aria-label="t('webui.admin.rich_text_editor.html_label', { label })"
      spellcheck="false"
      class="block w-full resize-y bg-surface px-5 py-4 font-mono text-[13px] leading-[1.5] outline-none"
      :style="{ minHeight: `${minHeight}px` }"
    />
  </div>
</template>

<style scoped>
.rte-content {
  color: var(--color-ink-soft);
  font-size: 16px;
  line-height: 1.65;
  overflow-wrap: anywhere;
}

.rte-content:empty::before {
  content: attr(data-placeholder);
  color: var(--color-mute);
}

.rte-content :deep(:where(h1, h2, h3, h4)) {
  margin: 1.5rem 0 0.5rem;
  color: var(--color-ink);
  font-family: var(--font-display);
  font-weight: 700;
  line-height: 1.25;
  letter-spacing: -0.03em;
}

.rte-content :deep(:where(h1, h2)) {
  font-size: 1.25rem;
}

.rte-content :deep(h3) {
  font-size: 1.0625rem;
}

.rte-content :deep(:where(p, ul, ol, blockquote, pre, table)) {
  margin: 0 0 0.875rem;
}

.rte-content :deep(:where(ul, ol)) {
  padding-left: 1.5rem;
}

.rte-content :deep(ul) {
  list-style: disc;
}

.rte-content :deep(ol) {
  list-style: decimal;
}

.rte-content :deep(blockquote) {
  border-left: 3px solid var(--color-edge);
  padding-left: 0.875rem;
}

.rte-content :deep(a) {
  color: var(--color-accent);
  text-decoration: underline;
}

.rte-content > :deep(:first-child) {
  margin-top: 0;
}
</style>
