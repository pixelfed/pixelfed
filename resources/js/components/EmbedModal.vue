<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { fetchOEmbed } from '@/api/embed'
import { keys } from '@/api/keys'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useLayout } from '@/composables/useLayout'
import {
  DEFAULT_EMBED_OPTIONS,
  EMBED_GRID_SIZES,
  EMBED_WIDTH,
  embedIframeCode,
  embedLabel,
  embedScriptCode,
  embedSrc,
  type EmbedMode,
  type EmbedOptions,
  type EmbedTarget,
  type EmbedTheme,
} from '@/utils/embed'

const props = withDefaults(
  defineProps<{
    target: EmbedTarget
    own?: boolean
  }>(),
  {
    own: false,
  },
)

const emit = defineEmits<{
  close: []
}>()

const THEMES: { key: EmbedTheme; label: string }[] = [
  { key: 'auto', label: 'Auto' },
  { key: 'light', label: 'Light' },
  { key: 'dark', label: 'Dark' },
]

const MODES: { key: EmbedMode; label: string }[] = [
  { key: 'script', label: 'Embed code' },
  { key: 'iframe', label: 'Iframe only' },
]

const { isCompact } = useLayout()
const options = reactive<EmbedOptions>({ ...DEFAULT_EMBED_OPTIONS })
const mode = ref<EmbedMode>('script')
const copied = ref(false)
const frame = ref<HTMLIFrameElement | null>(null)
const measured = ref<number | null>(null)
let copyTimer: ReturnType<typeof setTimeout> | undefined

const oembed = useQuery({
  queryKey: computed(() => keys.oembed(props.target.url)),
  queryFn: () => fetchOEmbed(props.target.url),
  staleTime: 60_000,
  retry: false,
})

const title = computed(() => (props.target.kind === 'post' ? 'Embed post' : 'Embed profile'))
const label = computed(() => embedLabel(props.target))
const previewTheme = computed<EmbedTheme>(() => {
  if (options.theme !== 'auto') {
    return options.theme
  }
  return document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light'
})
const previewSrc = computed(() => embedSrc(props.target, options, previewTheme.value))
const frameHeight = computed(() => measured.value ?? oembed.data.value?.height ?? 600)
const code = computed(() =>
  mode.value === 'script'
    ? embedScriptCode(props.target, options)
    : embedIframeCode(props.target, options, frameHeight.value),
)
const hint = computed(() =>
  mode.value === 'script'
    ? 'Works on most sites. It shows as a link until the script loads, and sizes itself to fit.'
    : 'For sites that remove scripts, like some site builders and forums. The height stays fixed.',
)
const unavailableText = computed(() =>
  props.target.kind === 'post'
    ? 'Only public photo and video posts can be embedded, and people can turn embeds off.'
    : 'Only public profiles can be embedded, and people can turn embeds off.',
)

watch(code, () => {
  copied.value = false
})

function onMessage(event: MessageEvent) {
  if (!frame.value || event.source !== frame.value.contentWindow) {
    return
  }
  const data = event.data as { type?: string; height?: unknown } | null
  if (data?.type === 'pixelfed:embed' && typeof data.height === 'number') {
    measured.value = Math.ceil(data.height)
  }
}

async function copy() {
  try {
    await navigator.clipboard.writeText(code.value)
    copied.value = true
    clearTimeout(copyTimer)
    copyTimer = setTimeout(() => {
      copied.value = false
    }, 2000)
  } catch {
    copied.value = false
  }
}

function segment(active: boolean): string {
  return active ? 'bg-surface font-semibold shadow-[0_1px_3px_rgba(0,0,0,0.12)]' : 'font-medium text-ink-soft'
}

onMounted(() => window.addEventListener('message', onMessage))
onBeforeUnmount(() => {
  window.removeEventListener('message', onMessage)
  clearTimeout(copyTimer)
})
</script>

