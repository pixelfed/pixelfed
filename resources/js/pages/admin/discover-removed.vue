<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useAdminDiscover, useAdminDiscoverRemovals, useRestoreToDiscover } from '@/composables/useAdminDiscover'
import { getErrorMessage } from '@/lib/http'
import type { AdminDiscoverRemoval, AdminDiscoverRemovalKind } from '@/types/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'

const route = useRoute()
const router = useRouter()
const { can } = useAdminSession()
const canAct = computed(() => can('discover'))

const kind = computed<AdminDiscoverRemovalKind>(() => (route.query.kind === 'account' ? 'account' : 'post'))
const page = computed(() => Math.max(1, Number(route.query.page) || 1))

const overview = useAdminDiscover()
const list = useAdminDiscoverRemovals(kind, page)
const restore = useRestoreToDiscover()
const error = ref('')

const rows = computed(() => list.data.value?.data ?? [])
const counts = computed(() => overview.data.value?.removed ?? null)
const TABS = computed(() => [
  { key: 'post' as const, label: 'Posts', count: counts.value?.posts },
  { key: 'account' as const, label: 'Accounts', count: counts.value?.accounts },
])

function setQuery(patch: Record<string, string | null>) {
  const query: Record<string, string> = {}
  for (const [key, value] of Object.entries({ ...route.query, ...patch })) {
    if (typeof value === 'string' && value !== '') {
      query[key] = value
    }
  }
  router.replace({ query })
}

function title(row: AdminDiscoverRemoval): string {
  const acct = row.account?.acct ?? 'someone'
  return row.kind === 'post' ? `Post by ${acct}` : acct
}

function detail(row: AdminDiscoverRemoval): string {
  const verb = row.kind === 'post' ? 'Removed' : 'Kept out'
  const by = row.removed_by ? ` by ${row.removed_by.acct}` : ''
  const when = row.created_at ? `, ${timeAgo(row.created_at)}` : ''
  return `${verb}${by}${when}${row.note ? `. ${row.note}` : ''}`
}

function undo(row: AdminDiscoverRemoval) {
  error.value = ''
  restore.mutate(row.id, {
    onError: (failure) => {
      error.value = getErrorMessage(failure, 'That could not be undone.')
    },
  })
}
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1100px] flex-col gap-6">
    <div class="flex flex-col gap-2">
      <RouterLink
        :to="{ name: 'adminDiscover' }"
        class="inline-flex items-center gap-1 self-start text-small font-semibold text-mute hover:text-ink"
      >
        <AppIcon name="chevron-back" :size="16" />
        Discover
      </RouterLink>
      <h1 class="font-display text-[40px] leading-none font-extrabold tracking-[-0.05em] sm:text-[48px]">
        Removed from Discover
      </h1>
      <p class="text-body-lg text-ink-soft">
        Removed posts never show in Discover. Kept out accounts never show anywhere in Discover.
      </p>
    </div>

    <div role="group" aria-label="Kind" class="flex flex-wrap gap-1.5">
      <button
        v-for="tab in TABS"
        :key="tab.key"
        type="button"
        :aria-pressed="kind === tab.key"
        class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-small font-semibold"
        :class="kind === tab.key ? 'bg-primary text-on-primary' : 'border border-edge text-ink-soft hover:bg-tile'"
        :data-removed-kind="tab.key"
        @click="setQuery({ kind: tab.key === 'post' ? null : tab.key, page: null })"
      >
        {{ tab.label }}
        <span v-if="tab.count !== undefined" class="opacity-70">{{ formatCount(tab.count) }}</span>
      </button>
    </div>

    <p v-if="error" class="text-small text-like" role="alert">{{ error }}</p>

    <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">This list could not be loaded.</p>
      <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
    </div>
    <div v-else-if="list.isPending.value" class="flex flex-col gap-1" aria-busy="true">
      <div v-for="n in 5" :key="n" class="h-[66px] rounded-[16px] bg-tile" />
    </div>
    <div v-else-if="!rows.length" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
      <span class="font-display text-title">Nothing here</span>
      <span class="text-body text-mute">
        {{ kind === 'post' ? 'No posts were removed from Discover.' : 'No accounts are kept out of Discover.' }}
      </span>
    </div>
    <ul v-else class="m-0 flex list-none flex-col border-b border-line p-0" data-removed-list>
      <li v-for="row in rows" :key="row.id" class="flex min-h-[66px] items-center gap-3.5 border-t border-line py-2">
        <a
          v-if="row.kind === 'post'"
          :href="row.post?.url ?? undefined"
          target="_blank"
          rel="noopener"
          class="size-11 shrink-0 overflow-hidden rounded-[8px] bg-tile"
          :aria-label="title(row)"
        >
          <img v-if="row.post?.preview_url" :src="row.post.preview_url" alt="" class="size-full object-cover" />
        </a>
        <Avatar v-else :src="row.account?.avatar ?? null" :name="row.account?.username ?? ''" :size="44" />
        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
          <span class="truncate font-semibold">{{ title(row) }}</span>
          <span class="truncate text-small text-mute">{{ detail(row) }}</span>
        </span>
        <button
          v-if="canAct"
          type="button"
          :class="secondaryButton"
          :disabled="restore.isPending.value"
          @click="undo(row)"
        >
          Undo
        </button>
      </li>
    </ul>

    <div v-if="page > 1 || list.data.value?.meta.has_more" class="flex flex-wrap items-center gap-2.5">
      <span class="flex-1 text-small text-mute">Page {{ formatCount(page) }}</span>
      <button
        type="button"
        :class="secondaryButton"
        :disabled="page <= 1"
        @click="setQuery({ page: page > 2 ? String(page - 1) : null })"
      >
        Previous
      </button>
      <button
        type="button"
        :class="secondaryButton"
        :disabled="!list.data.value?.meta.has_more"
        @click="setQuery({ page: String(page + 1) })"
      >
        Next
      </button>
    </div>
  </div>
</template>
