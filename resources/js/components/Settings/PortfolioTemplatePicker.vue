<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { PortfolioTemplate } from '@/portfolio/types'

const { t } = useI18n()
const model = defineModel<PortfolioTemplate>({ required: true })

const TEMPLATES: { key: PortfolioTemplate; label: string; description: string }[] = [
  {
    key: 'gallery',
    label: 'webui.settings.portfolio_template_picker.gallery',
    description: 'webui.settings.portfolio_template_picker.gallery_description',
  },
  {
    key: 'editorial',
    label: 'webui.settings.portfolio_template_picker.editorial',
    description: 'webui.settings.portfolio_template_picker.editorial_description',
  },
  {
    key: 'darkroom',
    label: 'webui.settings.portfolio_template_picker.darkroom',
    description: 'webui.settings.portfolio_template_picker.darkroom_description',
  },
  {
    key: 'index',
    label: 'webui.settings.portfolio_template_picker.index',
    description: 'webui.settings.portfolio_template_picker.index_description',
  },
]
function onKeydown(event: KeyboardEvent, index: number) {
  const step =
    event.key === 'ArrowRight' || event.key === 'ArrowDown'
      ? 1
      : event.key === 'ArrowLeft' || event.key === 'ArrowUp'
        ? -1
        : 0
  if (!step) {
    return
  }
  event.preventDefault()
  const next = (index + step + TEMPLATES.length) % TEMPLATES.length
  model.value = TEMPLATES[next].key
  const group = (event.currentTarget as HTMLElement).parentElement
  group?.querySelectorAll<HTMLElement>('[role="radio"]')[next]?.focus()
}
</script>

<template>
  <div
    role="radiogroup"
    :aria-label="t('webui.settings.portfolio_template_picker.label')"
    class="grid grid-cols-2 gap-2"
  >
    <button
      v-for="(item, index) in TEMPLATES"
      :key="item.key"
      type="button"
      role="radio"
      :aria-checked="model === item.key"
      :tabindex="model === item.key ? 0 : -1"
      class="flex flex-col gap-2.5 rounded-2xl border p-3 text-left"
      :class="
        model === item.key ? 'border-ink shadow-[inset_0_0_0_1px_var(--color-ink)]' : 'border-line hover:border-edge'
      "
      @click="model = item.key"
      @keydown="onKeydown($event, index)"
    >
      <span
        aria-hidden="true"
        class="flex aspect-[4/3] w-full overflow-hidden rounded-lg p-2"
        :class="item.key === 'darkroom' ? 'bg-[#0b0b0c]' : 'bg-tile'"
      >
        <span v-if="item.key === 'gallery'" class="flex w-full flex-col items-center gap-1">
          <span class="size-2.5 rounded-full bg-mute" />
          <span class="h-1 w-1/3 rounded-full bg-ink" />
          <span class="mt-0.5 h-px w-full bg-faint" />
          <span class="grid w-full flex-1 grid-cols-3 gap-0.5">
            <span v-for="n in 6" :key="n" class="rounded-[2px] bg-faint" />
          </span>
        </span>
        <span v-else-if="item.key === 'editorial'" class="flex w-full flex-col gap-1">
          <span class="h-1/3 w-full rounded-[2px] bg-faint" />
          <span class="h-2 w-1/2 rounded-full bg-ink" />
          <span class="flex flex-1 gap-0.5">
            <span class="flex-[1.5] rounded-[2px] bg-faint" />
            <span class="flex-[0.8] rounded-[2px] bg-faint" />
            <span class="flex-[1.2] rounded-[2px] bg-faint" />
          </span>
        </span>
        <span v-else-if="item.key === 'darkroom'" class="flex w-full flex-col gap-1">
          <span class="h-1 w-1/4 rounded-full bg-[#f5f5f7]" />
          <span class="flex flex-1 gap-0.5">
            <span class="flex flex-1 flex-col gap-0.5">
              <span class="flex-[1.4] bg-[#3a3a3c]" />
              <span class="flex-1 bg-[#3a3a3c]" />
            </span>
            <span class="flex flex-1 flex-col gap-0.5">
              <span class="flex-1 bg-[#3a3a3c]" />
              <span class="flex-[1.6] bg-[#3a3a3c]" />
            </span>
            <span class="flex flex-1 flex-col gap-0.5">
              <span class="flex-[1.2] bg-[#3a3a3c]" />
              <span class="flex-1 bg-[#3a3a3c]" />
            </span>
          </span>
        </span>
        <span v-else class="flex w-full gap-1.5">
          <span class="flex w-1/3 flex-col gap-1">
            <span class="h-1.5 w-3/4 rounded-full bg-ink" />
            <span class="h-1 w-full rounded-full bg-faint" />
            <span class="h-1 w-2/3 rounded-full bg-faint" />
            <span class="mt-1 h-px w-full bg-faint" />
            <span class="h-px w-full bg-faint" />
          </span>
          <span class="grid flex-1 grid-cols-2 gap-1">
            <span v-for="n in 4" :key="n" class="rounded-[2px] bg-faint" />
          </span>
        </span>
      </span>
      <span class="flex flex-col gap-0.5">
        <span class="text-[15px] font-semibold">{{ t(item.label) }}</span>
        <span class="text-caption text-mute">{{ t(item.description) }}</span>
      </span>
    </button>
  </div>
</template>
