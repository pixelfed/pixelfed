<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import ModalShell from '@/components/ModalShell.vue'
import type { Status } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'
import { needsFrame } from '@/utils/media'

const props = withDefaults(
  defineProps<{
    mode: 'first' | 'info'
    server: string
    sheet?: boolean
    signedIn?: boolean
    personalized?: boolean
    pending?: boolean
    previews?: Status[]
  }>(),
  {
    sheet: false,
    signedIn: true,
    personalized: true,
    pending: false,
    previews: () => [],
  },
)

const emit = defineEmits<{
  accept: []
  decline: []
  close: []
}>()

const POINTS: { icon: IconName; text: string }[] = [
  { icon: 'heart-outline', text: 'It learns from what you like, bookmark and add to collections here.' },
  { icon: 'lock-closed-outline', text: "What it learns stays on this server. It isn't shared or sent anywhere." },
  { icon: 'eye-off-outline', text: 'No sensitive posts, and nothing from people you follow.' },
]

const art = computed(() =>
  props.previews
    .map((status) => status.media_attachments?.[0])
    .filter((media) => !!media && !needsFrame(media))
    .slice(0, 9)
    .map((media) => media!.preview_url || media!.url),
)
const status = computed(() => {
  if (!props.signedIn) {
    return 'Log in to get posts picked for you.'
  }
  return props.personalized ? 'Personalizing is on.' : 'Personalizing is off, so you see what is popular here.'
})
</script>

<template>
  <ModalShell
    :label="mode === 'first' ? 'Discover, picked for you' : 'How Discover works'"
    :padding="sheet ? 'p-0' : 'p-6'"
    :panel="sheet ? 'w-full self-end' : 'w-full max-w-[440px]'"
    @close="emit('close')"
  >
    <div
      class="flex max-h-full w-full flex-col gap-[18px] overflow-y-auto bg-surface px-6 pt-7 pb-6"
      :class="sheet ? 'rounded-t-[28px]' : 'rounded-[28px]'"
      data-discover-intro
      :data-mode="mode"
    >
      <span v-if="sheet" class="-mt-3 h-[5px] w-10 self-center rounded-full bg-line" aria-hidden="true" />
      <div class="relative self-center" aria-hidden="true">
        <div class="grid grid-cols-3 gap-1 overflow-hidden rounded-2xl">
          <span v-for="index in 9" :key="index" class="relative size-16 bg-tile">
            <img v-if="art[index - 1]" :src="art[index - 1]" alt="" class="absolute inset-0 size-full object-cover" />
          </span>
        </div>
        <span
          class="absolute -right-3 -bottom-3 flex size-11 items-center justify-center rounded-full bg-primary text-on-primary ring-4 ring-surface"
        >
          <AppIcon name="sparkles-outline" :size="22" />
        </span>
      </div>

      <div class="flex flex-col gap-2 pt-1.5 text-center">
        <h2 class="font-display text-[24px] leading-[1.15] font-bold tracking-[-0.03em]">
          {{ mode === 'first' ? 'Discover, picked for you' : 'How Discover works' }}
        </h2>
        <p class="text-[15px] leading-[1.45] text-pretty text-ink-soft">
          A curated feed of posts you might have missed on {{ server }}.
        </p>
      </div>

      <ul class="flex flex-col gap-2.5">
        <li v-for="point in POINTS" :key="point.icon" class="flex items-start gap-3">
          <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-tile">
            <AppIcon :name="point.icon" :size="18" />
          </span>
          <span class="pt-2 text-[14px] leading-[1.45]">{{ point.text }}</span>
        </li>
      </ul>

      <template v-if="mode === 'first'">
        <div class="flex flex-col gap-1.5 pt-1">
          <button
            type="button"
            class="inline-flex h-12 items-center justify-center rounded-full bg-primary text-[15px] font-semibold text-on-primary disabled:opacity-40"
            :disabled="pending"
            data-intro-accept
            @click="emit('accept')"
          >
            Sounds good
          </button>
          <button
            type="button"
            class="inline-flex h-touch items-center justify-center text-[15px] font-semibold disabled:opacity-40"
            :disabled="pending"
            data-intro-decline
            @click="emit('decline')"
          >
            Don't personalize it
          </button>
        </div>
        <p class="text-center text-caption text-mute">You can change this any time in Settings.</p>
      </template>

      <template v-else>
        <p class="text-center text-small text-mute">{{ status }}</p>
        <div class="flex flex-col gap-1.5">
          <button
            type="button"
            class="inline-flex h-12 items-center justify-center rounded-full bg-primary text-[15px] font-semibold text-on-primary"
            @click="emit('close')"
          >
            Got it
          </button>
          <RouterLink
            v-if="signedIn"
            :to="{ name: 'settingsDiscover' }"
            class="inline-flex h-touch items-center justify-center text-[15px] font-semibold"
          >
            Discover settings
          </RouterLink>
        </div>
      </template>
    </div>
  </ModalShell>
</template>
