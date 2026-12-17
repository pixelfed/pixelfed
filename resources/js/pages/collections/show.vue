<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import CollectionEditor from '@/components/CollectionEditor.vue'
import CollectionPostPicker from '@/components/CollectionPostPicker.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import PostGrid from '@/components/PostGrid.vue'
import PostGridSkeleton from '@/components/PostGridSkeleton.vue'
import RemoteSyncChip from '@/components/RemoteSyncChip.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import {
  useCollection,
  useCollectionItems,
  usePinCollection,
  useRemoveCollectionItems,
} from '@/composables/useCollections'
import { accountName, useDocumentTitle } from '@/composables/useDocumentTitle'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useLayout } from '@/composables/useLayout'
import { useRemoteSync } from '@/composables/useRemoteSync'
import { useToast } from '@/composables/useToast'
import { cropSrc, cropStyle } from '@/lib/focus'
import { getErrorMessage } from '@/lib/http'
import type { CollectionSort, Status } from '@/types/pixelfed'
import { collectionVeil, VISIBILITY_LABELS } from '@/utils/collections'
import { formatCount, pluralize, timeAgo } from '@/utils/format'
import { dangerButton, secondaryButton } from '@/utils/form'
import { isVideo } from '@/utils/media'
import { remoteOrigin } from '@/utils/origin'
import { shareLink } from '@/utils/share'

const props = defineProps<{
  id: string
}>()

const SORT_OPTIONS: { key: CollectionSort; label: string }[] = [
  { key: 'oldest', label: 'Oldest first' },
  { key: 'recent', label: 'Newest first' },
]

const { active } = useLayout()
const router = useRouter()
const sentinel = ref<HTMLElement | null>(null)
const shareLabel = ref('Share')
const sortOverride = ref<CollectionSort | null>(null)
const revealed = ref(false)
const editing = ref(false)
const picking = ref(false)
const selecting = ref(false)
const selected = ref<string[]>([])
const confirmRemove = ref(false)
const notice = ref('')

const collection = useCollection(() => props.id)
const data = computed(() => collection.data.value)
const isOwner = computed(() => !!data.value?.is_owner)
const gated = computed(() => !!data.value?.sensitive && !isOwner.value && !revealed.value)
const veil = computed(() => (data.value ? collectionVeil(data.value, 16 / 9) : null))
const activeSort = computed<CollectionSort>(() => sortOverride.value ?? data.value?.sort ?? 'oldest')
const sortLabel = computed(() => SORT_OPTIONS.find((option) => option.key === activeSort.value)?.label ?? '')
const items = useCollectionItems(
  () => props.id,
  sortOverride,
  computed(() => !!data.value && !gated.value),
)
const remove = useRemoveCollectionItems(() => props.id)
const pin = usePinCollection()
const toast = useToast()
const pinned = computed(() => !!data.value?.pinned)

const posts = computed<Status[]>(
  () => items.data.value?.pages.flatMap((page) => page.data.map((item) => item.status)) ?? [],
)
const postIds = computed(() => posts.value.map((post) => post.id))
const notFound = computed(
  () => isAxiosError(collection.error.value) && [403, 404].includes(collection.error.value.response?.status ?? 0),
)
const owner = computed(() => data.value?.account)
const remote = computed(() => !!data.value?.remote)
const remoteLink = computed(() => (remote.value ? remoteOrigin(data.value?.remote_url) : null))
const domain = computed(() => data.value?.domain ?? '')
const sync = useRemoteSync(() => props.id)
const syncState = computed(() => sync.state.value)
const capped = computed(() => {
  const value = data.value
  return (
    !!value?.remote &&
    value.total_items != null &&
    value.total_items > sync.total.value &&
    syncState.value !== 'filling' &&
    posts.value.length > 0 &&
    !items.hasNextPage.value
  )
})
const fetchingRemote = computed(() => remote.value && (syncState.value === 'filling' || syncState.value === 'checking'))

