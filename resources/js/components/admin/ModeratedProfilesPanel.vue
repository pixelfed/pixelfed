<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import ModeratedProfileModal from '@/components/admin/ModeratedProfileModal.vue'
import { useModeratedProfiles } from '@/composables/useAdminFederation'
import { exportModeratedProfiles } from '@/api/admin'
import { getErrorMessage } from '@/lib/http'
import type { ModeratedFilter, ModeratedProfile } from '@/types/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatCount, formatDate } from '@/utils/format'
import { saveText } from '@/utils/download'

const FILTERS: { key: ModeratedFilter; label: string }[] = [
  { key: 'all', label: 'All' },
  { key: 'blocked', label: 'Blocked' },
  { key: 'sensitive', label: 'Sensitive' },
  { key: 'unlisted', label: 'Hidden from feeds' },
]

const props = withDefaults(
  defineProps<{
    domain?: string
    compact?: boolean
  }>(),
  {
    domain: '',
    compact: false,
  },
)

const filter = ref<ModeratedFilter>('all')
const search = ref('')
const q = ref('')
const page = ref(1)
const editing = ref<ModeratedProfile | null>(null)
const adding = ref(false)
const notice = ref('')
const exporting = ref(false)
let searchTimer: ReturnType<typeof setTimeout> | undefined
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const list = useModeratedProfiles(filter, q, () => props.domain, page)

const rows = computed(() => list.data.value?.data ?? [])
const counts = computed(() => list.data.value?.counts ?? null)
const meta = computed(() => list.data.value?.meta ?? null)
const hasAny = computed(() => (counts.value?.all ?? 0) > 0)

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function rulesOf(profile: ModeratedProfile): string[] {
  return [
    profile.blocked ? 'Blocked' : '',
    profile.sensitive_profile ? 'Sensitive profile' : profile.sensitive ? 'Sensitive' : '',
    profile.unlisted ? 'Hidden from feeds' : '',
  ].filter(Boolean)
}

function pick(key: ModeratedFilter) {
  filter.value = key
  page.value = 1
}

async function download() {
  if (exporting.value) {
    return
  }
  exporting.value = true
  try {
    const data = await exportModeratedProfiles()
    saveText(JSON.stringify(data, null, 2), 'pixelfed-moderated-profiles.json')
  } catch (failure) {
    showNotice(getErrorMessage(failure, 'The export could not be made.'))
  } finally {
    exporting.value = false
  }
}

function saved(_profile: ModeratedProfile, message: string) {
  editing.value = null
  adding.value = false
  showNotice(message)
}

function removed(profile: ModeratedProfile) {
  editing.value = null
  showNotice(`Rules for @${profile.acct ?? 'profile'} are removed.`)
}

watch(search, (value) => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    q.value = value.trim()
    page.value = 1
  }, 300)
})

onBeforeUnmount(() => {
  clearTimeout(searchTimer)
  clearTimeout(noticeTimer)
})
</script>

