<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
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

const { t } = useI18n()
const FILTERS = computed<{ key: ModeratedFilter; label: string }[]>(() => [
  { key: 'all', label: t('webui.common.all') },
  { key: 'blocked', label: t('webui.common.blocked') },
  { key: 'sensitive', label: t('webui.common.sensitive') },
  { key: 'unlisted', label: t('webui.admin.moderated_profiles_panel.hidden_from_feeds') },
])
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
    profile.blocked ? t('webui.common.blocked') : '',
    profile.sensitive_profile
      ? t('webui.admin.moderated_profiles_panel.sensitive_profile')
      : profile.sensitive
        ? t('webui.common.sensitive')
        : '',
    profile.unlisted ? t('webui.admin.moderated_profiles_panel.hidden_from_feeds') : '',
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
    showNotice(getErrorMessage(failure, t('webui.admin.moderated_profiles_panel.export_failed')))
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
  showNotice(
    t('webui.admin.moderated_profiles_panel.removed_notice', {
      name: profile.acct ?? t('webui.admin.moderated_profiles_panel.fallback_name'),
    }),
  )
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
      <h2 id="moderated-heading" class="flex-1 text-title">{{ t('webui.admin.moderated_profiles_panel.title') }}</h2>
      <button type="button" :class="secondaryButton" @click="adding = true">
        {{ t('webui.admin.moderated_profiles_panel.add') }}
      </button>
    </div>
    <p v-if="compact" class="-mt-2 text-small text-mute">
      {{ t('webui.admin.moderated_profiles_panel.intro', { domain }) }}
    </p>

    <div v-if="!compact" class="flex flex-wrap items-center gap-2.5">
      <label
        class="flex h-11 w-full items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink sm:w-[260px]"
      >
        <AppIcon name="search-outline" :size="18" />
        <span class="sr-only">{{ t('webui.admin.moderated_profiles_panel.search_label') }}</span>
        <input
          v-model="search"
          type="text"
          autocomplete="off"
          spellcheck="false"
          :placeholder="t('webui.admin.moderated_profiles_panel.search_placeholder')"
          class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
        />
      </label>
      <div
        role="group"
        :aria-label="t('webui.admin.moderated_profiles_panel.filter_label')"
        class="flex flex-1 flex-wrap gap-1.5"
      >
        <button
          v-for="f in FILTERS"
          :key="f.key"
          type="button"
          :aria-pressed="filter === f.key"
          class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-small font-semibold whitespace-nowrap"
          :class="filter === f.key ? 'bg-ink text-bg' : 'border border-edge text-ink-soft hover:bg-tile'"
          @click="pick(f.key)"
        >
          {{ f.label }}
          <span v-if="counts" class="tabular-nums opacity-70">{{ formatCount(counts[f.key]) }}</span>
        </button>
      </div>
      <button type="button" :class="textButton" :disabled="!hasAny || exporting" @click="download">
        {{
          exporting
            ? t('webui.admin.moderated_profiles_panel.exporting')
            : t('webui.admin.moderated_profiles_panel.export')
        }}
      </button>
      <button type="button" :class="secondaryButton" @click="adding = true">
        {{ t('webui.admin.moderated_profiles_panel.add') }}
      </button>
    </div>
    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="list.isError.value && !rows.length" class="rounded-[28px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.moderated_profiles_panel.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>
    <div v-else-if="list.isPending.value" class="flex flex-col gap-1" aria-busy="true">
      <div v-for="n in compact ? 3 : 6" :key="n" class="h-[64px] rounded-[16px] bg-tile" />
    </div>
    <div v-else-if="!rows.length" class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-10 text-center">
      <span class="font-display text-title">{{ t('webui.admin.moderated_profiles_panel.empty_title') }}</span>
      <span class="text-body text-mute">
        {{
          q || filter !== 'all'
            ? t('webui.admin.moderated_profiles_panel.empty_filtered')
            : t('webui.admin.moderated_profiles_panel.empty_hint')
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
            <span v-if="profile.removed" class="shrink-0 text-caption text-mute">
              {{ t('webui.admin.moderated_profiles_panel.removed_here') }}
            </span>
          </span>
          <span class="truncate text-caption text-mute">
            <span class="sm:hidden">{{ rulesOf(profile).join(', ') }} ·</span>
            {{
              profile.note || t('webui.admin.moderated_profiles_panel.added', { date: formatDate(profile.created_at) })
            }}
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
          :aria-label="t('webui.admin.moderated_profiles_panel.edit_label', { name: profile.acct ?? profile.domain })"
          @click="editing = profile"
        >
          {{ t('webui.common.edit') }}
        </button>
      </li>
    </ul>

    <div v-if="page > 1 || meta?.has_more" class="flex flex-wrap items-center gap-2.5">
      <span class="flex-1 text-small text-mute">
        {{ t('webui.admin.moderated_profiles_panel.page', { page: formatCount(page) }) }}
      </span>
      <button type="button" :class="secondaryButton" :disabled="page <= 1" @click="page--">
        {{ t('webui.common.previous') }}
      </button>
      <button type="button" :class="secondaryButton" :disabled="!meta?.has_more" @click="page++">
        {{ t('webui.common.next') }}
      </button>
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
