<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { fetchProfileBackfill } from '@/api/accounts'
import AppIcon from '@/components/AppIcon.vue'
import ArchiveList from '@/components/ArchiveList.vue'
import BackfillLine from '@/components/BackfillLine.vue'
import CollectionList from '@/components/CollectionList.vue'
import ProfileHeaderSkeleton from '@/components/profile/ProfileHeaderSkeleton.vue'
import ProfileHeader from '@/components/ProfileHeader.vue'
import ProfilePinnedCollections from '@/components/ProfilePinnedCollections.vue'
import ProfilePosts from '@/components/ProfilePosts.vue'
import ProfileTabs, { type ProfileTab } from '@/components/ProfileTabs.vue'
import ProfileViewSwitch from '@/components/ProfileViewSwitch.vue'
import ReportModal from '@/components/ReportModal.vue'
import SensitiveNotice from '@/components/SensitiveNotice.vue'
import StarterKitList from '@/components/StarterKitList.vue'
import { useAccountStatuses, useProfile } from '@/composables/useAccount'
import { useBackfill } from '@/composables/useBackfill'
import { profileTitle, useDocumentTitle } from '@/composables/useDocumentTitle'
import { useRelationship } from '@/composables/useFollow'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useLayout } from '@/composables/useLayout'
import { useProfileView } from '@/composables/useProfileView'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { useTextPosts } from '@/composables/useTextPosts'
import { loginUrl } from '@/lib/auth'
import { appConfig } from '@/lib/config'
import { rememberedLayout } from '@/lib/profileLayouts'
import { timeAgo } from '@/utils/format'
import { groupRoute } from '@/utils/groups'
import { remoteOrigin } from '@/utils/origin'
import { withDisplay } from '@/utils/profileDisplay'
import { rememberSensitiveProfile, sensitiveProfileSeen, sensitiveWall } from '@/utils/sensitiveProfile'

const props = defineProps<{
  username: string
}>()

const { t } = useI18n()
const { active, isNarrow, isCompact } = useLayout()
const wideHeader = computed(() => active.value === 'rail' && !isNarrow.value)
const { user } = useSession()
const { config } = useSiteConfig()

const route = useRoute()
const router = useRouter()
const reporting = ref(false)

function queryTab(): ProfileTab | null {
  const value = route.query.tab
  return value === 'collections' || value === 'kits' || value === 'archived' ? value : null
}

const tab = ref<ProfileTab>(queryTab() ?? 'posts')
const tabPicked = ref(queryTab() !== null)
const sentinel = ref<HTMLElement | null>(null)
const skeletonLayout = computed(() => rememberedLayout(props.username))

const profile = useProfile(() => props.username)
const account = computed(() => profile.data.value?.account)
const display = computed(() => withDisplay(profile.data.value?.display))
const pinnedCollections = computed(() => profile.data.value?.pinned_collections ?? [])
const PIN_POLL_MS = 3000
const PIN_POLLS = 8
let pinPolls = 0
let pinTimer: ReturnType<typeof setTimeout> | undefined

watch(
  () => [profile.data.value?.pinned_collections_syncing === true, profile.dataUpdatedAt.value] as const,
  ([syncing]) => {
    clearTimeout(pinTimer)
    if (!syncing || pinPolls >= PIN_POLLS) {
      return
    }
    pinTimer = setTimeout(() => {
      pinPolls++
      profile.refetch()
    }, PIN_POLL_MS)
  },
)

watch(
  () => props.username,
  () => {
    pinPolls = 0
  },
)

const groupId = computed(() => profile.data.value?.group?.id ?? null)

