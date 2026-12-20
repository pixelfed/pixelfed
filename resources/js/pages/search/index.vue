<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { lookupHost, RANGES, type DiscoverRange, type TrendingKind } from '@/api/discover'
import AccountCard from '@/components/AccountCard.vue'
import AccountRow from '@/components/AccountRow.vue'
import AppIcon from '@/components/AppIcon.vue'
import ChoiceChips from '@/components/ChoiceChips.vue'
import CollectionLinkCard from '@/components/CollectionLinkCard.vue'
import CollectionResultCard from '@/components/CollectionResultCard.vue'
import FollowButton from '@/components/FollowButton.vue'
import GroupCard from '@/components/groups/GroupCard.vue'
import KitBrowseCard from '@/components/KitBrowseCard.vue'
import KitLinkCard from '@/components/KitLinkCard.vue'
import PostCardDock from '@/components/PostCardDock.vue'
import PostCardRail from '@/components/PostCardRail.vue'
import PostGrid from '@/components/PostGrid.vue'
import SearchField from '@/components/SearchField.vue'
import SearchPlaceList from '@/components/SearchPlaceList.vue'
import { openedSearches, useSearch, useTrending } from '@/composables/useDiscover'
import { useLayout } from '@/composables/useLayout'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { useSuggestedAccounts } from '@/composables/useSuggestedAccounts'
import { appConfig } from '@/lib/config'
import { TRENDING_TEXT_PICKER } from '@/lib/features'
import type { SearchOpen, Status } from '@/types/pixelfed'
import { pluralize } from '@/utils/format'
import { groupPostRoute, groupRoute } from '@/utils/groups'
import { searchPlaceLine } from '@/utils/places'

type Filter = 'all' | 'accounts' | 'groups' | 'hashtags' | 'places' | 'collections' | 'starter_kits' | 'posts'

const FILTERS: { key: Filter; label: string }[] = [
  { key: 'all', label: 'All' },
  { key: 'accounts', label: 'Accounts' },
  { key: 'groups', label: 'Groups' },
  { key: 'hashtags', label: 'Hashtags' },
  { key: 'places', label: 'Places' },
  { key: 'collections', label: 'Collections' },
  { key: 'starter_kits', label: 'Starter kits' },
  { key: 'posts', label: 'Posts' },
]

const route = useRoute()
const router = useRouter()
const { active, postStyle } = useLayout()
const { user } = useSession()
const { config: siteConfig } = useSiteConfig()
const filters = computed(() =>
  siteConfig.value?.features?.starter_kits === false ? FILTERS.filter((f) => f.key !== 'starter_kits') : FILTERS,
)

const text = ref(typeof route.query.q === 'string' ? route.query.q : '')
const query = ref(text.value.trim())
const filter = ref<Filter>('all')
const range = ref<DiscoverRange>('daily')
const trendingKind = ref<TrendingKind>('photos')

const TRENDING_KINDS: { value: TrendingKind; label: string }[] = [
  { value: 'photos', label: 'Photos' },
  { value: 'text', label: 'Text' },
]

let timer: ReturnType<typeof setTimeout> | undefined

watch(text, (value) => {
  openedSearches.delete(value.trim().toLowerCase())
  clearTimeout(timer)
  timer = setTimeout(() => {
    query.value = value.trim()
    router.replace({ query: query.value ? { q: query.value } : {} })
  }, 250)
})

watch(
  () => route.query.q,
  (value) => {
    const next = typeof value === 'string' ? value : ''
    if (next !== query.value) {
      text.value = next
      query.value = next.trim()
    }
  },
)

