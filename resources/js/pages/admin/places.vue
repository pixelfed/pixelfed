<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import PlaceReviewPanel from '@/components/admin/PlaceReviewPanel.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useAcceptPlaceSuggestion, useAdminPlaces, useDismissPlaceSuggestion } from '@/composables/useAdminPlaces'
import { getErrorMessage } from '@/lib/http'
import type { AdminPlace, AdminPlaceSuggestion, AdminPlaceTab } from '@/types/admin'
import { compactNumber } from '@/utils/admin'
import { primaryButton, secondaryButton, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'
import { placeArea } from '@/utils/places'
const { t } = useI18n()

const TABS = computed<{ key: AdminPlaceTab; label: string; count?: 'review' | 'suggestions' | 'community' }[]>(() => [
  { key: 'review', label: t('webui.admin.places.tab_review'), count: 'review' },
  { key: 'suggestions', label: t('webui.admin.places.tab_suggestions'), count: 'suggestions' },
  { key: 'community', label: t('webui.admin.places.tab_community'), count: 'community' },
  { key: 'official', label: t('webui.admin.places.tab_official') },
  { key: 'all', label: t('webui.admin.places.tab_all') },
])

const EMPTY = computed<Record<AdminPlaceTab, { title: string; text: string }>>(() => ({
  review: { title: t('webui.admin.places.empty_review_title'), text: t('webui.admin.places.empty_review_text') },
  suggestions: {
    title: t('webui.admin.places.empty_suggestions_title'),
    text: t('webui.admin.places.empty_suggestions_text'),
  },
  community: {
    title: t('webui.admin.places.empty_community_title'),
    text: t('webui.admin.places.empty_community_text'),
  },
  official: { title: t('webui.admin.places.empty_title'), text: t('webui.admin.places.empty_text') },
  all: { title: t('webui.admin.places.empty_title'), text: t('webui.admin.places.empty_text') },
}))

const route = useRoute()
const router = useRouter()
const { can } = useAdminSession()

const tab = computed<AdminPlaceTab>(() => {
  const value = route.query.tab
  return typeof value === 'string' && TABS.value.some((t) => t.key === value) ? (value as AdminPlaceTab) : 'review'
})
const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''))
const page = computed(() => Math.max(1, Number(route.query.page) || 1))
const selected = computed(() => (typeof route.query.place === 'string' ? route.query.place : null))

const list = useAdminPlaces(tab, q, page)
const accept = useAcceptPlaceSuggestion()
const dismiss = useDismissPlaceSuggestion()

const search = ref(q.value)
const notice = ref('')
const busy = ref<string[]>([])
let searchTimer: ReturnType<typeof setTimeout> | undefined
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const canAct = computed(() => can('places'))
const counts = computed(() => list.data.value?.counts ?? null)
const meta = computed(() => list.data.value?.meta ?? null)
const isSuggestions = computed(() => tab.value === 'suggestions')
const places = computed(() => (isSuggestions.value ? [] : ((list.data.value?.data ?? []) as AdminPlace[])))
const suggestions = computed(() =>
  isSuggestions.value ? ((list.data.value?.data ?? []) as AdminPlaceSuggestion[]) : [],
)
const empty = computed(() => (isSuggestions.value ? suggestions.value.length === 0 : places.value.length === 0))

function setQuery(patch: Record<string, string | null>) {
  const query: Record<string, string> = {}
  for (const [key, value] of Object.entries({ ...route.query, ...patch })) {
    if (typeof value === 'string' && value !== '') {
      query[key] = value
    }
  }
  router.replace({ query })
}

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function pickTab(key: AdminPlaceTab) {
  search.value = ''
  setQuery({ tab: key === 'review' ? null : key, q: null, page: null, place: null })
}

function done(message: string, next: string | null) {
  showNotice(message)
  setQuery({ place: next })
}

function change(item: AdminPlaceSuggestion): string[] {
  const lines: string[] = []
  if (item.name && item.name !== item.place?.name) {
    lines.push(t('webui.admin.places.change_name', { name: item.name }))
  }
  if (item.country_code) {
    lines.push(t('webui.admin.places.change_area', { area: [item.state, item.country].filter(Boolean).join(', ') }))
  }
  return lines
}

