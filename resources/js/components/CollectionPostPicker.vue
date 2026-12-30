<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useAccountStatuses } from '@/composables/useAccount'
import { useAddCollectionItems } from '@/composables/useCollections'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useSession } from '@/composables/useSession'
import { cropSrc, cropStyle } from '@/lib/focus'
import { getErrorMessage } from '@/lib/http'
import type { Collection, Status } from '@/types/pixelfed'
import { canCollect } from '@/utils/collections'
import { formatCount } from '@/utils/format'
import { isVideo } from '@/utils/media'
import { primaryButton, secondaryButton } from '@/utils/form'

const BATCH_LIMIT = 40

const props = withDefaults(
  defineProps<{
    collection: Collection
    existingIds?: string[]
  }>(),
  {
    existingIds: () => [],
  },
)

const emit = defineEmits<{
  close: []
  added: [count: number]
}>()

const { user } = useSession()
const statuses = useAccountStatuses(() => user.value?.id, 'posts')
const add = useAddCollectionItems(() => props.collection.id)

const selected = ref<string[]>([])
const sentinel = ref<HTMLElement | null>(null)

const posts = computed<Status[]>(() =>
  (statuses.data.value?.pages.flatMap((page) => page.data) ?? []).filter((status) =>
    canCollect(status, user.value?.id),
  ),
)
const remaining = computed(() => Math.max(0, props.collection.max_posts - props.collection.post_count))
const limit = computed(() => Math.min(BATCH_LIMIT, remaining.value))
const failure = computed(() => (add.isError.value ? getErrorMessage(add.error.value) : ''))
const hint = computed(() => {
  if (remaining.value === 0) {
    return `This collection is full at ${formatCount(props.collection.max_posts)} posts.`
  }
  if (selected.value.length >= limit.value) {
    return limit.value === remaining.value
      ? `This collection has room for ${formatCount(remaining.value)} more.`
      : `You can add up to ${BATCH_LIMIT} posts at a time.`
  }
  return 'Pick photos and videos from your profile.'
})

function isExisting(status: Status): boolean {
  return props.existingIds.includes(status.id)
}

function toggle(status: Status) {
  if (isExisting(status)) {
    return
  }
  if (selected.value.includes(status.id)) {
    selected.value = selected.value.filter((id) => id !== status.id)
  } else if (selected.value.length < limit.value) {
    selected.value = [...selected.value, status.id]
  }
}

function submit() {
  if (selected.value.length === 0 || add.isPending.value) {
    return
  }
  add.mutate([...selected.value], {
    onSuccess: (result) => emit('added', result.added.length),
  })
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
  <ModalShell label="Add posts" panel="w-full max-w-[560px]" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Add posts</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-col gap-3 overflow-y-auto px-7 py-5">
        <p class="text-small text-mute">{{ hint }}</p>

        <div
          v-if="statuses.isPending.value"
          class="grid animate-pulse grid-cols-3 gap-1 motion-reduce:animate-none"
          aria-hidden="true"
        >
          <span v-for="n in 9" :key="n" class="aspect-square rounded-md bg-tile" />
        </div>

        <p v-else-if="statuses.isError.value" class="py-6 text-center text-mute">Your posts did not load.</p>

        <p v-else-if="posts.length === 0 && !statuses.hasNextPage.value" class="py-6 text-center text-mute">
          You don't have any public photo or video posts yet.
        </p>

        <ul v-else class="grid grid-cols-3 gap-1">
          <li v-for="status in posts" :key="status.id">
            <button
              type="button"
              :aria-pressed="selected.includes(status.id)"
              :aria-label="status.content_text?.trim() || 'Post'"
              :disabled="isExisting(status)"
              class="relative block aspect-square w-full overflow-hidden rounded-md bg-tile disabled:cursor-default"
              :class="selected.includes(status.id) ? 'ring-[3px] ring-accent ring-inset' : ''"
              @click="toggle(status)"
            >
              <img
                :src="cropSrc(status.media_attachments?.[0])"
                alt=""
                loading="lazy"
                class="absolute inset-0 size-full object-cover"
                :class="isExisting(status) ? 'opacity-40' : ''"
                :style="cropStyle(status.media_attachments?.[0])"
              />
              <AppIcon
                v-if="isVideo(status.media_attachments?.[0])"
                name="play"
                :size="18"
                class="absolute bottom-2 left-2 text-white drop-shadow"
              />
              <span
                v-if="isExisting(status)"
                class="absolute inset-x-0 bottom-0 bg-black/55 py-1 text-center text-micro font-semibold text-white"
              >
                Added
              </span>
              <span
                v-else-if="selected.includes(status.id)"
                class="absolute top-2 right-2 flex size-6 items-center justify-center rounded-full bg-accent text-on-accent"
              >
                <AppIcon name="checkmark" :size="16" />
              </span>
            </button>
          </li>
        </ul>

        <div ref="sentinel" class="h-px" />
        <div
          v-if="statuses.isFetchingNextPage.value"
          class="grid animate-pulse grid-cols-3 gap-1 motion-reduce:animate-none"
          aria-hidden="true"
        >
          <span v-for="n in 3" :key="n" class="aspect-square rounded-md bg-tile" />
        </div>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="failure" class="mr-auto text-caption text-like" role="alert">{{ failure }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button
          type="button"
          :class="primaryButton"
          :disabled="selected.length === 0 || add.isPending.value"
          @click="submit"
        >
          {{
            add.isPending.value
              ? 'Adding'
              : selected.length
                ? `Add ${formatCount(selected.length)} ${selected.length === 1 ? 'post' : 'posts'}`
                : 'Add'
          }}
        </button>
      </footer>
    </div>
  </ModalShell>
</template>
