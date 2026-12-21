<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { cvLabel, displayTitle, type PortfolioViewModel } from '../model'
import PfIcon from './PfIcon.vue'
import PfLinkText from './PfLinkText.vue'
import PfRoot from './PfRoot.vue'
import PfText from './PfText.vue'

interface CvSection {
  title: string | null
  lines: string[]
}

const props = defineProps<{
  model: Pick<PortfolioViewModel, 'account' | 'settings'>
}>()

const emit = defineEmits<{
  close: []
}>()

const { t } = useI18n()
const panel = ref<HTMLElement | null>(null)
let restore: HTMLElement | null = null

function trimBlank(lines: string[]): string[] {
  const out = [...lines]
  while (out.length && !out[0]) {
    out.shift()
  }
  while (out.length && !out[out.length - 1]) {
    out.pop()
  }
  return out.filter((line, index) => line || out[index - 1])
}

const sections = computed<CvSection[]>(() => {
  const out: CvSection[] = []
  let current: CvSection = { title: null, lines: [] }
  for (const raw of (props.model.settings.cv ?? '').split('\n')) {
    const heading = raw.match(/^#{1,3}\s+(.+)$/)
    if (heading) {
      out.push(current)
      current = { title: heading[1].trim(), lines: [] }
      continue
    }
    current.lines.push(raw.trim())
  }
  out.push(current)
  return out
    .map((section) => ({ title: section.title, lines: trimBlank(section.lines) }))
    .filter((section) => section.title || section.lines.length)
})

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape') {
    emit('close')
  }
}

onMounted(() => {
  restore = document.activeElement instanceof HTMLElement ? document.activeElement : null
  document.documentElement.style.overflow = 'hidden'
  window.addEventListener('keydown', onKeydown)
  panel.value?.focus()
})

onBeforeUnmount(() => {
  document.documentElement.style.overflow = ''
  window.removeEventListener('keydown', onKeydown)
  restore?.focus()
})
</script>

<template>
  <Teleport to="body">
    <PfRoot :settings="model.settings">
      <div
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-3 sm:p-8"
        @click.self="emit('close')"
      >
        <div
          ref="panel"
          role="dialog"
          aria-modal="true"
          aria-labelledby="portfolio-cv-title"
          tabindex="-1"
          class="flex max-h-full w-full max-w-[680px] flex-col overflow-hidden rounded-2xl bg-(--pf-bg) shadow-2xl outline-none"
          data-portfolio-cv
        >
          <header class="flex items-center justify-between gap-4 border-b border-(--pf-line) py-4 pr-4 pl-6">
            <div class="flex min-w-0 flex-col">
              <h2 id="portfolio-cv-title" class="pf-display text-[26px] leading-tight wrap-anywhere">
                {{ cvLabel(model.settings, t) }}
              </h2>
              <span class="truncate text-[13px] text-(--pf-mute)">
                <PfText :text="displayTitle(model)" :emojis="model.account.emojis" />
              </span>
            </div>
            <button
              type="button"
              :aria-label="t('webui.common.close')"
              class="flex size-11 shrink-0 items-center justify-center rounded-full bg-(--pf-tile) hover:bg-(--pf-line)"
              @click="emit('close')"
            >
              <PfIcon name="close" :size="18" />
            </button>
          </header>
          <div class="flex flex-col gap-6 overflow-y-auto px-6 pt-5 pb-8 text-[15px] leading-[1.6]">
            <section v-for="(section, index) in sections" :key="index" class="flex flex-col gap-1">
              <h3
                v-if="section.title"
                class="pb-1 text-[12px] font-semibold tracking-[0.08em] text-(--pf-mute) uppercase"
              >
                {{ section.title }}
              </h3>
              <template v-for="(line, row) in section.lines" :key="row">
                <p v-if="line" class="text-pretty wrap-anywhere">
                  <PfLinkText :text="line" :emojis="model.account.emojis" />
                </p>
                <div v-else class="h-2" aria-hidden="true" />
              </template>
            </section>
          </div>
        </div>
      </div>
    </PfRoot>
  </Teleport>
</template>
