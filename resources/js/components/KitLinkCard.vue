<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import KitFaces from '@/components/KitFaces.vue'
import KitPhotoStrip from '@/components/KitPhotoStrip.vue'
import { appConfig } from '@/lib/config'
import type { StarterKitLinkResult } from '@/types/pixelfed'
import { pluralize } from '@/utils/format'

const props = defineProps<{
  kit: StarterKitLinkResult
}>()

const to = computed(() => ({ name: 'starterKit', params: { id: props.kit.id } }))
const server = computed(() => (props.kit.remote ? props.kit.domain : appConfig.domain) ?? appConfig.domain)
const count = computed(() => Math.max(props.kit.item_count, props.kit.sync?.total ?? 0))
const meta = computed(() =>
  [props.kit.account ? `by ${props.kit.account.acct}` : null, pluralize(count.value, 'person', 'people')]
    .filter(Boolean)
    .join(' · '),
)
</script>

<template>
  <div data-kit-link class="flex flex-col gap-2">
    <p class="flex items-center gap-1.5 text-caption text-mute">
      <AppIcon name="people-outline" :size="14" />
      Starter kit from {{ server }}
    </p>
    <article class="flex flex-col gap-4 rounded-[24px] border border-line p-4 sm:p-5">
      <RouterLink :to="to" tabindex="-1" aria-hidden="true" class="block">
        <KitPhotoStrip
          v-if="kit.covers.length"
          :previews="kit.covers"
          :count="3"
          :hidden="kit.sensitive"
          fill
          class="h-[110px] gap-0.5 rounded-2xl"
        />
        <span v-else class="flex h-[110px] items-center justify-center rounded-2xl bg-tile">
          <KitFaces v-if="kit.faces.length" :faces="kit.faces" :size="40" />
          <AppIcon v-else name="people-outline" :size="28" class="text-mute" />
        </span>
      </RouterLink>
      <div class="flex items-center gap-3">
        <span class="flex min-w-0 flex-1 flex-col gap-1.5">
          <span class="truncate font-display text-title">{{ kit.name }}</span>
          <span class="flex min-w-0 items-center gap-1.5 text-small text-mute">
            <Avatar v-if="kit.account" :src="kit.account.avatar" :name="kit.account.acct" :size="20" />
            <span class="truncate">{{ meta }}</span>
          </span>
        </span>
        <RouterLink
          :to="to"
          class="inline-flex h-10 shrink-0 items-center rounded-full bg-primary px-[18px] text-small font-semibold text-on-primary"
        >
          Open
        </RouterLink>
      </div>
    </article>
  </div>
</template>
