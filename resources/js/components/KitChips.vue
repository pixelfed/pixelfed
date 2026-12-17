<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import type { StarterKit } from '@/types/pixelfed'
import { pluralize } from '@/utils/format'

withDefaults(
  defineProps<{
    kit: StarterKit
    count: number
    owner?: boolean
    center?: boolean
    onTile?: boolean
  }>(),
  {
    owner: false,
    center: false,
    onTile: false,
  },
)

const chip = 'inline-flex h-7 items-center gap-1.5 rounded-full px-2.5 text-small font-semibold'
</script>

<template>
  <div class="flex flex-wrap gap-2" :class="center ? 'justify-center' : ''" data-kit-chips>
    <span v-if="kit.remote && kit.domain" :class="[chip, onTile ? 'bg-bg' : 'bg-tile', 'text-ink']" data-kit-from>
      <AppIcon name="globe-outline" :size="14" />
      From {{ kit.domain }}
    </span>
    <RouterLink
      v-if="kit.tag"
      :to="{ name: 'tag', params: { name: kit.tag.name } }"
      :class="[chip, onTile ? 'bg-bg' : 'bg-tile', 'text-accent']"
    >
      <AppIcon name="pricetag-outline" :size="14" />
      #{{ kit.tag.name }}
    </RouterLink>
    <span :class="[chip, onTile ? 'bg-bg' : 'bg-tile', 'text-ink-soft']">
      <AppIcon name="people-outline" :size="14" />
      {{ pluralize(count, 'account', 'accounts') }}
    </span>
    <span v-if="owner" :class="[chip, onTile ? 'bg-bg' : 'bg-tile', 'text-ink-soft']">
      <AppIcon :name="kit.discoverable ? 'globe-outline' : 'link-outline'" :size="14" />
      {{ kit.discoverable ? 'Public' : 'Unlisted' }}
    </span>
    <span v-if="owner && kit.sensitive" :class="[chip, onTile ? 'bg-bg' : 'bg-tile', 'text-ink-soft']">
      <AppIcon name="eye-off-outline" :size="14" />
      Sensitive
    </span>
  </div>
</template>