watch(
  () => [props.id, !!data.value] as const,
  ([id, loaded], previous) => {
    if (loaded && (!previous || previous[0] !== id || !previous[1])) {
      sync.start(data.value?.sync)
    }
  },
  { immediate: true },
)

useDocumentTitle(() => {
  if (notFound.value) {
    return 'Not found'
  }
  const value = data.value
  if (!value) {
    return null
  }
  const by = accountName(value.account) || `@${value.account.username}`
  return `${value.title?.trim() || 'Collection'} by ${by}`
})
const profile = computed(() => ({
  name: 'profile',
  params: { username: owner.value?.acct ?? '' },
  query: { tab: 'collections' },
}))
const badge = computed(() =>
  isOwner.value && data.value && data.value.visibility !== 'public' ? VISIBILITY_LABELS[data.value.visibility] : '',
)
const meta = computed(() => {
  const value = data.value
  if (!value) {
    return ''
  }
  const updated = timeAgo(value.updated_at, 'long')
  return [pluralize(value.post_count ?? posts.value.length, 'post', 'posts'), updated ? `Updated ${updated}` : '']
    .filter(Boolean)
    .join(' · ')
})

watch(
  () => props.id,
  () => {
    sortOverride.value = null
    revealed.value = false
    stopSelecting()
  },
)

function setSort(sort: CollectionSort) {
  sortOverride.value = sort === data.value?.sort ? null : sort
}

async function share() {
  const result = await shareLink(window.location.href, data.value?.title ?? '')
  if (result === 'copied') {
    shareLabel.value = 'Link copied'
    setTimeout(() => {
      shareLabel.value = 'Share'
    }, 2000)
  }
}

function startSelecting() {
  selected.value = []
  selecting.value = true
}

function stopSelecting() {
  selecting.value = false
  selected.value = []
}

function toggle(id: string) {
  selected.value = selected.value.includes(id)
    ? selected.value.filter((entry) => entry !== id)
    : [...selected.value, id]
}

function askRemove() {
  remove.reset()
  confirmRemove.value = true
}

function onRemove() {
  remove.mutate([...selected.value], {
    onSuccess: () => {
      confirmRemove.value = false
      stopSelecting()
    },
  })
}

function togglePin() {
  const value = data.value
  if (!value || pin.isPending.value) {
    return
  }
  const next = !pinned.value
  pin.mutate(
    { id: value.id, pin: next },
    {
      onSuccess: () =>
        toast.show({ message: next ? 'Pinned to your profile' : 'Unpinned from your profile', icon: 'pin' }),
      onError: (error) => toast.show({ message: getErrorMessage(error, 'That did not work. Try again.') }),
    },
  )
}

function onDeleted() {
  editing.value = false
  router.replace(profile.value)
}

function onAdded(count: number) {
  picking.value = false
  notice.value = count ? `Added ${pluralize(count, 'post', 'posts')}.` : 'Those posts were already here.'
  setTimeout(() => {
    notice.value = ''
  }, 3000)
}

useInfiniteScroll(sentinel, () => {
  if (items.hasNextPage.value && !items.isFetchingNextPage.value) {
    items.fetchNextPage()
  }
})

const pill =
  'inline-flex h-touch items-center justify-center gap-2 rounded-full border-[1.5px] border-ink px-[18px] text-[15px] font-semibold'
const softPill =
  'inline-flex h-touch items-center justify-center gap-2 rounded-full bg-tile px-[18px] text-[15px] font-semibold hover:bg-screen'
</script>

