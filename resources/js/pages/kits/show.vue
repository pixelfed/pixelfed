<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import KitChips from '@/components/KitChips.vue'
import KitFaces from '@/components/KitFaces.vue'
import KitFollowAllButton from '@/components/KitFollowAllButton.vue'
import KitMemberCard from '@/components/KitMemberCard.vue'
import KitMemberRow from '@/components/KitMemberRow.vue'
import KitPhotoStrip from '@/components/KitPhotoStrip.vue'
import KitReportModal from '@/components/KitReportModal.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import StarterKitEditor from '@/components/StarterKitEditor.vue'
import { accountName, useDocumentTitle } from '@/composables/useDocumentTitle'
import { seedFollowState, useFollow } from '@/composables/useFollow'
import { useLayout } from '@/composables/useLayout'
import { useSession } from '@/composables/useSession'
import { useDeleteStarterKit, useFollowAllInKit, useLeaveStarterKit, useStarterKit } from '@/composables/useStarterKits'
import { useToast } from '@/composables/useToast'
import { noteKitFollow, type FollowAllResult } from '@/api/starterKits'
import { requireSignIn } from '@/lib/auth'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { StarterKitMember, StarterKitPreview } from '@/types/pixelfed'
import { pluralize } from '@/utils/format'
import { shareLink } from '@/utils/share'
import { KIT_DEFAULT_MAX_ITEMS } from '@/utils/starterKits'

const props = defineProps<{
  id: string
}>()

const { active } = useLayout()
const router = useRouter()
const toast = useToast()
const { user } = useSession()
const { stateOf } = useFollow()

const kit = useStarterKit(() => props.id)
const data = computed(() => kit.data.value)
const dock = computed(() => active.value === 'dock')
const layout = computed(() => data.value?.layout ?? 'cards')
const owner = computed(() => data.value?.account)
const isOwner = computed(() => !!data.value?.is_owner)
const remote = computed(() => !!data.value?.remote)
const domain = computed(() => data.value?.domain ?? '')
const sync = computed(() => data.value?.sync ?? null)
const filling = computed(() => remote.value && sync.value?.state === 'filling')
const waiting = computed(() => (filling.value ? Math.max(0, (sync.value?.total ?? 0) - accepted.value.length) : 0))
const chipCount = computed(() => accepted.value.length + waiting.value)
const me = computed(() => user.value?.id ?? null)
const members = computed(() => data.value?.members ?? [])
const accepted = computed(() => members.value.filter((member) => member.state === 'accepted'))
const mine = computed(() => accepted.value.find((member) => member.account.id === me.value) ?? null)
const others = computed(() => accepted.value.filter((member) => member.account.id !== me.value))
const remaining = computed(() =>
  me.value ? others.value.filter((member) => stateOf(member.account.id) === 'none').length : others.value.length,
)
const notFound = computed(
  () => isAxiosError(kit.error.value) && [403, 404].includes(kit.error.value.response?.status ?? 0),
)

const revealed = ref(false)
const editing = ref(false)
const confirmDelete = ref(false)
const confirmLeave = ref(false)
const reporting = ref(false)
const busyCount = ref(0)

const photosHidden = computed(() => !!data.value?.sensitive && !isOwner.value && !revealed.value)
const hasPhotos = computed(() => members.value.some((member) => member.previews.length > 0))
const profile = computed(() => ({
  name: 'profile',
  params: { username: owner.value?.acct ?? '' },
  query: { tab: 'kits' },
}))
const ownerName = computed(() => (owner.value ? accountName(owner.value) || owner.value.username : ''))
const faces = computed(() =>
  accepted.value.map((member) => ({ id: member.account.id, avatar: member.account.avatar, acct: member.account.acct })),
)
const wall = computed(() => faces.value.slice(0, dock.value ? 8 : 12))
const strip = computed<StarterKitPreview[]>(() => {
  const out: StarterKitPreview[] = []
  const limit = dock.value ? 4 : 6
  for (let round = 0; round < 3 && out.length < limit; round++) {
    for (const member of accepted.value) {
      const preview = member.previews[round]
      if (preview) {
        out.push(preview)
      }
      if (out.length >= limit) {
        break
      }
    }
  }
  return out
})
const maxWidth = computed(() =>
  layout.value === 'cards' ? 'max-w-[780px]' : layout.value === 'faces' ? 'max-w-[680px]' : 'max-w-[640px]',
)

