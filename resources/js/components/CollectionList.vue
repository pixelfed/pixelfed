<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import CollectionCard from '@/components/CollectionCard.vue'
import CollectionEditor from '@/components/CollectionEditor.vue'
import { useAccountCollections } from '@/composables/useCollections'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import type { Collection } from '@/types/pixelfed'

const props = withDefaults(
  defineProps<{
    accountId: string
    variant?: 'rail' | 'dock'
    isSelf?: boolean
    publicOnly?: boolean
  }>(),
  {
    variant: 'rail',
    isSelf: false,
    publicOnly: false,
  },
)

const route = useRoute()
const router = useRouter()
const sentinel = ref<HTMLElement | null>(null)
const creating = ref(false)

watch(
  () => props.isSelf,
  (self) => {
    if (route.query.create !== '1') {
      return
    }
    if (self) {
      creating.value = true
    }
    router.replace({ query: { ...route.query, create: undefined } })
  },
  { immediate: true },
)
const query = useAccountCollections(() => props.accountId)

const collections = computed(() => {
  const all = query.data.value?.pages.flatMap((page) => page.data) ?? []
  return props.publicOnly ? all.filter((collection) => collection.visibility === 'public') : all
})

function onCreated(collection: Collection) {
  creating.value = false
  router.push({ name: 'collection', params: { id: collection.id } })
}

const SYNC_POLL_MS = 2500
const SYNC_POLLS = 12
const syncing = computed(() => query.data.value?.pages[0]?.meta.syncing === true)
let polls = 0
let pollTimer: ReturnType<typeof setTimeout> | undefined

watch(
  () => [syncing.value, query.dataUpdatedAt.value] as const,
  ([active]) => {
    clearTimeout(pollTimer)
    if (!active || polls >= SYNC_POLLS) {
      return
    }
    pollTimer = setTimeout(() => {
      polls++
      query.refetch()
    }, SYNC_POLL_MS)
  },
)

watch(
  () => props.accountId,
  () => {
    polls = 0
  },
)

onBeforeUnmount(() => clearTimeout(pollTimer))

useInfiniteScroll(sentinel, () => {
  if (query.hasNextPage.value && !query.isFetchingNextPage.value) {
    query.fetchNextPage()
  }
})
</script>

<template>
  <div
    v-if="query.isPending.value"
    class="grid animate-pulse grid-cols-3 gap-4 pt-1 motion-reduce:animate-none"
    aria-hidden="true"
  >
    <span v-for="n in 3" :key="n" class="aspect-square rounded-md bg-tile" />
  </div>

  <p v-else-if="query.isError.value" class="py-10 text-center text-mute">Collections did not load.</p>

  <p
    v-else-if="collections.length === 0 && !isSelf"
    class="py-10 text-center text-mute"
    :role="syncing ? 'status' : undefined"
  >
    {{ syncing ? 'Looking for collections.' : 'No collections yet.' }}
  </p>

  <div
    v-else
    class="grid gap-x-4 pt-1"
    :class="
      variant === 'dock'
        ? 'grid-cols-[repeat(auto-fill,minmax(min(260px,100%),1fr))] gap-y-8'
        : 'grid-cols-[repeat(auto-fill,minmax(min(280px,100%),1fr))] gap-y-7'
    "
  >
    <button
      v-if="isSelf && variant === 'dock'"
      type="button"
      class="col-span-full flex min-h-[72px] items-center gap-3.5 rounded-tile border-[1.5px] border-dashed border-edge px-4 text-left hover:border-ink"
      @click="creating = true"
    >
      <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-tile">
        <AppIcon name="add" :size="22" />
      </span>
      <span class="flex min-w-0 flex-col gap-0.5">
        <span class="text-body-lg font-semibold">New collection</span>
        <span class="text-caption text-mute">Group posts you love</span>
      </span>
    </button>

    <button
      v-else-if="isSelf"
      type="button"
      class="group flex min-w-0 flex-col gap-2.5 text-left"
      @click="creating = true"
    >
      <span
        class="flex aspect-square items-center justify-center rounded-md border-[1.5px] border-dashed border-edge text-mute group-hover:border-ink group-hover:text-ink"
      >
        <AppIcon name="add" :size="36" />
      </span>
      <span class="flex min-w-0 flex-col gap-0.5 px-0.5">
        <span class="truncate text-[15px] font-semibold">New collection</span>
        <span class="text-caption text-mute">Group posts you love</span>
      </span>
    </button>

    <CollectionCard
      v-for="collection in collections"
      :key="collection.id"
      :collection="collection"
      :variant="variant"
    />
  </div>

  <div ref="sentinel" class="h-px" />

  <CollectionEditor v-if="creating" @close="creating = false" @saved="onCreated" />
</template>
