<script setup lang="ts">
import { computed } from 'vue'
import markUrl from '@/assets/pixelfed-mark.png'
import AppIcon from '@/components/AppIcon.vue'
import { LOGO_GRADIENT } from '@/lib/landingLayouts'
import type { AnnouncementStyle } from '@/types/pixelfed'

const props = withDefaults(
  defineProps<{
    look?: AnnouncementStyle
    title: string
    summary?: string | null
    url?: string | null
    domain: string
    compact?: boolean
    index?: number
    count?: number
  }>(),
  {
    look: 'strip',
    summary: null,
    url: null,
    compact: false,
    index: 0,
    count: 1,
  },
)

const emit = defineEmits<{
  close: []
  prev: []
  next: []
}>()

const paged = computed(() => props.count > 1)
const position = computed(() => `${props.index + 1}/${props.count}`)
const label = computed(() => `Announcement from ${props.domain}`)
const ink = computed(() => props.look === 'card')

const pagerButton =
  'flex size-8 items-center justify-center rounded-full focus-visible:outline-2 focus-visible:outline-current'
const closeButton = computed(() => [
  'flex size-touch shrink-0 items-center justify-center rounded-full focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-current',
  ink.value ? 'text-bg hover:bg-bg/15 dark:text-ink dark:hover:bg-ink/10' : 'text-mute hover:bg-screen hover:text-ink',
])
</script>

