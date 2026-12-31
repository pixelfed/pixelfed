<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import ModalShell from '@/components/ModalShell.vue'
import { useUploadBrandImage } from '@/composables/useAdminServer'
import { getErrorMessage } from '@/lib/http'
import { BRAND_ACCEPT, hasClearEdges, loadImage, logoFile, visibleShare } from '@/utils/brandImage'
import { colorInput, primaryButton } from '@/utils/form'

type Background = 'none' | 'white' | 'brand' | 'other'

const CHECKS = 'repeating-conic-gradient(var(--color-screen) 0 25%, var(--color-surface) 0 50%) 0 0 / 28px 28px'

const props = defineProps<{ file: File; slotName: 'logo' | 'logo_dark'; color: string; name: string }>()
const emit = defineEmits<{ saved: []; close: [] }>()

const upload = useUploadBrandImage()
const input = ref<HTMLInputElement | null>(null)
const file = ref(props.file)
const url = ref('')
const image = ref<HTMLImageElement | null>(null)
const zoom = ref(100)
const background = ref<Background>('none')
const other = ref('#ffffff')
const error = ref('')
const saving = ref(false)

const isDark = computed(() => props.slotName === 'logo_dark')
const title = computed(() => (isDark.value ? 'Add a logo for dark mode' : 'Add your logo'))
const fill = computed(() =>
  background.value === 'none'
    ? null
    : background.value === 'white'
      ? '#ffffff'
      : background.value === 'brand'
        ? props.color
        : other.value,
)
const choices = computed(() => [
  { key: 'none' as const, label: 'None', paint: CHECKS },
  { key: 'white' as const, label: 'White', paint: '#ffffff' },
  { key: 'brand' as const, label: 'Your color', paint: props.color },
  { key: 'other' as const, label: 'Other color', paint: other.value },
])
const problem = computed(() => {
  const picture = image.value
  if (!picture) {
    return ''
  }
  const hard = (behind: string) => hasClearEdges(picture) && visibleShare(picture, behind) < 0.35
  if (fill.value) {
    return hard(fill.value) ? 'Hard to see. The logo and background are too alike.' : ''
  }
  if (!isDark.value && hard('#ffffff')) {
    return 'Hard to see on white. Pick a background.'
  }
  if (hard('#0b0b0c')) {
    return isDark.value
      ? 'Hard to see in dark mode. Pick a background.'
      : 'Hard to see in dark mode. Pick a background, or add a second logo for dark mode.'
  }
  return ''
})
const art = computed(() => ({ width: `${zoom.value}%`, height: `${zoom.value}%` }))
const box = computed(() => ({ background: fill.value ?? 'transparent' }))

watch(
  file,
  async (value) => {
    URL.revokeObjectURL(url.value)
    url.value = URL.createObjectURL(value)
    image.value = null
    error.value = ''
    zoom.value = 100
    background.value = 'none'
    try {
      image.value = await loadImage(url.value)
    } catch (err) {
      error.value = getErrorMessage(err, 'That file could not be opened as an image.')
    }
  },
  { immediate: true },
)

watch(background, (value, before) => {
  if (before === 'none' && value !== 'none' && zoom.value === 100) {
    zoom.value = 72
  } else if (value === 'none' && zoom.value === 72) {
    zoom.value = 100
  }
})

function pick(event: Event) {
  const target = event.target as HTMLInputElement
  if (target.files?.[0]) {
    file.value = target.files[0]
  }
  target.value = ''
}

async function use() {
  if (!image.value || saving.value) {
    return
  }
  error.value = ''
  saving.value = true
  try {
    await upload.mutateAsync({
      slot: props.slotName,
      file: await logoFile(image.value, zoom.value / 100, fill.value),
    })
    emit('saved')
  } catch (err) {
    error.value = getErrorMessage(err, 'The logo could not be saved.')
  } finally {
    saving.value = false
  }
}

onBeforeUnmount(() => URL.revokeObjectURL(url.value))
</script>

