<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import KitFaces from '@/components/KitFaces.vue'
import KitMosaic from '@/components/KitMosaic.vue'
import KitPhotoStrip from '@/components/KitPhotoStrip.vue'
import { useSession } from '@/composables/useSession'
import type { StarterKitCard } from '@/types/pixelfed'
import { pluralize } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    kit: StarterKitCard
    variant?: 'cover' | 'faces' | 'row'
    large?: boolean
    topic?: boolean
  }>(),
  {
    variant: 'cover',
    large: false,
    topic: true,
  },
)

const { user } = useSession()

const to = computed(() => ({ name: 'starterKit', params: { id: props.kit.id } }))
const hidden = computed(() => props.kit.sensitive && props.kit.account_id !== user.value?.id)
const extra = computed(() => Math.max(0, props.kit.item_count - props.kit.faces.length))
const meta = computed(() => {
  const parts = [pluralize(props.kit.item_count, 'person', 'people')]
  if (props.kit.account?.acct) {
    parts.unshift(`by @${props.kit.account.acct}`)
  }
  if (props.topic && props.kit.tag && props.variant === 'cover') {
    parts.push(`#${props.kit.tag.name}`)
  }
  return parts.join(' · ')
})
</script>

<template>
  <RouterLink
    v-if="variant === 'faces'"
    :to="to"
    class="flex min-w-0 flex-col gap-3 rounded-[18px] border border-line p-4 hover:border-edge"
    data-kit-browse-card="faces"
  >
    <KitFaces :faces="kit.faces" :size="40" :extra="extra" />
    <span class="flex min-w-0 flex-col gap-0.5">
      <span class="truncate text-[15px] font-semibold">
        <bdi>{{ kit.name }}</bdi>
      </span>
      <span class="truncate text-small text-mute">{{ meta }}</span>
    </span>
  </RouterLink>

  <RouterLink
    v-else-if="variant === 'row'"
    :to="to"
    class="flex min-h-[72px] min-w-0 items-center gap-3"
    data-kit-browse-card="row"
  >
    <KitPhotoStrip
      v-if="kit.covers.length"
      :previews="kit.covers.slice(0, 1)"
      :count="1"
      :hidden="hidden"
      fill
      class="size-14 shrink-0 rounded-xl"
    />
    <KitMosaic v-else :faces="kit.faces" :size="56" />
    <span class="flex min-w-0 flex-1 flex-col gap-0.5">
      <span class="truncate text-[15px] font-semibold">
        <bdi>{{ kit.name }}</bdi>
      </span>
      <span class="truncate text-small text-mute">{{ meta }}</span>
    </span>
    <KitFaces v-if="kit.faces.length" :faces="kit.faces.slice(0, 3)" :size="24" class="shrink-0" />
  </RouterLink>

  <RouterLink v-else :to="to" class="group flex min-w-0 flex-col" data-kit-browse-card="cover">
    <span class="relative block">
      <KitPhotoStrip
        v-if="kit.covers.length"
        :previews="kit.covers"
        :count="3"
        :hidden="hidden"
        fill
        class="gap-0.5 rounded-[14px]"
        :class="large ? 'aspect-[2.2/1]' : 'aspect-[2.5/1]'"
      />
      <span
        v-else
        class="flex items-center justify-center rounded-[14px] bg-tile"
        :class="large ? 'aspect-[2.2/1]' : 'aspect-[2.5/1]'"
      >
        <KitFaces :faces="kit.faces.slice(0, 4)" :size="40" />
      </span>
      <span
        v-if="kit.remote && kit.domain"
        class="absolute top-2.5 left-2.5 inline-flex h-[26px] max-w-[calc(100%-20px)] items-center gap-1.5 rounded-full bg-black/55 px-2.5 text-caption font-semibold text-white"
        data-kit-server
      >
        <AppIcon name="globe-outline" :size="13" class="shrink-0" />
        <span class="truncate">{{ kit.domain }}</span>
      </span>
      <span v-if="kit.covers.length && kit.faces.length" class="absolute -bottom-3.5 left-2.5">
        <KitFaces :faces="kit.faces.slice(0, 4)" :size="30" />
      </span>
    </span>
    <span class="flex min-w-0 flex-col gap-0.5" :class="kit.covers.length ? 'pt-6' : 'pt-3'">
      <span class="truncate text-[15px] font-semibold group-hover:underline">
        <bdi>{{ kit.name }}</bdi>
      </span>
      <span class="truncate text-small text-mute">{{ meta }}</span>
    </span>
  </RouterLink>
</template>