<template>
  <ModalShell
    :label="title"
    :padding="isCompact ? 'p-0' : 'p-6'"
    :panel="isCompact ? 'w-full self-end' : 'w-full max-w-[880px]'"
    @close="emit('close')"
  >
    <div
      class="flex w-full overflow-hidden bg-surface"
      :class="isCompact ? 'max-h-[92dvh] rounded-t-[28px] pb-[env(safe-area-inset-bottom)]' : 'max-h-full rounded-tile'"
      data-embed-modal
    >
      <div
        v-if="!isCompact"
        class="flex w-[440px] shrink-0 justify-center overflow-y-auto bg-tile px-5 py-7"
        data-embed-preview
      >
        <iframe
          v-if="oembed.isSuccess.value"
          ref="frame"
          :key="previewSrc"
          :src="previewSrc"
          :title="`Preview of ${label}`"
          :width="EMBED_WIDTH"
          :style="{ height: `${frameHeight}px` }"
          class="block w-[400px] max-w-full shrink-0 border-0"
          scrolling="no"
        />
        <div
          v-else-if="oembed.isPending.value"
          class="h-[560px] w-[400px] animate-pulse rounded-2xl bg-surface motion-reduce:animate-none"
          aria-hidden="true"
        />
        <div v-else class="flex w-[400px] flex-col items-center justify-center gap-2 text-center text-mute">
          <AppIcon name="code-slash-outline" :size="28" />
          <p class="text-small">No preview</p>
        </div>
      </div>

      <div class="flex min-w-0 flex-1 flex-col overflow-y-auto">
        <span v-if="isCompact" class="mx-auto mt-3 h-[5px] w-10 shrink-0 rounded-full bg-line" aria-hidden="true" />
        <header class="flex h-[60px] shrink-0 items-center justify-between pr-3 pl-6">
          <h2 class="text-[17px] font-semibold">{{ title }}</h2>
          <IconButton icon="close" label="Close" :size="20" @click="emit('close')" />
        </header>

        <div v-if="oembed.isError.value" class="flex flex-col items-start gap-3 px-6 pb-7" data-embed-unavailable>
          <p class="text-[15px] font-semibold">
            {{ target.kind === 'post' ? "This post can't be embedded" : "This profile can't be embedded" }}
          </p>
          <p class="text-small text-pretty text-mute">{{ unavailableText }}</p>
          <RouterLink
            v-if="own"
            :to="{ name: 'settingsPrivacy' }"
            class="text-small font-semibold text-accent"
            @click="emit('close')"
          >
            Privacy settings
          </RouterLink>
        </div>

        <div v-else class="flex flex-col gap-5 px-6 pb-6">
          <div v-if="target.kind === 'post'" class="flex flex-col">
            <SwitchRow v-model="options.caption" label="Show caption" class="border-b border-line" />
            <SwitchRow v-model="options.likes" label="Show likes and comments" class="border-b border-line" />
          </div>
          <div v-else class="flex flex-col gap-2">
            <span id="embed-posts" class="text-small font-semibold text-mute">Posts to show</span>
            <div role="group" aria-labelledby="embed-posts" class="grid grid-cols-3 gap-1 rounded-xl bg-tile p-1">
              <button
                v-for="size in EMBED_GRID_SIZES"
                :key="size"
                type="button"
                :aria-pressed="options.posts === size"
                class="h-[34px] rounded-[9px] text-[14px]"
                :class="segment(options.posts === size)"
                @click="options.posts = size"
              >
                {{ size }}
              </button>
            </div>
          </div>

          <div class="flex flex-col gap-2">
            <span id="embed-theme" class="text-small font-semibold text-mute">Theme</span>
            <div role="group" aria-labelledby="embed-theme" class="grid grid-cols-3 gap-1 rounded-xl bg-tile p-1">
              <button
                v-for="option in THEMES"
                :key="option.key"
                type="button"
                :aria-pressed="options.theme === option.key"
                class="h-[34px] rounded-[9px] text-[14px]"
                :class="segment(options.theme === option.key)"
                @click="options.theme = option.key"
              >
                {{ option.label }}
              </button>
            </div>
          </div>

          <div class="flex flex-col gap-2">
            <div class="flex items-center justify-between gap-3">
              <span id="embed-code" class="text-small font-semibold text-mute">Code</span>
              <div role="group" aria-label="Code type" class="flex gap-1 rounded-[10px] bg-tile p-[3px]">
                <button
                  v-for="option in MODES"
                  :key="option.key"
                  type="button"
                  :aria-pressed="mode === option.key"
                  class="h-7 rounded-[7px] px-2.5 text-[13px]"
                  :class="segment(mode === option.key)"
                  @click="mode = option.key"
                >
                  {{ option.label }}
                </button>
              </div>
            </div>
            <pre
              class="m-0 h-[150px] overflow-auto rounded-xl border border-line bg-tile px-3.5 py-3 font-mono text-[12px] leading-[1.55] break-all whitespace-pre-wrap text-ink-soft"
              aria-labelledby="embed-code"
              tabindex="0"
              data-embed-code
              >{{ code }}</pre>
            <p class="text-caption text-pretty text-mute">{{ hint }}</p>
          </div>

          <button
            type="button"
            class="inline-flex h-[46px] w-full items-center justify-center gap-2 rounded-full bg-primary text-[15px] font-semibold text-on-primary disabled:opacity-40"
            :disabled="!oembed.isSuccess.value"
            data-embed-copy
            @click="copy"
          >
            <AppIcon v-if="copied" name="checkmark" :size="18" />
            {{ copied ? 'Copied' : 'Copy code' }}
          </button>
          <p class="-mt-2 text-center text-caption text-pretty text-mute">
            Only public posts and profiles can be embedded. You can turn embeds off in Privacy settings.
          </p>
        </div>
      </div>
    </div>
  </ModalShell>
</template>
