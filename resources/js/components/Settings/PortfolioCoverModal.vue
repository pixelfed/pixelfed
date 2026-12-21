<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useAccountStatuses } from '@/composables/useAccount'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useSession } from '@/composables/useSession'
import { cropSrc, cropStyle } from '@/lib/focus'
import type { Status } from '@/types/pixelfed'
import { canCollect } from '@/utils/collections'
import { secondaryButton, textButton } from '@/utils/form'

defineProps<{
  current: string | null
}>()

const emit = defineEmits<{
  close: []
  select: [id: string | null]
}>()

const { t } = useI18n()
const { user } = useSession()
const statuses = useAccountStatuses(() => user.value?.id, 'posts')
const sentinel = ref<HTMLElement | null>(null)

const posts = computed<Status[]>(() =>
  (statuses.data.value?.pages.flatMap((page) => page.data) ?? []).filter(
    (status) =>
      status.visibility === 'public' &&
      !status.sensitive &&
      !status.in_reply_to_id &&
      canCollect(status, user.value?.id) &&
      status.media_attachments?.some((media) => media.type === 'image'),
  ),
)

function mediaOf(status: Status) {
  return status.media_attachments?.find((item) => item.type === 'image')
}

function imageOf(status: Status): string {
  return cropSrc(mediaOf(status))
}

useInfiniteScroll(
  sentinel,
  () => {
    if (statuses.hasNextPage.value && !statuses.isFetchingNextPage.value) {
      statuses.fetchNextPage()
    }
  },
  '400px',
)
</script>

<template>
  <ModalShell
    :label="t('webui.settings.portfolio_cover_modal.label')"
    panel="w-full max-w-[560px]"
    @close="emit('close')"
  >
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.settings.portfolio_cover_modal.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-col gap-3 overflow-y-auto px-7 py-5">
        <p class="text-small text-mute">{{ t('webui.settings.portfolio_cover_modal.intro') }}</p>
        <p v-if="statuses.isPending.value" class="py-6 text-center text-mute" role="status">
          {{ t('webui.common.loading') }}
        </p>
        <p v-else-if="!posts.length && !statuses.hasNextPage.value" class="py-6 text-center text-mute">
          {{ t('webui.settings.portfolio_cover_modal.none') }}
        </p>
        <ul v-else class="grid grid-cols-3 gap-1">
          <li v-for="status in posts" :key="status.id">
            <button
              type="button"
              :aria-pressed="current === status.id"
              :aria-label="status.content_text?.trim() || t('webui.common.photo')"
              class="relative block aspect-square w-full overflow-hidden rounded-md bg-tile"
              :class="current === status.id ? 'ring-[3px] ring-accent ring-inset' : ''"
              @click="emit('select', status.id)"
            >
              <img
                :src="imageOf(status)"
                alt=""
                loading="lazy"
                class="absolute inset-0 size-full object-cover"
                :style="cropStyle(mediaOf(status))"
              />
            </button>
          </li>
        </ul>
        <div ref="sentinel" class="h-px" />
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <button v-if="current" type="button" :class="[textButton, 'mr-auto']" @click="emit('select', null)">
          {{ t('webui.settings.portfolio_cover_modal.remove') }}
        </button>
        <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.cancel') }}</button>
      </footer>
    </div>
  </ModalShell>
</template>