const remove = useDeleteStarterKit()
const leave = useLeaveStarterKit()
const { follow, undo } = useFollowAllInKit(() => props.id)

useDocumentTitle(() => {
  if (notFound.value) {
    return 'Not found'
  }
  const value = data.value
  return value ? `${value.name} by ${ownerName.value}` : null
})

watch(
  members,
  (list) => {
    for (const member of list) {
      seedFollowState(member.account.id, {
        id: member.account.id,
        following: member.following,
        requested: member.requested,
        followed_by: false,
      })
    }
  },
  { immediate: true },
)

watch(
  () => props.id,
  () => {
    revealed.value = false
    editing.value = false
  },
)

function noteFollow(member: StarterKitMember) {
  noteKitFollow(props.id, member.account.id).catch(() => {})
}

function isSelf(member: StarterKitMember): boolean {
  return member.account.id === me.value
}

function goBack() {
  if (window.history.state?.back) {
    router.back()
    return
  }
  router.push(owner.value ? profile.value : { name: 'home' })
}

async function share() {
  const value = data.value
  if (!value) {
    return
  }
  const result = await shareLink(value.url, value.name)
  if (result === 'copied') {
    toast.show({ message: 'Link copied', icon: 'link-outline' })
  } else if (result === 'failed') {
    toast.show({ message: "Couldn't copy the link" })
  }
}

function followMessage(result: FollowAllResult): string {
  const followed = result.followed.length
  const requested = result.requested.length
  let message = 'You already follow everyone here'
  if (followed && requested) {
    message = `Followed ${pluralize(followed, 'account', 'accounts')} and sent ${pluralize(requested, 'request', 'requests')}`
  } else if (followed) {
    message = `Followed ${pluralize(followed, 'account', 'accounts')}`
  } else if (requested) {
    message = `Sent ${pluralize(requested, 'follow request', 'follow requests')}`
  }
  return result.limit_reached ? `${message}. You reached the follow limit.` : message
}

function undoFollow(ids: string[]) {
  undo.mutate(ids, {
    onSuccess: (result) =>
      toast.show({
        message: `Unfollowed ${pluralize(result.unfollowed.length, 'account', 'accounts')}`,
        icon: 'arrow-undo-outline',
      }),
    onError: (error) => toast.show({ message: getErrorMessage(error, 'That did not work. Try again.') }),
  })
}

function followAll() {
  if (!requireSignIn() || remaining.value === 0 || follow.isPending.value) {
    return
  }
  busyCount.value = remaining.value
  follow.mutate(undefined, {
    onSuccess: (result) => {
      const ids = [...result.followed, ...result.requested]
      toast.show(
        {
          message: followMessage(result),
          icon: 'checkmark-circle',
          action: ids.length ? { label: 'Undo', run: () => undoFollow(ids) } : undefined,
        },
        ids.length ? 8000 : 5000,
      )
    },
    onError: (error) => toast.show({ message: getErrorMessage(error, 'That did not work. Try again.') }),
  })
}

function askDelete() {
  remove.reset()
  confirmDelete.value = true
}

function onDelete() {
  const value = data.value
  if (!value) {
    return
  }
  remove.mutate(value.id, {
    onSuccess: () => {
      confirmDelete.value = false
      onDeleted()
    },
  })
}

function onDeleted() {
  const name = data.value?.name ?? ''
  editing.value = false
  toast.show({ message: `Deleted ${name}`, icon: 'trash-outline' })
  router.replace(profile.value)
}

function askLeave() {
  leave.reset()
  confirmLeave.value = true
}