const isDock = computed(() => active.value === 'dock')
const railPosts = computed(() => postStyle.value === 'rail')
const searching = computed(() => query.value.length > 0)
const lookup = computed(() => /^https?:\/\//i.test(query.value))
const lookupDomain = computed(() => lookupHost(query.value))
const remoteHost = computed(() =>
  lookupDomain.value && lookupDomain.value !== appConfig.domain ? lookupDomain.value : null,
)

const results = useSearch(query)
const popular = useSuggestedAccounts()
const trending = useTrending(
  range,
  computed(() => !searching.value),
  computed(() => (TRENDING_TEXT_PICKER ? trendingKind.value : 'photos')),
)
const trendingText = computed(() => TRENDING_TEXT_PICKER && trendingKind.value === 'text')

const accounts = computed(() => results.data.value?.accounts ?? [])
const hashtags = computed(() => results.data.value?.hashtags ?? [])
const statuses = computed(() => results.data.value?.statuses ?? [])
const collections = computed(() => results.data.value?.collections ?? [])
const groups = computed(() => results.data.value?.groups ?? [])
const kits = computed(() => results.data.value?.starter_kits ?? [])
const places = computed(() => results.data.value?.places ?? [])
const notAllowed = computed(() => results.data.value?.not_allowed ?? null)
const popularAccounts = computed(() =>
  (popular.data.value ?? []).filter((account) => account.id !== user.value?.id).slice(0, 5),
)
const checking = computed(() => results.isPending.value || (!!lookupDomain.value && results.isFetching.value))
const empty = computed(
  () =>
    !checking.value &&
    !accounts.value.length &&
    !hashtags.value.length &&
    !statuses.value.length &&
    !collections.value.length &&
    !groups.value.length &&
    !kits.value.length &&
    !places.value.length,
)

watch(
  () => results.data.value?.open ?? null,
  (open) => {
    const key = query.value.toLowerCase()
    if (!open || openedSearches.has(key)) {
      return
    }
    openedSearches.add(key)
    router.push(openRoute(open))
  },
  { immediate: true },
)

function openRoute(open: SearchOpen) {
  return open.type === 'group_post' && open.post_id
    ? groupPostRoute(open.group_id, open.post_id)
    : groupRoute(open.group_id)
}

const opened = computed(() => (lookup.value ? statuses.value : []))
const linked = computed(() => (lookup.value ? collections.value : []))
const linkedKits = computed(() => (lookup.value ? kits.value : []))
const namedKits = computed(() => (lookup.value ? [] : kits.value))

function server(status: Status): string {
  const acct = (status.reblog ?? status).account.acct
  return acct.includes('@') ? acct.slice(acct.lastIndexOf('@') + 1) : appConfig.domain
}

function show(section: Exclude<Filter, 'all'>): boolean {
  return filter.value === 'all' || filter.value === section
}

function limit<T>(items: T[], section: Exclude<Filter, 'all'>, max: number): T[] {
  return filter.value === section ? items : items.slice(0, max)
}
</script>

<template>
  <div class="flex flex-col gap-9" :class="isDock ? '' : 'pt-7'">
    <div class="w-full" :class="isDock ? 'mx-auto max-w-[680px]' : ''">
      <SearchField v-model="text" />
    </div>

    <template v-if="!searching">
      <section v-if="popularAccounts.length" aria-label="Popular accounts" class="flex flex-col gap-4">
        <h2 class="font-display text-title">Popular accounts</h2>
        <div class="flex flex-wrap gap-3">
          <AccountCard v-for="account in popularAccounts" :key="account.id" :account="account" />
        </div>
      </section>

      <section aria-label="Trending posts" class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-1">
          <h2 class="font-display text-title">Trending</h2>
          <div class="flex flex-wrap items-center gap-x-5 gap-y-1">
            <template v-if="TRENDING_TEXT_PICKER">
              <ChoiceChips v-model="trendingKind" label="Post type" :options="TRENDING_KINDS" />
              <span v-if="!isDock" aria-hidden="true" class="h-5 w-px bg-line" />
            </template>
            <div role="tablist" aria-label="Range" class="flex gap-6">
              <button
                v-for="option in RANGES"
                :key="option.value"
                type="button"
                role="tab"
                :aria-selected="range === option.value"
                class="h-touch text-[15px]"
                :class="range === option.value ? 'font-semibold' : 'font-medium text-mute'"
                @click="range = option.value"
              >
                {{ option.label }}
              </button>
            </div>
          </div>
        </div>

        <div
          v-if="trending.isPending.value"
          class="grid animate-pulse grid-cols-3 gap-1 motion-reduce:animate-none"
          aria-hidden="true"
        >
          <span v-for="n in 6" :key="n" class="aspect-square rounded-md bg-tile" />
        </div>
        <p v-else-if="trending.isError.value" class="py-10 text-mute">Trending posts did not load.</p>
        <p v-else-if="!trending.data.value?.length" class="py-10 text-mute">
          {{ trendingText ? 'No text posts are trending yet.' : 'Nothing is trending yet.' }}
        </p>
        <PostGrid
          v-else
          :statuses="trending.data.value"
          :variant="isDock ? 'masonry' : 'square'"
          :feature="!isDock && !trendingText"
          :show-text="trendingText"
        />
      </section>
    </template>

    <div v-else class="flex w-full flex-col gap-7" :class="isDock ? 'mx-auto max-w-[680px]' : ''">
      <div
        role="tablist"
        aria-label="Result type"
        class="-mt-7 flex [scrollbar-width:none] gap-5 overflow-x-auto overscroll-x-contain border-b border-line sm:gap-6 [&::-webkit-scrollbar]:hidden"
      >
        <button
          v-for="option in filters"
          :key="option.key"
          type="button"
          role="tab"
          :aria-selected="filter === option.key"
          class="h-touch shrink-0 text-[15px] whitespace-nowrap"
          :class="
            filter === option.key ? 'font-semibold shadow-[inset_0_-2px_0_var(--color-ink)]' : 'font-medium text-mute'
          "
          @click="filter = option.key"
        >
          {{ option.label }}
        </button>
      </div>

      <SearchPlaceList v-if="filter === 'places'" :query="query" />
      <p v-else-if="checking" class="text-mute" role="status">
        {{ remoteHost ? `Checking ${remoteHost}.` : 'Searching.' }}
      </p>
      <p v-else-if="notAllowed" class="text-mute" role="status" data-search-not-allowed>
        {{ notAllowed }} isn't one of the servers {{ appConfig.domain }} federates with.
      </p>
      <p
        v-else-if="results.isError.value || (empty && lookupDomain)"
        class="flex flex-wrap items-center gap-x-3 text-mute"
      >
        {{ results.isError.value ? 'Search did not load.' : `No results for “${query}”.` }}
        <button type="button" class="min-h-touch text-small font-semibold text-accent" @click="results.refetch()">
          Try again
        </button>
      </p>
      <p v-else-if="empty" class="text-mute">No results for “{{ query }}”.</p>

      <template v-else>
        <section
          v-if="(filter === 'all' || filter === 'starter_kits') && linkedKits.length"
          aria-label="Starter kit"
          class="flex flex-col gap-6"
        >
          <KitLinkCard v-for="kit in linkedKits" :key="kit.id" :kit="kit" />
        </section>

        <section v-if="show('collections') && linked.length" aria-label="Collection" class="flex flex-col gap-6">
          <CollectionLinkCard v-for="collection in linked" :key="collection.id" :collection="collection" />
        </section>

        <section v-if="show('posts') && opened.length" aria-label="Posts" class="flex flex-col gap-6">
          <div v-for="status in opened" :key="status.id" class="flex flex-col gap-2">
            <p class="flex items-center gap-1.5 text-caption text-mute">
              <AppIcon name="earth-outline" :size="14" />
              Post from {{ server(status) }}
            </p>
            <PostCardDock v-if="!railPosts" :status="status" :siblings="opened" />
            <div v-else class="w-full" :class="isDock ? '' : 'max-w-feed-rail'">
              <PostCardRail :status="status" :siblings="opened" />
            </div>
          </div>
        </section>

        <div
          v-if="
            (show('accounts') && accounts.length) ||
            (show('hashtags') && hashtags.length) ||
            (filter === 'all' && places.length)
          "
          class="flex flex-col gap-7"
          :class="isDock || filter !== 'all' ? '' : places.length ? 'sm:flex-row sm:gap-12' : 'sm:flex-row sm:gap-16'"
        >
          <section
            v-if="show('accounts') && accounts.length"
            aria-label="Accounts"
            class="flex min-w-0 flex-1 flex-col"
          >
            <div class="flex min-h-touch items-center justify-between">
              <h2 class="font-display text-title">Accounts</h2>
              <button
                v-if="filter === 'all' && accounts.length > 3"
                type="button"
                class="min-h-touch text-small font-semibold text-accent"
                @click="filter = 'accounts'"
              >
                See all
              </button>
            </div>
            <AccountRow
              v-for="account in limit(accounts, 'accounts', 3)"
              :key="account.id"
              :name="account.acct"
              :avatar="account.avatar"
              :sub="pluralize(account.followers_count, 'follower', 'followers')"
              :to="{ name: 'profile', params: { username: account.acct } }"
              :size="44"
            >
              <FollowButton v-if="account.id !== user?.id" :account="account" variant="text" />
            </AccountRow>
          </section>

          <section
            v-if="show('hashtags') && hashtags.length"
            aria-label="Hashtags"
            class="flex min-w-0 flex-1 flex-col"
          >
            <div class="flex min-h-touch items-center justify-between">
              <h2 class="font-display text-title">Hashtags</h2>
              <button
                v-if="filter === 'all' && hashtags.length > 3"
                type="button"
                class="min-h-touch text-small font-semibold text-accent"
                @click="filter = 'hashtags'"
              >
                See all
              </button>
            </div>
            <RouterLink
              v-for="tag in limit(hashtags, 'hashtags', 3)"
              :key="tag.name"
              :to="{ name: 'tag', params: { name: tag.name } }"
              class="flex min-h-[60px] items-center gap-3"
            >
              <span class="flex size-touch shrink-0 items-center justify-center rounded-full bg-tile">
                <AppIcon name="pricetag-outline" :size="20" />
              </span>
              <span class="flex min-w-0 flex-col">
                <span class="truncate font-semibold">#{{ tag.name }}</span>
                <span v-if="tag.count != null" class="text-caption text-mute">
                  {{ pluralize(tag.count, 'post', 'posts') }}
                </span>
              </span>
            </RouterLink>
          </section>

          <section
            v-if="filter === 'all' && places.length"
            aria-label="Places"
            data-search-places
            class="flex min-w-0 flex-1 flex-col"
          >
            <div class="flex min-h-touch items-center justify-between">
              <h2 class="font-display text-title">Places</h2>
              <button type="button" class="min-h-touch text-small font-semibold text-accent" @click="filter = 'places'">
                See all
              </button>
            </div>
            <RouterLink
              v-for="place in places.slice(0, 3)"
              :key="place.id"
              :to="{ name: 'place', params: { id: place.id, slug: place.slug } }"
              class="flex min-h-[60px] items-center gap-3"
            >
              <span class="flex size-touch shrink-0 items-center justify-center rounded-full bg-tile">
                <AppIcon name="location-outline" :size="20" />
              </span>
              <span class="flex min-w-0 flex-col">
                <span class="truncate font-semibold">{{ place.name }}</span>
                <span class="truncate text-caption text-mute">{{ searchPlaceLine(place) }}</span>
              </span>
            </RouterLink>
          </section>
        </div>

        <section
          v-if="show('groups') && groups.length"
          aria-label="Groups"
          data-search-groups
          class="flex flex-col gap-2"
        >
          <div class="flex min-h-touch items-center justify-between">
            <h2 class="font-display text-title">Groups</h2>
            <button
              v-if="filter === 'all' && groups.length > 2"
              type="button"
              class="min-h-touch text-small font-semibold text-accent"
              :class="groups.length > 3 ? '' : 'sm:hidden'"
              @click="filter = 'groups'"
            >
              See all
            </button>
          </div>
          <div class="grid grid-cols-2 gap-x-4 gap-y-6 sm:grid-cols-3">
            <GroupCard
              v-for="(group, index) in limit(groups, 'groups', 3)"
              :key="group.id"
              :group="group"
              stacked
              :class="filter === 'all' && index === 2 ? 'max-sm:hidden' : ''"
            />
          </div>
        </section>

        <section
          v-if="show('collections') && collections.length && !lookup"
          aria-label="Collections"
          data-search-collections
          class="flex flex-col gap-2"
        >
          <div class="flex min-h-touch items-center justify-between">
            <h2 class="font-display text-title">Collections</h2>
            <button
              v-if="filter === 'all' && collections.length > 2"
              type="button"
              class="min-h-touch text-small font-semibold text-accent"
              :class="collections.length > 3 ? '' : 'sm:hidden'"
              @click="filter = 'collections'"
            >
              See all
            </button>
          </div>
          <div class="grid grid-cols-2 gap-x-4 gap-y-6 sm:grid-cols-3">
            <CollectionResultCard
              v-for="(collection, index) in limit(collections, 'collections', 3)"
              :key="collection.id"
              :collection="collection"
              :class="filter === 'all' && index === 2 ? 'max-sm:hidden' : ''"
            />
          </div>
        </section>

        <section
          v-if="show('starter_kits') && namedKits.length"
          aria-label="Starter kits"
          data-search-kits
          class="flex flex-col gap-2"
        >
          <div class="flex min-h-touch items-center justify-between">
            <h2 class="font-display text-title">Starter kits</h2>
            <button
              v-if="filter === 'all' && namedKits.length > 3"
              type="button"
              class="min-h-touch text-small font-semibold text-accent"
              @click="filter = 'starter_kits'"
            >
              See all
            </button>
          </div>
          <div v-if="isDock || filter === 'starter_kits'" class="flex flex-col">
            <KitBrowseCard v-for="kit in limit(namedKits, 'starter_kits', 3)" :key="kit.id" :kit="kit" variant="row" />
          </div>
          <div v-else class="grid grid-cols-3 gap-x-5 gap-y-7">
            <KitBrowseCard v-for="kit in namedKits.slice(0, 3)" :key="kit.id" :kit="kit" />
          </div>
          <RouterLink
            v-if="filter === 'starter_kits'"
            :to="{ name: 'starterKits', query: { q: query } }"
            class="mt-3 flex h-touch items-center justify-center gap-1.5 rounded-full bg-tile text-[14px] font-semibold hover:bg-screen"
            data-search-kits-browse
          >
            Browse all starter kits
            <AppIcon name="chevron-forward" :size="15" />
          </RouterLink>
        </section>

        <p
          v-if="filter === 'starter_kits' && !kits.length"
          class="flex flex-wrap items-center gap-x-3 text-mute"
          data-search-kits-empty
        >
          No starter kits match “{{ query }}”.
          <RouterLink :to="{ name: 'starterKits' }" class="min-h-touch font-semibold text-accent">
            Browse starter kits
          </RouterLink>
        </p>

        <section v-if="show('posts') && statuses.length && !lookup" aria-label="Posts" class="flex flex-col gap-2">
          <div class="flex min-h-touch items-center justify-between">
            <h2 class="font-display text-title">Posts</h2>
            <button
              v-if="filter === 'all' && statuses.length > 6"
              type="button"
              class="min-h-touch text-small font-semibold text-accent"
              @click="filter = 'posts'"
            >
              See all
            </button>
          </div>
          <PostGrid :statuses="limit(statuses, 'posts', 6)" variant="square" show-text />
        </section>
      </template>
    </div>
  </div>
</template>
