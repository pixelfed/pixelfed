<script setup lang="ts">
import { computed, ref } from 'vue'
import type { WelcomeKit } from '@/api/starterKits'
import KitFaces from '@/components/KitFaces.vue'
import KitFollowAllButton from '@/components/KitFollowAllButton.vue'
import KitPhotoStrip from '@/components/KitPhotoStrip.vue'
import { useFollowAllInKit } from '@/composables/useStarterKits'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import { pluralize } from '@/utils/format'

const props = defineProps<{
  kit: WelcomeKit
}>()

const toast = useToast()
const { follow } = useFollowAllInKit(() => props.kit.id)
const remaining = ref(props.kit.follow_all_count)
const busyCount = ref(0)

const owner = computed(() => props.kit.account?.acct ?? null)
const extra = computed(() => Math.max(0, props.kit.item_count - props.kit.faces.length))

function followAll() {
  if (follow.isPending.value || remaining.value === 0) {
    return
  }
  busyCount.value = remaining.value
  follow.mutate(undefined, {
    onSuccess: (result) => {
      remaining.value = 0
      if (result.limit_reached) {
        toast.show({ message: 'You reached the follow limit.' })
      }
    },
    onError: (error) => toast.show({ message: getErrorMessage(error, 'That did not work. Try again.') }),
  })
}
</script>

<template>
  <article
    class="flex flex-col gap-3 rounded-[22px] bg-surface p-3.5 ring-1 ring-line ring-inset dark:bg-screen"
    data-welcome-kit
  >
    <RouterLink :to="{ name: 'starterKit', params: { id: kit.id } }" tabindex="-1" aria-hidden="true">
      <KitPhotoStrip
        v-if="kit.covers.length"
        :previews="kit.covers"
        :count="3"
        :hidden="kit.sensitive"
        fill
        class="aspect-[3.2/1] gap-0.5 rounded-[14px]"
      />
    </RouterLink>
    <div class="flex items-center gap-3">
      <span class="flex min-w-0 flex-1 flex-col gap-0.5">
        <RouterLink
          :to="{ name: 'starterKit', params: { id: kit.id } }"
          class="truncate text-[16px] leading-[1.25] font-semibold hover:underline"
        >
          <bdi>{{ kit.name }}</bdi>
        </RouterLink>
        <span class="truncate text-small text-mute">
          <template v-if="owner">by @{{ owner }} ·</template>
          {{ pluralize(kit.item_count, 'person', 'people') }}
        </span>
      </span>
      <KitFollowAllButton
        :remaining="remaining"
        :busy="follow.isPending.value"
        :busy-count="busyCount"
        :done="remaining === 0"
        @follow="followAll"
      />
    </div>
    <span v-if="kit.faces.length" class="flex items-center gap-2">
      <KitFaces :faces="kit.faces" :size="26" />
      <span v-if="extra" class="text-small text-mute">and {{ extra }} more</span>
    </span>
  </article>
</template>