<template>
  <ModalShell :label="title" panel="w-full max-w-[760px]" padding="p-4 sm:p-6" @close="emit('close')">
    <div class="flex max-h-[calc(100dvh-2rem)] flex-col gap-5 overflow-y-auto rounded-[32px] bg-surface p-5 sm:p-7">
      <h2 class="font-display text-title">{{ title }}</h2>
      <div class="grid gap-6 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]">
        <div class="flex flex-col gap-4">
          <div
            class="relative flex aspect-square w-full items-center justify-center overflow-hidden rounded-[22px] max-sm:max-h-64"
            :style="{ background: fill ?? CHECKS }"
          >
            <img v-if="image" :src="url" alt="" class="object-contain" :style="art" />
          </div>
          <label class="flex items-center gap-3 text-label">
            Size
            <input v-model.number="zoom" type="range" min="40" max="130" class="min-w-0 flex-1 accent-primary" />
          </label>
        </div>

        <div class="flex min-w-0 flex-col gap-5">
          <div class="flex flex-col gap-2.5">
            <span id="logo-background" class="text-small font-semibold text-mute">Background</span>
            <div role="radiogroup" aria-labelledby="logo-background" class="flex flex-wrap gap-2">
              <button
                v-for="choice in choices"
                :key="choice.key"
                type="button"
                role="radio"
                :aria-checked="background === choice.key"
                class="flex h-touch items-center gap-2 rounded-full border-2 pr-4 pl-1.5 text-small font-semibold"
                :class="background === choice.key ? 'border-ink' : 'border-line hover:border-edge'"
                @click="background = choice.key"
              >
                <span class="size-7 rounded-full border border-line" :style="{ background: choice.paint }" />
                {{ choice.label }}
              </button>
              <input
                v-if="background === 'other'"
                v-model="other"
                type="color"
                aria-label="Background color"
                :class="colorInput"
                class="size-touch"
              />
            </div>
            <span v-if="image" role="status" class="text-small" :class="problem ? 'text-like' : 'text-mute'">
              {{ problem || 'Easy to see everywhere' }}
            </span>
          </div>

          <div v-if="image" class="grid grid-cols-2 gap-2.5 text-caption font-semibold" aria-hidden="true">
            <div
              v-for="place in [
                { key: 'header', label: 'Header', size: 28, dark: isDark },
                { key: 'dark', label: 'Dark mode', size: 28, dark: true },
                { key: 'tab', label: 'Browser tab', size: 18, dark: false },
                { key: 'app', label: 'App icon', size: 56, dark: false },
              ].filter((place) => !isDark || place.key === 'dark')"
              :key="place.key"
              class="flex min-h-24 flex-col justify-between gap-2.5 rounded-[18px] p-3.5"
              :class="place.dark ? 'bg-[#0b0b0c] text-[#f5f5f7]' : 'bg-[#f5f5f7] text-[#111113]'"
            >
              <span class="opacity-60">{{ place.label }}</span>
              <span class="flex min-w-0 items-center gap-2">
                <span
                  class="flex shrink-0 items-center justify-center overflow-hidden rounded-[22%]"
                  :style="{
                    ...box,
                    ...(place.key === 'app' && !fill ? { background: '#ffffff' } : {}),
                    width: `${place.size}px`,
                    height: `${place.size}px`,
                  }"
                >
                  <img
                    :src="url"
                    alt=""
                    class="object-contain"
                    :style="
                      place.key === 'app' && !fill ? { width: `${zoom * 0.72}%`, height: `${zoom * 0.72}%` } : art
                    "
                  />
                </span>
                <span v-if="place.key !== 'app'" class="truncate font-display text-[17px] leading-6 font-bold">
                  {{ name }}
                </span>
              </span>
            </div>
          </div>
        </div>
      </div>

      <p v-if="error" role="alert" class="text-small text-like">{{ error }}</p>
      <div class="flex flex-wrap items-center gap-2.5">
        <span class="min-w-0 flex-1 truncate text-small text-mute">{{ file.name }}</span>
        <input ref="input" type="file" :accept="BRAND_ACCEPT" class="sr-only" tabindex="-1" @change="pick" />
        <button
          type="button"
          class="h-touch rounded-full bg-tile px-5 text-[15px] font-semibold hover:bg-hover"
          @click="input?.click()"
        >
          Pick another
        </button>
        <button type="button" :class="primaryButton" :disabled="!image || saving" @click="use">
          {{ saving ? 'Saving' : 'Use this logo' }}
        </button>
      </div>
    </div>
  </ModalShell>
</template>