<template>
  <div
    v-if="collection.isPending.value"
    class="flex animate-pulse flex-col gap-4 py-16 motion-reduce:animate-none"
    aria-hidden="true"
  >
    <span class="h-6 w-56 rounded-full bg-tile" />
    <span class="h-4 w-72 rounded-full bg-tile" />
  </div>

  <section v-else-if="!data" class="flex flex-col items-start gap-3 py-16">
    <h1 class="font-display text-display">
      {{ notFound ? 'This collection is not available.' : 'This collection did not load.' }}
    </h1>
    <RouterLink :to="{ name: 'home' }" class="text-small font-semibold text-accent">Go home</RouterLink>
  </section>

  <div v-else class="flex flex-col" :class="active === 'dock' ? 'gap-8' : ''">
    <header v-if="active === 'dock'" class="flex flex-col items-center gap-3.5 text-center">
      <RouterLink v-if="owner" :to="profile" class="flex min-h-touch items-center gap-2 text-[15px]">
        <Avatar :src="owner.avatar" :name="owner.acct" :size="28" />
        <span class="font-semibold">{{ owner.acct }}</span>
      </RouterLink>
      <span v-if="remote" data-remote-from class="flex items-center gap-1.5 text-caption text-mute">
        <AppIcon name="earth-outline" :size="14" />
        Collection from {{ domain }}
      </span>
      <span v-if="badge" class="rounded-full bg-tile px-3 py-1 text-caption font-semibold">{{ badge }}</span>
      <h1 class="max-w-full font-display text-display wrap-anywhere">{{ data.title || 'Untitled' }}</h1>
      <p v-if="data.description" class="max-w-[min(46ch,100%)] text-body-lg text-pretty wrap-anywhere text-ink-soft">
        {{ data.description }}
      </p>
      <p class="text-small text-mute">{{ meta }}</p>
      <RemoteSyncChip
        v-if="remote"
        :state="syncState"
        :domain="domain"
        :resolved="sync.resolved.value"
        :total="sync.total.value"
      />
      <div class="flex flex-wrap items-center justify-center gap-2">
        <button type="button" :class="pill" @click="share">
          <AppIcon name="share-outline" :size="18" />
          {{ shareLabel }}
        </button>
        <a
          v-if="remoteLink"
          :href="remoteLink.url"
          target="_blank"
          rel="noopener noreferrer"
          data-remote-link
          :class="softPill"
        >
          <AppIcon name="open-outline" :size="18" />
          {{ domain }}
        </a>
        <template v-if="isOwner">
          <button type="button" :class="softPill" @click="editing = true">
            <AppIcon name="create-outline" :size="18" />
            Edit
          </button>
          <button type="button" :class="softPill" @click="picking = true">
            <AppIcon name="add" :size="18" />
            Add posts
          </button>
          <button type="button" :class="softPill" :aria-pressed="pinned" data-pin-toggle @click="togglePin">
            <AppIcon name="pin" :size="18" />
            {{ pinned ? 'Unpin from profile' : 'Pin to profile' }}
          </button>
        </template>
      </div>
    </header>

    <template v-else>
      <RouterLink
        v-if="owner"
        :to="profile"
        class="flex h-16 items-center gap-1.5 self-start text-small font-semibold text-mute"
        data-page-back
      >
        <AppIcon name="chevron-back" :size="16" />
        {{ owner.acct }}'s collections
      </RouterLink>

      <header class="flex flex-wrap items-end justify-between gap-x-8 gap-y-5 pb-7">
        <div class="flex min-w-0 flex-[1_1_360px] flex-col gap-2.5">
          <span v-if="remote" data-remote-from class="flex items-center gap-1.5 text-caption text-mute">
            <AppIcon name="earth-outline" :size="14" />
            Collection from {{ domain }}
          </span>
          <span v-if="badge" class="self-start rounded-full bg-tile px-3 py-1 text-caption font-semibold">
            {{ badge }}
          </span>
          <h1 class="font-display text-[28px] leading-[1.15] font-bold tracking-[-0.03em] wrap-anywhere">
            {{ data.title || 'Untitled' }}
          </h1>
          <p
            v-if="data.description"
            class="max-w-[52ch] text-[15px] leading-[1.45] text-pretty wrap-anywhere text-ink-soft"
          >
            {{ data.description }}
          </p>
          <div class="flex flex-wrap items-center gap-2 text-small text-mute">
            <RouterLink
              v-if="owner"
              :to="profile"
              tabindex="-1"
              aria-hidden="true"
              class="flex rounded-full"
              data-account-avatar
            >
              <Avatar :src="owner.avatar" :name="owner.acct" :size="24" />
            </RouterLink>
            <Avatar v-else :src="null" :size="24" />
            <RouterLink v-if="owner" :to="profile" class="font-semibold text-ink">{{ owner.acct }}</RouterLink>
            <span>· {{ meta }}</span>
            <RemoteSyncChip
              v-if="remote"
              :state="syncState"
              :domain="domain"
              :resolved="sync.resolved.value"
              :total="sync.total.value"
            />
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <a
            v-if="remoteLink"
            :href="remoteLink.url"
            target="_blank"
            rel="noopener noreferrer"
            data-remote-link
            :class="softPill"
          >
            <AppIcon name="open-outline" :size="18" />
            View on {{ domain }}
          </a>
          <template v-if="isOwner">
            <button type="button" :class="softPill" @click="picking = true">
              <AppIcon name="add" :size="18" />
              Add posts
            </button>
            <button type="button" :class="softPill" @click="editing = true">
              <AppIcon name="create-outline" :size="18" />
              Edit
            </button>
            <button type="button" :class="softPill" :aria-pressed="pinned" data-pin-toggle @click="togglePin">
              <AppIcon name="pin" :size="18" />
              {{ pinned ? 'Unpin from profile' : 'Pin to profile' }}
            </button>
          </template>
          <button type="button" :class="pill" @click="share">
            <AppIcon name="share-outline" :size="18" />
            {{ shareLabel }}
          </button>
        </div>
      </header>
    </template>

    <section
      v-if="gated"
      aria-label="Sensitive content"
      class="relative isolate flex flex-col items-center gap-3 overflow-hidden rounded-tile bg-tile px-6 py-14 text-center"
      :class="veil ? 'text-white' : ''"
    >
      <template v-if="veil">
        <img :src="veil" alt="" data-collection-veil class="absolute inset-0 -z-10 size-full object-cover" />
        <span class="absolute inset-0 -z-10 bg-black/35" />
      </template>
      <AppIcon name="eye-off-outline" :size="32" />
      <p class="font-display text-title-sm">Sensitive content</p>
      <p class="max-w-[40ch] text-pretty" :class="veil ? 'text-white/85' : 'text-mute'">
        {{ owner?.acct }} marked this collection as sensitive.
      </p>
      <button type="button" :class="[pill, veil ? 'border-white' : '']" @click="revealed = true">
        Show collection
      </button>
    </section>

    <div v-else class="flex flex-col">
      <div v-if="posts.length > 1 || isOwner" class="flex min-h-touch items-center justify-between gap-3 pb-3">
        <DropdownMenu label="Sort posts" align="start">
          <template #trigger="{ toggle: toggleMenu, expanded }">
            <button
              type="button"
              class="-ml-2 inline-flex h-touch items-center gap-1.5 rounded-full px-2 text-small font-semibold hover:bg-tile"
              aria-haspopup="menu"
              :aria-expanded="expanded"
              @click="toggleMenu"
            >
              {{ sortLabel }}
              <AppIcon name="chevron-down" :size="16" />
            </button>
          </template>
          <DropdownItem
            v-for="option in SORT_OPTIONS"
            :key="option.key"
            :icon="activeSort === option.key ? 'checkmark' : null"
            @select="setSort(option.key)"
          >
            {{ option.label }}
          </DropdownItem>
        </DropdownMenu>

        <span v-if="notice" class="text-small text-mute" role="status">{{ notice }}</span>

        <template v-if="isOwner && posts.length > 0">
          <button
            v-if="!selecting"
            type="button"
            class="-mr-2 inline-flex h-touch items-center rounded-full px-2 text-small font-semibold text-accent hover:bg-tile"
            @click="startSelecting"
          >
            Select
          </button>
          <button
            v-else
            type="button"
            class="-mr-2 inline-flex h-touch items-center rounded-full px-2 text-small font-semibold hover:bg-tile"
            @click="stopSelecting"
          >
            Done
          </button>
        </template>
      </div>

      <PostGridSkeleton v-if="items.isPending.value" />

      <p v-else-if="items.isError.value" class="py-10 text-center text-mute">Posts did not load.</p>

      <div v-else-if="posts.length === 0" class="flex flex-col items-center gap-3 py-10 text-center">
        <p class="text-mute">{{ fetchingRemote ? `Getting posts from ${domain}.` : 'This collection is empty.' }}</p>
        <button v-if="isOwner" type="button" :class="pill" @click="picking = true">
          <AppIcon name="add" :size="18" />
          Add posts
        </button>
      </div>

      <ul v-else-if="selecting" class="grid grid-cols-3 gap-1" aria-label="Select posts to remove">
        <li v-for="post in posts" :key="post.id">
          <button
            type="button"
            :aria-pressed="selected.includes(post.id)"
            :aria-label="post.content_text?.trim() || 'Post'"
            class="relative block aspect-square w-full overflow-hidden rounded-md bg-tile"
            :class="selected.includes(post.id) ? 'ring-[3px] ring-accent ring-inset' : ''"
            @click="toggle(post.id)"
          >
            <img
              :src="cropSrc(post.media_attachments?.[0])"
              alt=""
              loading="lazy"
              class="absolute inset-0 size-full object-cover"
              :class="selected.includes(post.id) ? 'opacity-80' : ''"
              :style="cropStyle(post.media_attachments?.[0])"
            />
            <AppIcon
              v-if="isVideo(post.media_attachments?.[0])"
              name="play"
              :size="18"
              class="absolute bottom-2 left-2 text-white drop-shadow"
            />
            <span
              class="absolute top-2 right-2 flex size-6 items-center justify-center rounded-full border-2 border-white"
              :class="selected.includes(post.id) ? 'border-accent bg-accent text-on-accent' : 'bg-black/20'"
            >
              <AppIcon v-if="selected.includes(post.id)" name="checkmark" :size="16" />
            </span>
          </button>
        </li>
      </ul>

      <PostGrid
        v-else
        :statuses="posts"
        :variant="active === 'dock' ? 'masonry' : 'square'"
        :revealed="revealed"
        data-collection-grid
      />

      <p v-if="capped && !selecting" data-remote-cap class="py-6 text-center text-small text-pretty text-mute">
        Showing {{ formatCount(posts.length) }} of {{ formatCount(data.total_items ?? 0) }} posts.
        <a
          v-if="remoteLink"
          :href="remoteLink.url"
          target="_blank"
          rel="noopener noreferrer"
          class="font-semibold text-accent"
        >
          See the rest on {{ domain }}
        </a>
      </p>

      <div ref="sentinel" class="h-px" />
    </div>

    <div
      v-if="selecting"
      class="sticky z-20 mt-4 flex items-center gap-3 rounded-full border border-line bg-surface py-2 pr-2 pl-5 shadow-dock"
      :class="active === 'dock' ? 'bottom-28' : 'bottom-6'"
    >
      <span class="min-w-0 flex-1 truncate text-[15px] font-semibold" role="status">
        {{ selected.length ? `${formatCount(selected.length)} selected` : 'Select posts to remove' }}
      </span>
      <button type="button" :class="secondaryButton" @click="stopSelecting">Cancel</button>
      <button type="button" :class="dangerButton" :disabled="selected.length === 0" @click="askRemove">Remove</button>
    </div>
  </div>

  <CollectionEditor
    v-if="editing && data"
    :collection="data"
    @close="editing = false"
    @saved="editing = false"
    @deleted="onDeleted"
  />

  <CollectionPostPicker
    v-if="picking && data"
    :collection="data"
    :existing-ids="postIds"
    @close="picking = false"
    @added="onAdded"
  />

  <ConfirmModal
    v-if="confirmRemove"
    title="Remove posts"
    :body="`${pluralize(selected.length, 'post', 'posts')} will be removed from this collection. They stay on their profiles.`"
    confirm-label="Remove"
    pending-label="Removing"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="onRemove"
    @close="confirmRemove = false"
  />
</template>
