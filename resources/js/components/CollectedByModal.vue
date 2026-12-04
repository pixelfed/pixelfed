<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useCollectedBy, useRemoveFromCollections } from '@/composables/useCollections'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { getErrorMessage } from '@/lib/http'
import type { Collection, Status } from '@/types/pixelfed'
import { collectionCover, collectionHidden, collectionVeil } from '@/utils/collections'
import { pluralize } from '@/utils/format'
import { secondaryButton } from '@/utils/form'

const props = defineProps<{
  status: Status
}>()

const emit = defineEmits<{
  close: []
}>()

const sentinel = ref<HTMLElement | null>(null)
const pending = ref<Collection | 'all' | null>(null)
const removed = ref<string[]>([])

const query = useCollectedBy(() => props.status.id)
const remove = useRemoveFromCollections(() => props.status.id)

const collections = computed(() =>
  (query.data.value?.pages.flatMap((page) => page.data) ?? []).filter(
    (collection) => !removed.value.includes(collection.id),
  ),
)
const total = computed(() => Math.max(0, (query.data.value?.pages[0]?.meta.total ?? 0) - removed.value.length))
const confirmBody = computed(() =>
  pending.value === 'all'
    ? `Your post will be removed from ${pluralize(total.value, 'collection', 'collections')}, including any you can't see. Those collections can't add it again.`
    : `Your post will be removed from “${pending.value?.title || 'Untitled'}”, and that collection can't add it again.`,
)

function ask(target: Collection | 'all') {
  remove.reset()
  pending.value = target
}

function confirmRemove() {
  const target = pending.value
  if (!target) {
    return
  }
  remove.mutate(target, {
    onSuccess: () => {
      if (target === 'all') {
        emit('close')
        return
      }
      removed.value = [...removed.value, target.id]
      pending.value = null
    },
  })
}

useInfiniteScroll(
  sentinel,
  () => {
    if (query.hasNextPage.value && !query.isFetchingNextPage.value) {
      query.fetchNextPage()
    }
  },
  '200px',
)
</script>

<template>
  <ModalShell v-if="!pending" label="Collected by others" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Collected by others</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-col gap-3 overflow-y-auto px-7 py-5">
        <p class="text-small text-pretty text-mute">
          Other people's collections that include your post. Removing it stops that collection from adding it again.
        </p>

        <div
          v-if="query.isPending.value"
          class="flex animate-pulse flex-col gap-3 py-2 motion-reduce:animate-none"
          aria-hidden="true"
        >
          <div v-for="n in 3" :key="n" class="flex items-center gap-3">
            <span class="size-11 rounded-lg bg-tile" />
            <span class="h-3.5 flex-1 rounded-full bg-tile" />
          </div>
        </div>

        <p v-else-if="query.isError.value" class="py-4 text-mute">These collections did not load.</p>

        <p v-else-if="total === 0" class="py-4 text-mute">No one has added this post to a collection.</p>

        <template v-else>
          <p v-if="total > collections.length && !query.hasNextPage.value" class="text-caption text-mute">
            {{ pluralize(total - collections.length, 'other collection', 'other collections') }} can't be shown here.
          </p>
          <ul class="flex flex-col divide-y divide-line border-y border-line">
            <li
              v-for="collection in collections"
              :key="collection.id"
              class="flex min-h-[68px] items-center gap-3 py-2"
            >
              <span
                v-if="collectionHidden(collection)"
                data-collection-veil
                class="relative flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-tile"
                :class="collectionVeil(collection) ? 'text-white' : 'text-mute'"
              >
                <img
                  v-if="collectionVeil(collection)"
                  :src="collectionVeil(collection) ?? undefined"
                  alt=""
                  class="absolute inset-0 size-full object-cover"
                />
                <AppIcon name="eye-off-outline" :size="18" class="relative" />
                <span class="sr-only">Sensitive content</span>
              </span>
              <img
                v-else-if="collectionCover(collection)"
                :src="collectionCover(collection) ?? undefined"
                alt=""
                loading="lazy"
                class="size-11 shrink-0 rounded-lg bg-tile object-cover"
              />
              <span v-else class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-tile text-dim">
                <AppIcon name="albums-outline" :size="20" />
              </span>
              <RouterLink
                :to="{ name: 'collection', params: { id: collection.id } }"
                class="flex min-w-0 flex-1 flex-col gap-0.5"
                @click="emit('close')"
              >
                <span class="truncate text-[15px] font-semibold">{{ collection.title || 'Untitled' }}</span>
                <span class="truncate text-caption text-mute">by {{ collection.account.acct }}</span>
              </RouterLink>
              <button type="button" :class="secondaryButton" @click="ask(collection)">Remove</button>
            </li>
          </ul>
        </template>

        <div ref="sentinel" class="h-px" />
      </div>

      <footer
        v-if="total > 0"
        class="flex shrink-0 items-center justify-between gap-3 border-t border-line px-7 py-3.5"
      >
        <span class="text-caption text-mute">{{ pluralize(total, 'collection', 'collections') }}</span>
        <button type="button" class="min-h-touch text-small font-semibold text-like" @click="ask('all')">
          Remove from all
        </button>
      </footer>
    </div>
  </ModalShell>

  <ConfirmModal
    v-else
    :title="pending === 'all' ? 'Remove from all collections' : 'Remove from collection'"
    :body="confirmBody"
    confirm-label="Remove"
    pending-label="Removing"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="confirmRemove"
    @close="pending = null"
  />
</template>