watch(
  groupId,
  (id) => {
    if (id) {
      router.replace(groupRoute(id))
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => clearTimeout(pinTimer))
const { view: chosenView } = useProfileView()
const postsView = computed(() => (display.value.switch ? chosenView.value : 'layout'))
const origin = computed(() => remoteOrigin(account.value?.url))
const accountId = computed(() => account.value?.id)
const isSelf = computed(() => !!user.value && user.value.id === accountId.value)
const showKits = computed(
  () =>
    (!origin.value || appConfig.remoteKits) &&
    config.value?.features?.starter_kits !== false &&
    (isSelf.value || (profile.data.value?.starter_kits_count ?? 0) > 0 || !!profile.data.value?.starter_kits_syncing),
)
const textPosts = useTextPosts()
const showText = computed(() => textPosts.showFor(accountId.value))
const listTab = computed(() => tab.value === 'collections' || tab.value === 'kits' || tab.value === 'archived')
const feed = computed(() => (tab.value === 'shares' ? 'shares' : showText.value ? 'all' : 'posts'))

const relationship = useRelationship(
  accountId,
  computed(() => !!user.value && !isSelf.value),
)

const wall = computed(() => sensitiveWall(profile.error.value))
const sensitiveSeen = ref(0)
const sensitiveGate = computed(() => {
  const value = account.value
  if (!value?.sensitive_profile || !user.value || isSelf.value) {
    return false
  }
  return sensitiveSeen.value >= 0 && !sensitiveProfileSeen(value.id)
})

function viewSensitive() {
  if (accountId.value) {
    rememberSensitiveProfile(accountId.value)
  }
  sensitiveSeen.value++
}

function leaveSensitive() {
  if (window.history.state?.back) {
    router.back()
    return
  }
  router.push({ name: 'home' })
}

const isPrivate = computed(() => {
  const value = account.value
  if (!value?.locked || isSelf.value) {
    return false
  }
  return !user.value || relationship.data.value?.following !== true
})
const checkingAccess = computed(
  () => !!account.value?.locked && !!user.value && !isSelf.value && relationship.isPending.value,
)

const statuses = useAccountStatuses(
  accountId,
  feed,
  computed(() => !isPrivate.value && !checkingAccess.value && !sensitiveGate.value),
)

const pinned = computed(() => (tab.value === 'posts' && !isPrivate.value ? (profile.data.value?.pinned ?? []) : []))
const pinnedIds = computed(() => pinned.value.map((status) => status.id))
const posts = computed(() => {
  const loaded = statuses.data.value?.pages.flatMap((page) => page.data) ?? []
  const skip = new Set(pinnedIds.value)
  return [...pinned.value, ...loaded.filter((status) => !skip.has(status.id))]
})
const backfill = useBackfill(
  () => props.username,
  () => profile.data.value?.posts_backfill ?? null,
  (acct) => fetchProfileBackfill(acct).then((res) => res.backfill),
  showFound,
  () =>
    profile.refetch().then(
      () => undefined,
      () => undefined,
    ),
)
const backfillChecking = computed(() => tab.value === 'posts' && backfill.state.value?.state === 'checking')
const backfillLine = computed(() => {
  const state = backfill.state.value
  if (!state?.host || !origin.value || tab.value !== 'posts') {
    return ''
  }
  if (state.state === 'checking') {
    return posts.value.length
      ? t('webui.profile.page.checking_more', { host: state.host })
      : t('webui.profile.page.checking', { host: state.host })
  }
  return state.checked_at
    ? t('webui.profile.page.up_to_date', { host: state.host, time: timeAgo(state.checked_at) })
    : ''
})

async function showFound() {
  await statuses.refetch().catch(() => null)
  if (statuses.hasNextPage.value && !statuses.isFetchingNextPage.value) {
    statuses.fetchNextPage()
  }
}

const headerStatuses = computed(() => [...(profile.data.value?.pinned ?? []), ...(profile.data.value?.posts ?? [])])
const notFound = computed(
  () => isAxiosError(profile.error.value) && [400, 404, 410].includes(profile.error.value.response?.status ?? 0),
)
const needsLogin = computed(
  () => isAxiosError(statuses.error.value) && [401, 403].includes(statuses.error.value.response?.status ?? 0),
)

useDocumentTitle(() =>
  account.value
    ? profileTitle(account.value)
    : wall.value
      ? t('webui.profile.page.sensitive_profile')
      : notFound.value
        ? t('webui.common.not_found')
        : null,
)

watch(
  () => props.username,
  () => {
    tab.value = 'posts'
    tabPicked.value = false
  },
)

watch(
  () => [account.value?.id, display.value.start, display.value.shares, showKits.value, isSelf.value] as const,
  ([id, start, shares, kits, self]) => {
    if (!id) {
      return
    }
    if (!tabPicked.value) {
      tab.value = start
    }
    if ((!shares && tab.value === 'shares') || (!kits && tab.value === 'kits') || (!self && tab.value === 'archived')) {
      tab.value = 'posts'
    }
  },
  { immediate: true },
)

function pickTab() {
  tabPicked.value = true
}

function showCollections() {
  tab.value = 'collections'
  pickTab()
}

watch(
  () => account.value?.id,
  (id) => {
    if (!id || route.query.report !== '1') {
      return
    }
    reporting.value = !!user.value && !isSelf.value
    router.replace({ query: { ...route.query, report: undefined } })
  },
  { immediate: true },
)

useInfiniteScroll(sentinel, () => {
  if (!listTab.value && statuses.hasNextPage.value && !statuses.isFetchingNextPage.value) {
    statuses.fetchNextPage()
  }
})
</script>

<template>
  <div
    v-if="profile.isPending.value || groupId"
    class="flex flex-col"
    :class="[active === 'rail' && 'pt-10', !wideHeader && 'gap-10']"
    aria-busy="true"
  >
    <span class="sr-only">{{ t('webui.profile.page.loading') }}</span>
    <ProfileHeaderSkeleton :layout="skeletonLayout" :wide="wideHeader" />
    <div
      class="flex animate-pulse flex-col motion-reduce:animate-none"
      :class="active === 'dock' ? 'gap-4' : ''"
      aria-hidden="true"
    >
      <div class="flex justify-center gap-12 border-t border-line">
        <div v-for="n in 2" :key="n" class="flex h-[52px] items-center">
          <span class="h-3 w-16 rounded-full bg-tile" />
        </div>
      </div>
      <div class="grid grid-cols-3 gap-1">
        <span v-for="n in 6" :key="n" class="aspect-square rounded-md bg-tile" />
      </div>
    </div>
  </div>

  <SensitiveNotice v-else-if="wall" mode="guest" :acct="wall.acct" :labels="wall.labels" />

  <section v-else-if="!account || !profile.data.value" class="flex flex-col items-start gap-3 py-16">
    <h1 class="font-display text-display">
      {{ notFound ? t('webui.profile.page.unavailable') : t('webui.profile.page.load_failed') }}
    </h1>
    <p v-if="notFound" class="text-mute">{{ t('webui.profile.page.link_broken') }}</p>
    <RouterLink :to="{ name: 'home' }" class="text-small font-semibold text-accent">
      {{ t('webui.common.go_home') }}
    </RouterLink>
  </section>

  <SensitiveNotice
    v-else-if="sensitiveGate"
    mode="viewer"
    :acct="account.acct"
    :labels="account.sensitive_profile ?? null"
    @view="viewSensitive"
    @back="leaveSensitive"
  />

  <div v-else class="flex flex-col" :class="[active === 'rail' && 'pt-10', !wideHeader && 'gap-10']">
    <ProfileHeader
      :profile="profile.data.value"
      :relationship="relationship.data.value ?? profile.data.value.relationship"
      :variant="wideHeader ? 'rail' : 'dock'"
      :is-self="isSelf"
      :statuses="headerStatuses"
    />

    <section
      v-if="isPrivate"
      class="flex flex-col items-center gap-3 border-t border-line py-14 text-center"
      aria-labelledby="private-heading"
    >
      <span class="mb-1 flex size-16 items-center justify-center rounded-full border-[1.5px] border-ink">
        <AppIcon name="lock-closed-outline" :size="28" />
      </span>
      <h2 id="private-heading" class="font-display text-title">
        {{ t('webui.profile.page.private_title') }}
      </h2>
      <p class="max-w-[34ch] text-mute">
        <template v-if="appConfig.guest">
          {{ t('webui.profile.page.private_guest', { acct: account.acct }) }}
        </template>
        <template v-else-if="relationship.data.value?.requested">
          {{ t('webui.profile.page.private_requested') }}
        </template>
        <template v-else>{{ t('webui.profile.page.private_follow', { acct: account.acct }) }}</template>
      </p>
      <a
        v-if="appConfig.guest"
        :href="loginUrl($route.fullPath)"
        class="mt-2 inline-flex h-touch items-center justify-center rounded-full bg-ink px-[18px] text-[15px] font-semibold text-bg"
      >
        {{ t('webui.common.log_in') }}
      </a>
    </section>

    <div v-else class="flex flex-col" :class="active === 'dock' ? 'gap-4' : ''">
      <ProfilePinnedCollections
        v-if="pinnedCollections.length"
        :collections="pinnedCollections"
        :kind="display.collection_style"
        :compact="isCompact"
        :see-all="tab !== 'collections'"
        :class="active === 'dock' ? '' : 'pb-7'"
        @see-all="showCollections"
      />
      <div class="relative flex flex-col" :class="active === 'dock' ? 'gap-3' : ''">
        <ProfileTabs
          v-model="tab"
          :shares="display.shares"
          :kits="showKits"
          :archived="isSelf"
          @update:model-value="pickTab"
        />
        <ProfileViewSwitch
          v-if="display.switch && !listTab"
          v-model="chosenView"
          :kind="display.posts"
          :variant="active === 'dock' ? 'dock' : 'rail'"
          :class="active === 'dock' ? 'self-end' : 'absolute top-1 right-0'"
        />
      </div>

      <CollectionList v-if="tab === 'collections'" :account-id="account.id" :variant="active" :is-self="isSelf" />

      <StarterKitList v-else-if="tab === 'kits'" :account-id="account.id" :variant="active" :is-self="isSelf" />

      <ArchiveList v-else-if="tab === 'archived'" note />

      <template v-else>
        <BackfillLine
          v-if="backfillLine && !checkingAccess && !statuses.isPending.value && !statuses.isError.value"
          :checking="backfillChecking"
          :text="backfillLine"
          :class="active === 'dock' ? '' : 'pt-3 pb-4'"
          data-profile-backfill
          :data-state="backfill.state.value?.state"
        />

        <div
          v-if="checkingAccess || statuses.isPending.value"
          class="grid animate-pulse grid-cols-3 gap-1 motion-reduce:animate-none"
          aria-hidden="true"
        >
          <span v-for="n in 6" :key="n" class="aspect-square rounded-md bg-tile" />
        </div>

        <I18nT
          v-else-if="needsLogin"
          keypath="webui.profile.page.login_to_see_posts"
          tag="p"
          scope="global"
          class="py-10 text-center text-mute"
        >
          <template #login>
            <a :href="loginUrl($route.fullPath)" class="font-semibold text-accent">{{ t('webui.common.log_in') }}</a>
          </template>
        </I18nT>
        <p v-else-if="statuses.isError.value" class="py-10 text-center text-mute">
          {{ t('webui.profile.page.posts_load_failed') }}
        </p>

        <p v-else-if="posts.length === 0 && !backfillChecking" class="py-10 text-center text-mute">
          {{ tab === 'shares' ? t('webui.profile.page.no_shares') : t('webui.common.no_posts_yet') }}
        </p>

        <ProfilePosts
          v-else-if="posts.length"
          :statuses="posts"
          :pinned="pinnedIds"
          :display="display"
          :view="postsView"
          :show-text="showText && tab === 'posts'"
        />

        <p
          v-if="
            origin && tab === 'posts' && statuses.isSuccess.value && !statuses.hasNextPage.value && !backfillChecking
          "
          class="flex flex-wrap items-center justify-center gap-x-1.5 py-8 text-center text-small text-mute"
        >
          {{ t('webui.profile.page.older_missing') }}
          <a :href="origin.url" target="_blank" rel="noopener noreferrer" class="font-semibold text-accent">
            {{ t('webui.profile.page.see_origin', { host: origin.host }) }}
          </a>
        </p>
      </template>
    </div>

    <div ref="sentinel" class="h-px" />
  </div>

  <ReportModal
    v-if="reporting && account"
    object-type="user"
    :object-id="account.id"
    :name="account.acct"
    @close="reporting = false"
  />
</template>