function onLeave() {
  const value = data.value
  const item = mine.value
  if (!value || !item) {
    return
  }
  leave.mutate(
    remote.value ? { kitId: value.id, featureId: value.feature_id ?? null } : { kitId: value.id, itemId: item.item_id },
    {
      onSuccess: () => {
        confirmLeave.value = false
        toast.show({ message: `Removed from ${value.name}`, icon: 'checkmark-circle' })
      },
    },
  )
}

const followProps = computed(() => ({
  remaining: remaining.value,
  busy: follow.isPending.value,
  busyCount: busyCount.value,
  done: !!me.value && remaining.value === 0,
}))

const title = 'font-display font-bold tracking-[-0.03em] text-balance wrap-anywhere'
const curator = 'flex min-h-7 items-center gap-2 text-small'
const sharePill =
  'inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-full border-[1.5px] border-line px-[18px] text-[15px] font-semibold hover:border-edge'
const shareRound =
  'flex size-11 shrink-0 items-center justify-center rounded-full border-[1.5px] border-line hover:border-edge'
</script>

<template>
  <div
    v-if="kit.isPending.value"
    class="mx-auto flex w-full max-w-[640px] animate-pulse flex-col gap-4 py-16 motion-reduce:animate-none"
    aria-hidden="true"
  >
    <span class="h-11 w-44 rounded-full bg-tile" />
    <span class="h-7 w-72 rounded-full bg-tile" />
    <span class="h-4 w-56 rounded-full bg-tile" />
  </div>

  <section v-else-if="!data" class="flex flex-col items-start gap-3 py-16">
    <h1 class="font-display text-display">
      {{ notFound ? 'This starter kit is not available.' : 'This starter kit did not load.' }}
    </h1>
    <RouterLink :to="{ name: 'home' }" class="text-small font-semibold text-accent">Go home</RouterLink>
  </section>

  <div
    v-else
    class="mx-auto flex w-full flex-col"
    :class="[maxWidth, dock ? 'gap-4 pb-6' : 'gap-6 pb-10']"
    :data-kit-layout="layout"
  >
    <div class="flex items-center gap-1" :class="dock ? '-mx-2 h-12' : 'h-16'">
      <button
        type="button"
        aria-label="Back"
        class="flex size-touch items-center justify-center rounded-full hover:bg-tile"
        :class="dock ? '' : '-ml-3'"
        data-page-back
        @click="goBack"
      >
        <AppIcon name="chevron-back" :size="22" />
      </button>
      <span class="text-small font-semibold text-mute">Starter kit</span>
      <span class="flex-1" />
      <DropdownMenu v-if="isOwner || mine || me || remote" label="Starter kit options">
        <template #trigger="{ toggle, expanded }">
          <button
            type="button"
            aria-label="Starter kit options"
            aria-haspopup="menu"
            :aria-expanded="expanded"
            class="flex size-touch items-center justify-center rounded-full hover:bg-tile"
            :class="[expanded ? 'bg-tile' : '', dock ? '' : '-mr-3']"
            @click="toggle"
          >
            <AppIcon name="ellipsis-horizontal" :size="22" />
          </button>
        </template>
        <template v-if="isOwner">
          <DropdownItem icon="create-outline" @select="editing = true">Edit</DropdownItem>
          <DropdownItem icon="trash-outline" tone="danger" @select="askDelete">Delete</DropdownItem>
        </template>
        <template v-else>
          <DropdownItem v-if="remote && data?.remote_url" icon="open-outline" :href="data.remote_url" external>
            Open on {{ domain }}
          </DropdownItem>
          <DropdownItem
            v-if="mine && (!remote || data?.feature_id)"
            icon="remove-circle-outline"
            tone="danger"
            @select="askLeave"
          >
            Remove me from it
          </DropdownItem>
          <DropdownItem v-if="me" icon="flag-outline" @select="reporting = true">Report</DropdownItem>
        </template>
      </DropdownMenu>
    </div>

    <p
      v-if="data.hidden_by_staff || (isOwner && data.sensitive_by_staff)"
      class="flex items-start gap-3 rounded-2xl bg-tile px-4 py-3.5 text-[14px] leading-[1.45] text-ink-soft"
      role="status"
      data-kit-staff-note
    >
      <AppIcon
        :name="data.hidden_by_staff ? 'eye-off-outline' : 'alert-circle-outline'"
        :size="18"
        class="mt-px shrink-0"
      />
      <span v-if="data.hidden_by_staff">
        <strong class="font-semibold text-ink">Hidden by the {{ appConfig.domain }} team.</strong>
        {{
          isOwner
            ? 'Only you can see this kit. It is off your profile and other servers no longer get it.'
            : remote
              ? 'Only staff here can see it.'
              : 'Only its owner and staff can see it.'
        }}
      </span>
      <span v-else>
        <strong class="font-semibold text-ink">Marked sensitive by the {{ appConfig.domain }} team.</strong>
        People see a warning before its photos, and the mark stays on when you edit the kit.
      </span>
    </p>

    <header
      v-if="layout === 'faces'"
      class="flex flex-col items-center text-center"
      :class="
        dock ? 'gap-3 rounded-[22px] bg-tile px-3.5 pt-4 pb-[18px]' : 'gap-3.5 rounded-3xl bg-tile px-10 pt-7 pb-[22px]'
      "
    >
      <div
        class="grid justify-center gap-2.5"
        :style="{ gridTemplateColumns: `repeat(${Math.min(dock ? 4 : 6, wall.length || 1)}, ${dock ? 44 : 52}px)` }"
        data-kit-wall
      >
        <RouterLink
          v-for="face in wall"
          :key="face.id"
          :to="{ name: 'profile', params: { username: face.acct } }"
          :aria-label="face.acct"
          class="rounded-full ring-[3px] ring-bg"
        >
          <Avatar :src="face.avatar" :name="face.acct" :size="dock ? 44 : 52" />
        </RouterLink>
      </div>
      <h1 :class="[title, dock ? 'text-[24px] leading-[1.12]' : 'text-[32px] leading-[1.1]']">{{ data.name }}</h1>
      <RouterLink v-if="owner" :to="profile" :class="curator" data-kit-curator>
        <Avatar :src="owner.avatar" :name="owner.acct" :size="22" />
        <span>
          by
          <b class="font-semibold">{{ owner.acct }}</b>
        </span>
      </RouterLink>
      <p
        v-if="data.description"
        class="max-w-[480px] text-pretty wrap-anywhere text-ink-soft"
        :class="dock ? 'text-[14px] leading-[1.45]' : 'text-[16px] leading-normal'"
      >
        {{ data.description }}
      </p>
      <KitChips :kit="data" :count="chipCount" :owner="isOwner" center on-tile />
      <div class="flex gap-2" :class="dock ? 'w-full' : 'pt-1'">
        <KitFollowAllButton v-if="others.length" v-bind="followProps" :grow="dock" on-tile @follow="followAll" />
        <button v-if="dock" type="button" aria-label="Share" :class="[shareRound, 'bg-surface']" @click="share">
          <AppIcon name="share-outline" :size="20" />
        </button>
        <button v-else type="button" :class="[sharePill, 'bg-surface']" @click="share">
          <AppIcon name="share-outline" :size="18" />
          Share
        </button>
      </div>
    </header>

    <header v-else-if="layout === 'cards'" class="flex flex-col" :class="dock ? 'gap-3' : 'gap-3.5'">
      <KitPhotoStrip
        v-if="strip.length"
        :previews="strip"
        :count="dock ? 4 : 6"
        :hidden="photosHidden"
        :icon-size="22"
        class="gap-0.5"
        :class="dock ? 'h-[110px] rounded-[14px]' : 'h-[150px] rounded-2xl'"
      />
      <KitFaces v-else :faces="faces.slice(0, 5)" :size="dock ? 38 : 44" :extra="faces.length - 5" />
      <div class="flex flex-wrap items-end gap-x-6 gap-y-3">
        <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-2.5">
          <h1 :class="[title, dock ? 'text-[26px] leading-[1.12]' : 'text-[32px] leading-[1.1]']">{{ data.name }}</h1>
          <RouterLink v-if="owner" :to="profile" :class="[curator, 'self-start']" data-kit-curator>
            <Avatar :src="owner.avatar" :name="owner.acct" :size="22" />
            <span>
              by
              <b class="font-semibold">{{ owner.acct }}</b>
            </span>
          </RouterLink>
        </div>
        <div v-if="!dock" class="flex gap-2.5">
          <KitFollowAllButton v-if="others.length" v-bind="followProps" @follow="followAll" />
          <button type="button" aria-label="Share" :class="shareRound" @click="share">
            <AppIcon name="share-outline" :size="20" />
          </button>
        </div>
      </div>
      <p
        v-if="data.description"
        class="max-w-[620px] text-pretty wrap-anywhere text-ink-soft"
        :class="dock ? 'text-[15px] leading-[1.45]' : 'text-[16px] leading-normal'"
      >
        {{ data.description }}
      </p>
      <KitChips :kit="data" :count="chipCount" :owner="isOwner" />
      <div v-if="dock" class="flex gap-2">
        <KitFollowAllButton v-if="others.length" v-bind="followProps" grow @follow="followAll" />
        <button type="button" aria-label="Share" :class="shareRound" @click="share">
          <AppIcon name="share-outline" :size="20" />
        </button>
      </div>
    </header>

    <header v-else class="flex flex-col" :class="dock ? 'gap-3' : 'gap-3.5'">
      <KitFaces :faces="faces.slice(0, 5)" :size="dock ? 38 : 44" :extra="faces.length - 5" />
      <h1 :class="[title, dock ? 'text-[26px] leading-[1.12]' : 'text-[32px] leading-[1.1]']">{{ data.name }}</h1>
      <RouterLink v-if="owner" :to="profile" :class="[curator, 'self-start']" data-kit-curator>
        <Avatar :src="owner.avatar" :name="owner.acct" :size="22" />
        <span>
          by
          <b class="font-semibold">{{ owner.acct }}</b>
        </span>
      </RouterLink>
      <p
        v-if="data.description"
        class="text-pretty wrap-anywhere text-ink-soft"
        :class="dock ? 'text-[15px] leading-[1.45]' : 'text-[16px] leading-normal'"
      >
        {{ data.description }}
      </p>
      <KitChips :kit="data" :count="chipCount" :owner="isOwner" />
      <div class="flex gap-2.5 pt-1">
        <KitFollowAllButton v-if="others.length" v-bind="followProps" :grow="dock" @follow="followAll" />
        <button v-if="dock" type="button" aria-label="Share" :class="shareRound" @click="share">
          <AppIcon name="share-outline" :size="20" />
        </button>
        <button v-else type="button" :class="sharePill" @click="share">
          <AppIcon name="share-outline" :size="18" />
          Share
        </button>
      </div>
    </header>

    <div
      v-if="data.sensitive && !isOwner && hasPhotos"
      class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-2xl bg-tile py-2.5 pr-2 pl-4 text-small"
      data-kit-sensitive
    >
      <AppIcon name="eye-off-outline" :size="18" class="shrink-0" />
      <span class="min-w-0 flex-1 text-pretty">
        {{
          revealed
            ? 'Photos from a sensitive starter kit.'
            : 'Photos are hidden because this starter kit is marked sensitive.'
        }}
      </span>
      <button
        v-if="!revealed"
        type="button"
        class="min-h-touch px-2 font-semibold text-accent"
        @click="revealed = true"
      >
        Show photos
      </button>
    </div>

    <p
      v-if="filling && waiting > 0"
      class="flex items-center gap-2.5 rounded-2xl bg-tile px-4 py-3 text-[14px] leading-[1.45]"
      role="status"
      data-kit-filling
    >
      <AppIcon name="refresh-outline" :size="17" class="shrink-0 animate-spin motion-reduce:animate-none" />
      <span>
        Getting {{ pluralize(waiting, 'person', 'people') }} from {{ domain }}. This takes a moment the first time.
      </span>
    </p>

    <ul
      v-if="filling && waiting > 0 && members.length === 0"
      class="grid gap-2.5"
      :class="dock ? 'grid-cols-1' : 'grid-cols-[repeat(auto-fill,minmax(min(240px,100%),1fr))]'"
      aria-hidden="true"
      data-kit-skeletons
    >
      <li
        v-for="n in Math.min(waiting, dock ? 3 : 6)"
        :key="n"
        class="flex flex-col gap-3 rounded-[18px] border border-line p-3"
      >
        <span class="flex items-center gap-2.5">
          <span class="size-10 rounded-full bg-tile" />
          <span class="flex flex-col gap-1.5">
            <span class="h-2.5 w-16 rounded-full bg-tile" />
            <span class="h-2.5 w-24 rounded-full bg-tile" />
          </span>
        </span>
        <span class="aspect-[3/1] rounded-xl bg-tile" />
      </li>
    </ul>

    <p v-else-if="members.length === 0" class="py-10 text-center text-mute">
      {{ isOwner ? 'No one is in this starter kit yet.' : 'This starter kit is empty.' }}
    </p>

    <ul
      v-else-if="layout === 'cards'"
      class="grid gap-2.5"
      :class="dock ? 'grid-cols-1' : 'grid-cols-[repeat(auto-fill,minmax(min(240px,100%),1fr))]'"
      aria-label="People in this starter kit"
    >
      <li v-for="member in members" :key="member.item_id" class="flex">
        <KitMemberCard
          :member="member"
          :self="isSelf(member)"
          :hide-photos="photosHidden"
          class="flex-1"
          @followed="noteFollow(member)"
        />
      </li>
    </ul>

    <section
      v-else
      :aria-label="layout === 'list' ? undefined : 'People in this starter kit'"
      :class="layout === 'list' ? 'border-t border-line pt-1.5' : ''"
    >
      <h2 v-if="layout === 'list'" class="py-2.5 text-[15px] font-semibold">
        {{ pluralize(accepted.length, 'account', 'accounts') }}
      </h2>
      <ul class="flex flex-col">
        <li v-for="member in members" :key="member.item_id">
          <KitMemberRow
            :member="member"
            :self="isSelf(member)"
            :hide-photos="photosHidden"
            :size="layout === 'list' ? (dock ? 44 : 48) : dock ? 42 : 44"
            :thumbs="layout === 'faces' ? (dock ? 2 : 3) : 0"
            :bio="layout === 'list' || !dock"
            @followed="noteFollow(member)"
          />
        </li>
      </ul>
    </section>
  </div>

  <KitReportModal
    v-if="reporting && data"
    :kit-id="data.id"
    :name="data.name"
    :owner="data.account.acct"
    :count="chipCount"
    :faces="faces"
    @close="reporting = false"
  />

  <StarterKitEditor
    v-if="editing && data"
    :kit="data"
    :max-items="data.max_items ?? KIT_DEFAULT_MAX_ITEMS"
    @close="editing = false"
    @saved="editing = false"
    @deleted="onDeleted"
  />

  <ConfirmModal
    v-if="confirmDelete && data"
    title="Delete starter kit"
    :body="`“${data.name}” will be deleted. The people in it aren't affected.`"
    confirm-label="Delete"
    pending-label="Deleting"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="onDelete"
    @close="confirmDelete = false"
  />

  <ConfirmModal
    v-if="confirmLeave && data"
    title="Remove me from this starter kit"
    :body="`You'll be taken out of “${data.name}”, and ${owner?.acct ?? 'its owner'} can't add you again.`"
    confirm-label="Remove"
    pending-label="Removing"
    tone="danger"
    :pending="leave.isPending.value"
    :error="leave.isError.value ? getErrorMessage(leave.error.value) : ''"
    @confirm="onLeave"
    @close="confirmLeave = false"
  />
</template>