function settle(item: AdminPlaceSuggestion, action: 'accept' | 'dismiss') {
  if (busy.value.includes(item.id)) {
    return
  }
  busy.value = [...busy.value, item.id]
  const name = item.place?.name ?? t('webui.admin.places.place_fallback')
  const options = {
    onSuccess: () =>
      showNotice(
        action === 'accept'
          ? t('webui.admin.places.notice_accepted', { name })
          : t('webui.admin.places.notice_dismissed', { name }),
      ),
    onError: (error: unknown) => showNotice(getErrorMessage(error, t('webui.admin.places.settle_failed'))),
    onSettled: () => {
      busy.value = busy.value.filter((id) => id !== item.id)
    },
  }
  if (action === 'accept') {
    accept.mutate(item.id, options)
  } else {
    dismiss.mutate(item.id, options)
  }
}

watch(search, (value) => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => setQuery({ q: value.trim() || null, page: null }), 300)
})

watch(q, (value) => {
  if (value !== search.value.trim()) {
    search.value = value
  }
})

onBeforeUnmount(() => {
  clearTimeout(searchTimer)
  clearTimeout(noticeTimer)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-col gap-2">
      <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
        {{ t('webui.admin.places.title') }}
      </h1>
      <p class="text-body-lg text-ink-soft">{{ t('webui.admin.places.subtitle') }}</p>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
      <div role="group" :aria-label="t('webui.admin.places.show_label')" class="flex flex-1 flex-wrap gap-1.5">
        <button
          v-for="t in TABS"
          :key="t.key"
          type="button"
          :aria-pressed="tab === t.key"
          class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-small font-semibold"
          :class="tab === t.key ? 'bg-ink text-bg' : 'border border-edge text-ink-soft hover:bg-tile'"
          @click="pickTab(t.key)"
        >
          {{ t.label }}
          <span v-if="t.count && counts" class="opacity-60">{{ formatCount(counts[t.count]) }}</span>
        </button>
      </div>
      <label
        v-if="!isSuggestions"
        class="flex h-11 w-full items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink sm:w-[300px]"
      >
        <AppIcon name="search-outline" :size="18" />
        <span class="sr-only">{{ t('webui.admin.places.search_label') }}</span>
        <input
          v-model="search"
          type="text"
          autocomplete="off"
          spellcheck="false"
          :placeholder="t('webui.admin.places.search_placeholder')"
          class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
        />
      </label>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="list.isError.value && empty" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.places.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div
      v-else
      class="grid items-start gap-6"
      :class="selected && !isSuggestions ? 'lg:grid-cols-[minmax(0,1fr)_420px]' : ''"
    >
      <div class="relative min-w-0" :aria-busy="list.isFetching.value">
        <div v-if="list.isPending.value" class="flex flex-col gap-1 pt-2" aria-busy="true">
          <div v-for="n in 8" :key="n" class="h-[60px] rounded-[16px] bg-tile" />
        </div>

        <div v-else-if="empty" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
          <span class="font-display text-title">{{ q ? t('webui.admin.places.empty_title') : EMPTY[tab].title }}</span>
          <span class="text-body text-mute">{{ q ? t('webui.admin.places.empty_text') : EMPTY[tab].text }}</span>
        </div>

        <ul v-else-if="isSuggestions" class="flex flex-col gap-3" data-place-suggestions>
          <li
            v-for="item in suggestions"
            :key="item.id"
            class="flex flex-col gap-3 rounded-[28px] bg-tile px-6 py-5 sm:flex-row sm:items-center"
          >
            <div class="flex min-w-0 flex-1 flex-col gap-1.5">
              <span class="flex flex-wrap items-baseline gap-x-2">
                <RouterLink
                  v-if="item.place"
                  :to="{ query: { tab: 'all', place: item.place.id } }"
                  class="font-semibold"
                >
                  {{ item.place.name }}
                </RouterLink>
                <span v-else class="font-semibold">{{ t('webui.admin.places.removed_place') }}</span>
                <span v-if="item.place && placeArea(item.place)" class="text-small text-mute">
                  {{ placeArea(item.place) }}
                </span>
              </span>
              <ul v-if="change(item).length" class="flex flex-col text-body">
                <li v-for="line in change(item)" :key="line" class="flex items-center gap-2">
                  <AppIcon name="create-outline" :size="16" class="shrink-0 text-mute" />
                  {{ line }}
                </li>
              </ul>
              <p v-if="item.note" class="text-body text-ink-soft">
                {{ t('webui.admin.places.quote_note', { note: item.note }) }}
              </p>
              <span class="flex items-center gap-2 text-caption text-mute">
                <Avatar v-if="item.by" :src="item.by.avatar" :name="item.by.acct" :size="20" />
                {{ item.by ? `@${item.by.acct}` : t('webui.admin.places.deleted_account') }}
                <template v-if="item.created_at">· {{ timeAgo(item.created_at) }}</template>
              </span>
            </div>
            <div v-if="canAct" class="flex shrink-0 gap-2">
              <button
                type="button"
                :class="secondaryButton"
                :disabled="busy.includes(item.id)"
                @click="settle(item, 'dismiss')"
              >
                {{ t('webui.common.dismiss') }}
              </button>
              <button
                v-if="change(item).length"
                type="button"
                :class="primaryButton"
                :disabled="busy.includes(item.id) || !item.place"
                @click="settle(item, 'accept')"
              >
                {{ t('webui.admin.places.accept') }}
              </button>
            </div>
          </li>
        </ul>

        <div v-else class="overflow-x-auto">
          <table class="w-full min-w-[640px] border-collapse text-[14px]" data-place-table>
            <thead>
              <tr class="text-left text-caption font-semibold text-mute">
                <th class="border-b border-line px-2 py-3">{{ t('webui.admin.places.column_place') }}</th>
                <th class="border-b border-line px-2 py-3">
                  {{
                    tab === 'review' ? t('webui.admin.places.column_added_by') : t('webui.admin.places.column_source')
                  }}
                </th>
                <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.common.posts') }}</th>
                <th v-if="tab === 'review'" class="border-b border-line px-2 py-3">
                  {{ t('webui.admin.places.column_looks_like') }}
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="item in places"
                :key="item.id"
                class="cursor-pointer"
                :class="selected === item.id ? 'bg-tile' : 'hover:bg-tile/60'"
                @click="setQuery({ place: selected === item.id ? null : item.id })"
              >
                <td class="border-b border-line px-2 py-2.5">
                  <button
                    type="button"
                    class="flex flex-col text-left leading-tight"
                    :aria-expanded="selected === item.id"
                    @click.stop="setQuery({ place: selected === item.id ? null : item.id })"
                  >
                    <span class="flex items-center gap-2 font-semibold">
                      {{ item.name }}
                      <span
                        v-if="item.approximate"
                        class="rounded-full border border-edge px-2 py-0.5 text-[11px] leading-4 font-semibold text-mute"
                      >
                        {{ t('webui.admin.places.approximate') }}
                      </span>
                    </span>
                    <span class="text-caption text-mute">{{ placeArea(item) || t('webui.admin.places.no_area') }}</span>
                  </button>
                </td>
                <td class="border-b border-line px-2 py-2.5">
                  <span v-if="tab === 'review' && item.created_by" class="flex items-center gap-2">
                    <Avatar :src="item.created_by.avatar" :name="item.created_by.acct" :size="24" />
                    <span class="flex flex-col leading-tight">
                      <span class="truncate">@{{ item.created_by.acct }}</span>
                      <span v-if="item.created_at" class="text-caption text-mute">{{ timeAgo(item.created_at) }}</span>
                    </span>
                  </span>
                  <span v-else class="text-ink-soft">
                    {{
                      item.source === 'community'
                        ? t('webui.admin.places.tab_community')
                        : t('webui.admin.places.tab_official')
                    }}
                    <template v-if="item.status === 'pending'">{{ t('webui.admin.places.source_waiting') }}</template>
                  </span>
                </td>
                <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                  {{ compactNumber(item.posts) }}
                </td>
                <td v-if="tab === 'review'" class="border-b border-line px-2 py-2.5">
                  <span v-if="item.looks_like" class="flex flex-col leading-tight">
                    <span class="font-semibold">{{ item.looks_like.name }}</span>
                    <span class="text-caption text-mute">{{ placeArea(item.looks_like) }}</span>
                  </span>
                  <span v-else class="text-mute">{{ t('webui.admin.places.no_match') }}</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <PlaceReviewPanel
        v-if="selected && !isSuggestions"
        :id="selected"
        :can-act="canAct"
        @close="setQuery({ place: null })"
        @done="done"
      />
    </div>

    <div v-if="page > 1 || meta?.has_more" class="flex flex-wrap items-center gap-2.5">
      <span class="flex-1 text-small text-mute">{{ t('webui.admin.places.page', { page: formatCount(page) }) }}</span>
      <button
        type="button"
        :class="secondaryButton"
        :disabled="page <= 1"
        @click="setQuery({ page: page > 2 ? String(page - 1) : null, place: null })"
      >
        {{ t('webui.common.previous') }}
      </button>
      <button
        type="button"
        :class="secondaryButton"
        :disabled="!meta?.has_more"
        @click="setQuery({ page: String(page + 1), place: null })"
      >
        {{ t('webui.common.next') }}
      </button>
    </div>
  </div>
</template>
