<script setup lang="ts">
import { computed, ref } from 'vue'
import { MAX_COLLECTIONS_PER_POST } from '@/api/collections'
import AppIcon from '@/components/AppIcon.vue'
import CollectionEditor from '@/components/CollectionEditor.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useStatusCollections, useToggleStatusCollection } from '@/composables/useCollections'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { getErrorMessage } from '@/lib/http'
import type { Collection, Status } from '@/types/pixelfed'
import { collectionCover, VISIBILITY_LABELS } from '@/utils/collections'
import { pluralize } from '@/utils/format'

const props = defineProps<{
  status: Status
}>()

const emit = defineEmits<{
  close: []
}>()

const creating = ref(false)
const failure = ref('')
const sentinel = ref<HTMLElement | null>(null)

const query = useStatusCollections(() => props.status.id)
const toggle = useToggleStatusCollection(() => props.status.id)

const collections = computed(() => query.data.value?.pages.flatMap((page) => page.data) ?? [])
const meta = computed(() => query.data.value?.pages[0]?.meta)
const blocked = computed(() => !!meta.value && !meta.value.can_collect)
const containing = computed(() => collections.value.filter((collection) => collection.contains).length)
const atLimit = computed(() => containing.value >= MAX_COLLECTIONS_PER_POST)
const preview = computed(() => props.status.media_attachments?.[0])

function disabledReason(collection: Collection): string {
  if (collection.contains) {
    return ''
  }
  if (collection.removed_by_author) {
    return 'The author removed this post from it'
  }
  if (blocked.value) {
    return 'Not available'
  }
  if (collection.post_count >= collection.max_posts) {
    return 'Full'
  }
  if (atLimit.value) {
    return `A post can be in ${MAX_COLLECTIONS_PER_POST} collections`
  }
  return ''
}

function subtitle(collection: Collection): string {
  const parts = [pluralize(collection.post_count, 'post', 'posts')]
  if (collection.visibility !== 'public') {
    parts.push(VISIBILITY_LABELS[collection.visibility])
  }
  return parts.join(' · ')
}

function onToggle(collection: Collection) {
  if (
    disabledReason(collection) ||
    (toggle.isPending.value && toggle.variables.value?.collection.id === collection.id)
  ) {
    return
  }
  failure.value = ''
  toggle.mutate(
    { collection, add: !collection.contains },
    {
      onError: (error) => {
        failure.value = getErrorMessage(error, 'That change did not save.')
      },
    },
  )
}

function onCreated() {
  creating.value = false
  query.refetch()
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
  <ModalShell v-if="!creating" label="Add to collection" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Add to collection</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-col overflow-y-auto px-4 py-3">
        <div v-if="preview" class="flex items-center gap-3 px-3 pb-3">
          <img
            :src="preview.preview_url || preview.url"
            alt=""
            class="size-12 shrink-0 rounded-lg bg-tile object-cover"
          />
          <div class="flex min-w-0 flex-col">
            <span class="truncate text-[15px] font-semibold">{{ status.account.acct }}</span>
            <span class="truncate text-caption text-mute">{{ status.content_text?.trim() || 'Post' }}</span>
          </div>
        </div>

        <p
          v-if="blocked && meta?.reason"
          class="mx-3 mb-3 flex items-start gap-2 rounded-2xl bg-tile p-3.5 text-small text-pretty"
          role="status"
        >
          <AppIcon name="alert-circle-outline" :size="18" class="mt-px shrink-0" />
          {{ meta.reason }}
        </p>

        <button
          type="button"
          class="flex min-h-[60px] w-full items-center gap-3 rounded-2xl px-3 text-left hover:bg-tile disabled:opacity-40"
          :disabled="blocked || atLimit"
          @click="creating = true"
        >
          <span class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-tile">
            <AppIcon name="add" :size="22" />
          </span>
          <span class="text-[15px] font-semibold">New collection</span>
        </button>

        <div
          v-if="query.isPending.value"
          class="flex animate-pulse flex-col gap-3 px-3 py-2 motion-reduce:animate-none"
          aria-hidden="true"
        >
          <div v-for="n in 3" :key="n" class="flex items-center gap-3">
            <span class="size-11 rounded-lg bg-tile" />
            <span class="h-3.5 flex-1 rounded-full bg-tile" />
          </div>
        </div>

        <p v-else-if="query.isError.value" class="px-3 py-4 text-mute">Your collections did not load.</p>

        <p v-else-if="collections.length === 0" class="px-3 py-4 text-mute">
          You don't have any collections yet. Create one to save this post.
        </p>

        <ul v-else class="flex flex-col">
          <li v-for="collection in collections" :key="collection.id">
            <button
              type="button"
              role="checkbox"
              :aria-checked="!!collection.contains"
              :aria-disabled="!!disabledReason(collection)"
              class="flex min-h-[60px] w-full items-center gap-3 rounded-2xl px-3 text-left hover:bg-tile aria-disabled:cursor-default aria-disabled:opacity-50 aria-disabled:hover:bg-transparent"
              @click="onToggle(collection)"
            >
              <img
                v-if="collectionCover(collection)"
                :src="collectionCover(collection) ?? undefined"
                alt=""
                loading="lazy"
                class="size-11 shrink-0 rounded-lg bg-tile object-cover"
              />
              <span v-else class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-tile text-dim">
                <AppIcon name="albums-outline" :size="20" />
              </span>
              <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                <span class="truncate text-[15px] font-semibold">{{ collection.title || 'Untitled' }}</span>
                <span class="truncate text-caption text-mute">
                  {{ disabledReason(collection) || subtitle(collection) }}
                </span>
              </span>
              <span
                aria-hidden="true"
                class="flex size-[22px] shrink-0 items-center justify-center rounded-full border-[1.5px]"
                :class="collection.contains ? 'border-ink bg-ink text-bg' : 'border-edge'"
              >
                <AppIcon v-if="collection.contains" name="checkmark" :size="14" />
              </span>
            </button>
          </li>
        </ul>

        <div ref="sentinel" class="h-px" />
      </div>

      <footer v-if="failure" class="shrink-0 border-t border-line px-7 py-3.5">
        <p class="text-caption text-like" role="alert">{{ failure }}</p>
      </footer>
    </div>
  </ModalShell>

  <CollectionEditor v-else :status-id="status.id" @close="creating = false" @saved="onCreated" />
</template>
