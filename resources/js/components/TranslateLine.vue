<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import type { Translatable } from '@/composables/useTranslation'
import { languageName } from '@/lib/languages'

const props = withDefaults(
  defineProps<{
    t: Translatable
    size?: 'sm' | 'md'
    tone?: 'default' | 'overlay'
  }>(),
  { size: 'md', tone: 'default' },
)

const root = ref<HTMLElement | null>(null)
let observer: IntersectionObserver | null = null

const name = computed(() => languageName(props.t.from.value))
const strong = computed(() => (props.tone === 'overlay' ? 'text-white' : 'text-ink'))

onMounted(() => {
  if (!root.value || typeof IntersectionObserver === 'undefined') {
    props.t.activate()
    return
  }
  observer = new IntersectionObserver(
    (entries) => {
      if (entries.some((entry) => entry.isIntersecting)) {
        props.t.activate()
        observer?.disconnect()
        observer = null
      }
    },
    { rootMargin: '200px 0px' },
  )
  observer.observe(root.value)
})

onBeforeUnmount(() => observer?.disconnect())
</script>

<template>
  <div
    ref="root"
    data-translate-line
    aria-live="polite"
    :class="[
      t.available.value ? 'flex min-h-5 flex-wrap items-center gap-x-1.5 gap-y-0.5' : 'h-0',
      size === 'sm' ? 'text-caption' : 'text-small',
      tone === 'overlay' ? 'text-white/75' : 'text-mute',
    ]"
  >
    <template v-if="t.available.value">
      <button
        v-if="t.state.value === 'offer'"
        type="button"
        class="inline-flex items-center gap-1.5 rounded-sm text-left"
        @click="t.translate()"
      >
        <AppIcon name="language-outline" :size="size === 'sm' ? 14 : 15" />
        <span class="font-semibold hover:underline" :class="strong">Translate from {{ name }}</span>
      </button>
      <span v-else-if="t.state.value === 'busy'" class="inline-flex items-center gap-1.5">
        <span
          aria-hidden="true"
          class="size-3 shrink-0 rounded-full border-2 border-current/25 border-t-current motion-safe:animate-spin"
        />
        Translating
      </span>
      <template v-else-if="t.state.value === 'shown'">
        <span class="inline-flex items-center gap-1.5">
          <AppIcon name="language-outline" :size="size === 'sm' ? 14 : 15" />
          Translated from {{ name }}{{ t.detected.value ? ' (detected)' : '' }}
          <span aria-hidden="true">·</span>
        </span>
        <button type="button" class="font-semibold hover:underline" :class="strong" @click="t.showOriginal()">
          Show original
        </button>
      </template>
      <template v-else>
        <span class="inline-flex items-center gap-1.5" :title="t.error.value ?? undefined">
          <AppIcon name="alert-circle-outline" :size="size === 'sm' ? 14 : 15" />
          Couldn't translate
          <span aria-hidden="true">·</span>
        </span>
        <button type="button" class="font-semibold hover:underline" :class="strong" @click="t.translate()">
          Try again
        </button>
      </template>
    </template>
  </div>
</template>