<template>
  <section
    v-if="look === 'strip' && compact"
    :aria-label="label"
    class="flex min-h-[60px] items-center gap-2.5 rounded-[18px] bg-tile py-2 pr-0.5 pl-3.5 text-ink"
    data-announcement="strip"
  >
    <AppIcon name="megaphone-outline" :size="20" class="shrink-0 text-mute" />
    <component
      :is="url ? 'a' : 'span'"
      :href="url ?? undefined"
      class="flex min-w-0 flex-1 flex-col"
      :aria-label="url ? `${title}. Read more` : undefined"
    >
      <span class="flex min-w-0 items-baseline gap-1.5">
        <span class="truncate text-[14.5px] leading-[1.3] font-semibold wrap-anywhere">{{ title }}</span>
        <span v-if="paged" class="shrink-0 text-caption font-semibold text-mute tabular-nums" data-announcement-count>
          {{ position }}
        </span>
      </span>
      <span v-if="summary" class="truncate text-[13px] text-mute">{{ summary }}</span>
    </component>
    <button
      v-if="paged"
      type="button"
      aria-label="Next announcement"
      class="flex h-10 w-9 shrink-0 items-center justify-center rounded-full text-ink-soft hover:bg-screen"
      data-announcement-next
      @click="emit('next')"
    >
      <AppIcon name="chevron-forward" :size="18" />
    </button>
    <button
      type="button"
      aria-label="Close announcement"
      :class="closeButton"
      data-announcement-close
      @click="emit('close')"
    >
      <AppIcon name="close" :size="20" />
    </button>
  </section>

  <section
    v-else-if="look === 'strip'"
    :aria-label="label"
    class="flex min-h-14 items-center gap-2.5 rounded-full bg-tile py-1.5 pr-1.5 pl-[18px] text-ink"
    data-announcement="strip"
  >
    <AppIcon name="megaphone-outline" :size="20" class="shrink-0 text-mute" />
    <span class="min-w-0 flex-1 truncate text-[14.5px]">
      <span class="font-semibold">{{ title }}</span>
      <span v-if="summary" class="text-mute"> · {{ summary }}</span>
    </span>
    <span
      v-if="paged"
      role="group"
      :aria-label="`Announcement ${index + 1} of ${count}`"
      class="flex shrink-0 items-center text-ink-soft"
    >
      <button
        type="button"
        aria-label="Previous announcement"
        :class="[pagerButton, 'hover:bg-screen']"
        data-announcement-prev
        @click="emit('prev')"
      >
        <AppIcon name="chevron-back" :size="16" />
      </button>
      <span class="min-w-[26px] text-center text-[13px] font-semibold text-mute tabular-nums" data-announcement-count>
        {{ position }}
      </span>
      <button
        type="button"
        aria-label="Next announcement"
        :class="[pagerButton, 'hover:bg-screen']"
        data-announcement-next
        @click="emit('next')"
      >
        <AppIcon name="chevron-forward" :size="16" />
      </button>
    </span>
    <a v-if="url" :href="url" class="shrink-0 text-[14px] font-semibold whitespace-nowrap text-accent hover:underline">
      Read more
    </a>
    <button
      type="button"
      aria-label="Close announcement"
      :class="closeButton"
      data-announcement-close
      @click="emit('close')"
    >
      <AppIcon name="close" :size="20" />
    </button>
  </section>

  <div
    v-else
    :class="look === 'ring' ? 'rounded-[21.5px] p-[1.5px]' : ''"
    :style="look === 'ring' ? { backgroundImage: LOGO_GRADIENT } : undefined"
  >
    <section
      :aria-label="label"
      class="relative flex gap-3.5 rounded-[20px] py-4 pr-14"
      :class="{
        'bg-ink pl-[18px] text-bg dark:bg-screen dark:text-ink': look === 'card',
        'bg-surface pl-4 text-ink ring-1 ring-line ring-inset': look === 'raised',
        'bg-accent/10 pl-4 text-ink ring-1 ring-accent/25 ring-inset': look === 'blue',
        'bg-surface pl-4 text-ink': look === 'ring',
      }"
      :data-announcement="look"
    >
      <span
        v-if="look === 'raised' || look === 'blue'"
        aria-hidden="true"
        class="flex size-10 shrink-0 items-center justify-center rounded-full"
        :class="look === 'blue' ? 'bg-accent text-on-accent' : 'bg-tile text-ink'"
      >
        <AppIcon name="megaphone-outline" :size="20" />
      </span>
      <span
        v-else-if="look === 'ring'"
        aria-hidden="true"
        class="flex size-10 shrink-0 items-center justify-center rounded-full bg-tile"
      >
        <img :src="markUrl" alt="" class="size-7 dark:invert" />
      </span>

      <span class="flex min-w-0 flex-1 flex-col gap-1">
        <span
          class="text-caption font-semibold"
          :class="look === 'card' ? 'opacity-60' : look === 'blue' ? 'text-accent' : 'text-mute'"
        >
          From {{ domain }}
        </span>
        <h2
          class="wrap-anywhere"
          :class="
            look === 'card'
              ? 'font-display text-[20px] leading-tight font-extrabold tracking-[-0.03em]'
              : 'text-[17px] leading-[1.25] font-bold tracking-[-0.01em]'
          "
        >
          {{ title }}
        </h2>
        <p
          v-if="summary"
          class="text-small wrap-anywhere whitespace-pre-line"
          :class="look === 'card' ? 'opacity-80' : 'text-ink-soft'"
        >
          {{ summary }}
        </p>
        <span v-if="url || paged" class="mt-1 flex min-h-8 items-center justify-between gap-2">
          <a
            v-if="url"
            :href="url"
            class="text-small font-semibold"
            :class="look === 'raised' || look === 'blue' ? 'text-accent hover:underline' : 'underline'"
          >
            Read more
          </a>
          <span v-else />
          <span
            v-if="paged"
            role="group"
            :aria-label="`Announcement ${index + 1} of ${count}`"
            class="-mr-1 flex shrink-0 items-center"
            :class="look === 'card' ? '' : 'text-ink-soft'"
          >
            <button
              type="button"
              aria-label="Previous announcement"
              :class="[pagerButton, ink ? 'hover:bg-bg/15 dark:hover:bg-ink/10' : 'hover:bg-screen']"
              data-announcement-prev
              @click="emit('prev')"
            >
              <AppIcon name="chevron-back" :size="16" />
            </button>
            <span
              class="min-w-[26px] text-center text-[13px] font-semibold tabular-nums"
              :class="look === 'card' ? 'opacity-70' : 'text-mute'"
              data-announcement-count
            >
              {{ position }}
            </span>
            <button
              type="button"
              aria-label="Next announcement"
              :class="[pagerButton, ink ? 'hover:bg-bg/15 dark:hover:bg-ink/10' : 'hover:bg-screen']"
              data-announcement-next
              @click="emit('next')"
            >
              <AppIcon name="chevron-forward" :size="16" />
            </button>
          </span>
        </span>
      </span>

      <button
        type="button"
        aria-label="Close announcement"
        :class="[closeButton, 'absolute top-1.5 right-1.5']"
        data-announcement-close
        @click="emit('close')"
      >
        <AppIcon name="close" :size="20" />
      </button>
    </section>
  </div>
</template>