<template>
  <section :aria-labelledby="compact ? 'moderated-heading' : undefined" class="flex min-w-0 flex-col gap-3.5">
    <div v-if="compact" class="flex flex-wrap items-center gap-2.5">
      <h2 id="moderated-heading" class="flex-1 text-title">Profile rules</h2>
      <button type="button" :class="secondaryButton" @click="adding = true">Add profile rules</button>
    </div>
    <p v-if="compact" class="-mt-2 text-small text-mute">
      Rules for single people on {{ domain }}. They keep working if their profile is fetched again.
    </p>

    <div v-if="!compact" class="flex flex-wrap items-center gap-2.5">
      <label
        class="flex h-11 w-full items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink sm:w-[260px]"
      >
        <AppIcon name="search-outline" :size="18" />
        <span class="sr-only">Search profile rules</span>
        <input
          v-model="search"
          type="text"
          autocomplete="off"
          spellcheck="false"
          placeholder="Find a profile or note"
          class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
        />
      </label>
      <div role="group" aria-label="Filter profile rules" class="flex flex-1 flex-wrap gap-1.5">
        <button
          v-for="f in FILTERS"
          :key="f.key"
          type="button"
          :aria-pressed="filter === f.key"
          class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-small font-semibold whitespace-nowrap"
          :class="filter === f.key ? 'bg-primary text-on-primary' : 'border border-edge text-ink-soft hover:bg-tile'"
          @click="pick(f.key)"
        >
          {{ f.label }}
          <span v-if="counts" class="tabular-nums opacity-70">{{ formatCount(counts[f.key]) }}</span>
        </button>
      </div>
      <button type="button" :class="textButton" :disabled="!hasAny || exporting" @click="download">
        {{ exporting ? 'Exporting' : 'Export' }}
      </button>
      <button type="button" :class="secondaryButton" @click="adding = true">Add profile rules</button>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="list.isError.value && !rows.length" class="rounded-[28px] bg-tile p-8">
      <p class="text-body-lg font-semibold">Profile rules could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
    </div>
    <div v-else-if="list.isPending.value" class="flex flex-col gap-1" aria-busy="true">
      <div v-for="n in compact ? 3 : 6" :key="n" class="h-[64px] rounded-[16px] bg-tile" />
    </div>
    <div v-else-if="!rows.length" class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-10 text-center">
      <span class="font-display text-title">No profile rules</span>
      <span class="text-body text-mute">
        {{
          q || filter !== 'all'
            ? 'Nothing matches this search or filter.'
            : 'Block or limit one person on another server without touching the whole server.'
        }}
      </span>
    </div>
    <ul v-else class="m-0 flex list-none flex-col p-0" :aria-busy="list.isFetching.value">
      <li v-for="profile in rows" :key="profile.id" class="flex items-center gap-3 border-b border-line py-2.5">
        <Avatar :src="profile.avatar" :name="profile.acct ?? ''" :size="40" />
        <span class="flex min-w-0 flex-1 flex-col leading-tight">
          <span class="flex min-w-0 items-center gap-2">
            <a
              v-if="profile.url"
              :href="profile.url"
              target="_blank"
              rel="noopener noreferrer"
              class="truncate font-semibold"
            >
              @{{ profile.acct ?? profile.domain }}
            </a>
            <span v-else class="truncate font-semibold">@{{ profile.acct ?? profile.domain }}</span>
            <span v-if="profile.removed" class="shrink-0 text-caption text-mute">Removed here</span>
          </span>
          <span class="truncate text-caption text-mute">
            <span class="sm:hidden">{{ rulesOf(profile).join(', ') }} ·</span>
            {{ profile.note || `Added ${formatDate(profile.created_at)}` }}
          </span>
        </span>
        <span class="hidden flex-wrap justify-end gap-1 sm:flex">
          <span
            v-for="label in rulesOf(profile)"
            :key="label"
            class="inline-flex h-7 items-center rounded-full bg-tile px-2.5 text-caption font-semibold"
          >
            {{ label }}
          </span>
        </span>
        <button
          type="button"
          :class="textButton"
          class="px-1"
          :aria-label="`Edit rules for @${profile.acct ?? profile.domain}`"
          @click="editing = profile"
        >
          Edit
        </button>
      </li>
    </ul>

    <div v-if="page > 1 || meta?.has_more" class="flex flex-wrap items-center gap-2.5">
      <span class="flex-1 text-small text-mute">Page {{ formatCount(page) }}</span>
      <button type="button" :class="secondaryButton" :disabled="page <= 1" @click="page--">Previous</button>
      <button type="button" :class="secondaryButton" :disabled="!meta?.has_more" @click="page++">Next</button>
    </div>

    <ModeratedProfileModal
      v-if="adding || editing"
      :profile="editing"
      :domain="domain"
      @saved="saved"
      @removed="removed"
      @close="((adding = false), (editing = null))"
    />
  </section>
</template>
