<script setup lang="ts">
import { computed, nextTick, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import EmojiButton from '@/components/emoji/EmojiButton.vue'
import type { IconName } from '@/utils/ionicons'
import { applyFormat, markdownHelp, type MarkdownFormat } from '@/utils/markdown'

const props = defineProps<{
  textarea: HTMLTextAreaElement | null
}>()

const text = defineModel<string>({ required: true })

const { t } = useI18n()
const help = ref(false)
const rows = computed(() => markdownHelp(t))
const helpId = useId()

const BUTTONS: { kind: MarkdownFormat; label: string; icon?: IconName; glyph?: string; glyphClass?: string }[] = [
  { kind: 'bold', label: 'webui.groups.group_format_bar.bold', glyph: 'B', glyphClass: 'font-extrabold' },
  { kind: 'italic', label: 'webui.groups.group_format_bar.italics', glyph: 'I', glyphClass: 'font-serif italic' },
  { kind: 'list', label: 'webui.groups.group_format_bar.list', icon: 'list-outline' },
  {
    kind: 'quote',
    label: 'webui.groups.group_format_bar.quote',
    glyph: '“',
    glyphClass: 'translate-y-1 text-[24px] leading-none font-bold',
  },
  { kind: 'code', label: 'webui.groups.group_format_bar.code', icon: 'code-slash-outline' },
  { kind: 'link', label: 'webui.groups.group_format_bar.link', icon: 'link-outline' },
]

async function format(kind: MarkdownFormat) {
  const el = props.textarea
  const start = el?.selectionStart ?? text.value.length
  const end = el?.selectionEnd ?? start
  const result = applyFormat(kind, text.value, start, end)
  text.value = result.value
  await nextTick()
  el?.focus()
  el?.setSelectionRange(result.start, result.end)
}

const tool =
  'flex h-[34px] min-w-9 items-center justify-center rounded-[10px] px-2 text-[15px] text-ink hover:bg-screen focus-visible:outline-2 focus-visible:outline-ink'
</script>

<template>
  <div class="flex flex-col gap-2" data-group-format-bar>
    <div
      role="toolbar"
      :aria-label="t('webui.groups.group_format_bar.toolbar_label')"
      class="flex items-center gap-0.5"
    >
      <button
        v-for="button in BUTTONS"
        :key="button.kind"
        type="button"
        :class="tool"
        :aria-label="t(button.label)"
        :title="t(button.label)"
        :data-format="button.kind"
        @mousedown.prevent
        @click="format(button.kind)"
      >
        <AppIcon v-if="button.icon" :name="button.icon" :size="18" />
        <span v-else aria-hidden="true" :class="button.glyphClass">{{ button.glyph }}</span>
      </button>
      <EmojiButton
        :field="textarea"
        :size="19"
        button-class="h-[34px] min-w-9 rounded-[10px] px-2 focus-visible:outline-2 focus-visible:outline-ink"
        active-class="bg-screen text-ink"
        idle-class="text-ink hover:bg-screen"
      />
      <button
        type="button"
        :class="[tool, 'ml-auto', help ? 'bg-screen' : '']"
        :aria-label="t('webui.groups.group_format_bar.help')"
        :title="t('webui.groups.group_format_bar.help')"
        :aria-expanded="help"
        :aria-controls="helpId"
        data-format-help
        @click="help = !help"
      >
        <AppIcon name="help-circle-outline" :size="19" />
      </button>
    </div>

    <div v-if="help" :id="helpId" class="flex flex-col rounded-2xl bg-bg px-4 py-2 text-[14px]" data-format-sheet>
      <span class="py-1.5 text-[15px] font-semibold">{{ t('webui.groups.group_format_bar.toolbar_label') }}</span>
      <span
        v-for="row in rows"
        :key="row.source"
        class="flex items-center justify-between gap-3 border-t border-line py-1.5"
      >
        <code class="font-mono text-[13px]">{{ row.source }}</code>
        <strong v-if="row.mark === 'strong'">{{ row.result }}</strong>
        <em v-else-if="row.mark === 'em'">{{ row.result }}</em>
        <code v-else-if="row.mark === 'code'" class="rounded-sm bg-tile px-1 font-mono text-[0.92em]">
          {{ row.result }}
        </code>
        <span v-else class="text-ink-soft">{{ row.result }}</span>
      </span>
    </div>
  </div>
</template>
