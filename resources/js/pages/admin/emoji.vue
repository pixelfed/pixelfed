<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import EmojiCopyModal from '@/components/admin/EmojiCopyModal.vue'
import EmojiStorageSheet from '@/components/admin/EmojiStorageSheet.vue'
import EmojiUploadModal from '@/components/admin/EmojiUploadModal.vue'
import {
  useBrowseRemoteEmoji,
  useCopyEmoji,
  useDeleteEmoji,
  useEmoji,
  useEmojiSettings,
  useUpdateEmoji,
} from '@/composables/useAdminContent'
import { appConfig } from '@/lib/config'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { AdminEmoji, EmojiFilter, RemoteEmojiList } from '@/types/admin'
import { compactNumber } from '@/utils/admin'
import { emojiBytes } from '@/utils/emoji'
import { inputClass, primaryButton, secondaryButton, textButton } from '@/utils/form'
import { formatCount } from '@/utils/format'
const { t } = useI18n()

const route = useRoute()
const router = useRouter()

const filter = computed<EmojiFilter>(() => {
  const value = route.query.filter
  return value === 'hidden' || value === 'remote' ? value : 'all'
})
const category = computed(() => (typeof route.query.category === 'string' ? route.query.category : null))
const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''))
const page = computed(() => Math.max(1, Number(route.query.page) || 1))

const list = useEmoji(filter, category, q, page)
const update = useUpdateEmoji()
const remove = useDeleteEmoji()
const copy = useCopyEmoji()
const browse = useBrowseRemoteEmoji()
const settings = useEmojiSettings()

const search = ref(q.value)
const domain = ref('')
const browseError = ref('')
const remoteList = ref<RemoteEmojiList | null>(null)
const uploading = ref(false)
const storageOpen = ref(false)
const deleting = ref(false)
const deleteError = ref('')
const notice = ref('')
const form = ref({ shortcode: '', category: '', enabled: true })
const formErrors = ref<Record<string, string>>({})
const formError = ref('')
const asideEl = ref<HTMLElement | null>(null)
let searchTimer: ReturnType<typeof setTimeout> | undefined
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const items = computed<AdminEmoji[]>(() => list.data.value?.data ?? [])
const data = computed(() => list.data.value ?? null)
const stats = computed(() => data.value?.stats ?? null)
const categories = computed(() => data.value?.categories ?? [])
const meta = computed(() => data.value?.meta ?? null)
const enabled = computed(() => data.value?.settings.enabled ?? true)
const requestedId = computed(() => (typeof route.query.id === 'string' ? route.query.id : null))
const selected = computed(
  () =>
    items.value.find((item) => item.id === requestedId.value) ?? (requestedId.value ? null : items.value[0]) ?? null,
)

const dirty = computed(() => {
  const s = selected.value
  if (!s) {
    return false
  }
  return (
    form.value.shortcode.trim().replace(/:/g, '') !== s.shortcode ||
    form.value.category.trim() !== (s.category?.name ?? '') ||
    form.value.enabled !== s.enabled
  )
})

const chips = computed(() => [
  {
    key: 'all',
    label: t('webui.common.all'),
    active: filter.value === 'all' && !category.value,
    patch: { filter: null, category: null },
  },
  ...categories.value.map((item) => ({
    key: `c${item.id}`,
    label: item.name,
    active: category.value === item.id,
    patch: { filter: null, category: item.id },
  })),
  {
    key: 'hidden',
    label: t('webui.common.turned_off'),
    active: filter.value === 'hidden',
    patch: { filter: 'hidden', category: null },
  },
  {
    key: 'remote',
    label: t('webui.admin.emoji.chip_remote'),
    active: filter.value === 'remote',
    patch: { filter: 'remote', category: null },
  },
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

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function select(item: AdminEmoji) {
  setQuery({ id: item.id })
  if (window.matchMedia('(max-width: 1023px)').matches) {
    nextTick(() => asideEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' }))
  }
}

const fileLine = computed(() => {
  const file = selected.value?.file
  if (!file) {
    return null
  }
  const parts = [
    file.size ? emojiBytes(file.size) : null,
    file.width && file.height ? `${file.width} × ${file.height}` : null,
    file.type === 'JPG' ? 'JPEG' : file.type === 'WEBP' ? 'WebP' : file.type,
  ]
  return {
    where: file.cloud ? t('webui.admin.emoji.where_cloud') : t('webui.admin.emoji.where_local'),
    details: parts.filter(Boolean).join(' · '),
    shrunk: file.original_size ? t('webui.admin.emoji.shrunk_from', { size: emojiBytes(file.original_size) }) : null,
    shared: file.shared_with.map((name) => `:${name}:`).join(', '),
  }
})

function subLine(item: AdminEmoji): string {
  if (!item.local) {
    return item.domain ?? t('webui.admin.emoji.sub_other_server')
  }
  if (!item.enabled) {
    return t('webui.common.turned_off')
  }
  return item.category?.name ?? t('webui.admin.emoji.no_category')
}

function save() {
  const s = selected.value
  if (!s || !dirty.value || update.isPending.value) {
    return
  }
  formErrors.value = {}
  formError.value = ''
  const input: { shortcode?: string; category?: string | null; enabled?: boolean } = { enabled: form.value.enabled }
  if (s.local) {
    input.shortcode = form.value.shortcode.trim()
    input.category = form.value.category.trim() || null
  }
  update.mutate(
    { id: s.id, input },
    {
      onSuccess: (emoji) => showNotice(t('webui.admin.emoji.notice_saved', { emoji: `:${emoji.shortcode}:` })),
      onError: (error) => {
        const fields = getValidationErrors(error)
        formErrors.value = Object.fromEntries(Object.entries(fields).map(([key, value]) => [key, value[0] ?? '']))
        if (!Object.keys(formErrors.value).length) {
          formError.value = getErrorMessage(error, t('webui.admin.emoji.save_failed'))
        }
      },
    },
  )
}

function quickToggle() {
  const s = selected.value
  if (!s) {
    return
  }
  form.value.enabled = !form.value.enabled
  if (!s.local) {
    save()
  }
}

function confirmDelete() {
  const s = selected.value
  if (!s) {
    return
  }
  deleteError.value = ''
  const index = items.value.findIndex((item) => item.id === s.id)
  const next = items.value[index + 1]?.id ?? items.value[index - 1]?.id ?? null
  remove.mutate(s.id, {
    onSuccess: () => {
      deleting.value = false
      showNotice(t('webui.admin.emoji.notice_deleted', { emoji: `:${s.shortcode}:` }))
      setQuery({ id: next })
    },
    onError: (error) => {
      deleteError.value = getErrorMessage(error, t('webui.admin.emoji.delete_failed'))
    },
  })
}

function copyHere() {
  const s = selected.value
  if (!s || copy.isPending.value) {
    return
  }
  formError.value = ''
  formErrors.value = {}
  const name = form.value.shortcode.trim().replace(/:/g, '')
  copy.mutate(
    { id: s.id, shortcode: name !== s.shortcode ? name : undefined },
    {
      onSuccess: (emoji) =>
        showNotice(t('webui.admin.emoji.notice_copied', { emoji: `:${emoji.shortcode}:`, domain: appConfig.domain })),
      onError: (error) => {
        const fields = getValidationErrors(error)
        formErrors.value = Object.fromEntries(Object.entries(fields).map(([key, value]) => [key, value[0] ?? '']))
        formError.value = Object.keys(formErrors.value).length
          ? ''
          : getErrorMessage(error, t('webui.admin.emoji.copy_failed'))
      },
    },
  )
}

function findRemote() {
  const value = domain.value.trim()
  if (!value || browse.isPending.value) {
    return
  }
  browseError.value = ''
  browse.mutate(value, {
    onSuccess: (result) => {
      remoteList.value = result
    },
    onError: (error) => {
      browseError.value = getErrorMessage(error, t('webui.admin.emoji.browse_failed'))
    },
  })
}

function onUploaded(emoji: AdminEmoji) {
  uploading.value = false
  showNotice(t('webui.admin.emoji.notice_uploaded', { emoji: `:${emoji.shortcode}:` }))
  setQuery({ filter: null, category: null, q: null, page: null, id: emoji.id })
}

function onImported(added: number, skipped: number) {
  if (!skipped) {
    remoteList.value = null
  }
  showNotice(t('webui.admin.emoji.notice_imported', { count: formatCount(added), domain: domainLabel.value }))
}

const domainLabel = computed(() => remoteList.value?.domain ?? t('webui.admin.emoji.other_server_fallback'))

function turnOn(value: boolean) {
  settings.mutate(value, {
    onSuccess: () => showNotice(value ? t('webui.admin.emoji.notice_on') : t('webui.admin.emoji.notice_off')),
    onError: (error) => showNotice(getErrorMessage(error, t('webui.admin.emoji.toggle_failed'))),
  })
}

watch(
  selected,
  (value) => {
    form.value = {
      shortcode: value?.shortcode ?? '',
      category: value?.category?.name ?? '',
      enabled: value?.enabled ?? true,
    }
    formErrors.value = {}
    formError.value = ''
  },
  { immediate: true },
)

watch(search, (value) => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => setQuery({ q: value.trim() || null, page: null, id: null }), 300)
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
    <div class="flex flex-wrap items-end gap-x-6 gap-y-3">
      <div class="flex min-w-[min(100%,420px)] flex-1 flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          {{ t('webui.admin.emoji.title') }}
        </h1>
        <p class="text-body-lg text-ink-soft">{{ t('webui.admin.emoji.subtitle') }}</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <button type="button" :class="secondaryButton" :disabled="!data" @click="storageOpen = true">
          <AppIcon name="settings-outline" :size="18" class="mr-2" />
          {{ t('webui.admin.emoji.storage_limits') }}
        </button>
        <button type="button" :class="primaryButton" :disabled="!data" @click="uploading = true">
          {{ t('webui.admin.emoji.upload') }}
        </button>
      </div>
    </div>

    <div
      v-if="data && !enabled"
      class="flex flex-wrap items-center gap-x-5 gap-y-3 rounded-[28px] bg-tile px-[22px] py-5"
      role="status"
    >
      <span class="flex min-w-[min(100%,320px)] flex-1 flex-col gap-0.5">
        <span class="font-semibold">{{ t('webui.admin.emoji.off_title') }}</span>
        <span class="text-body text-ink-soft">
          {{ t('webui.admin.emoji.off_body', { example: ':shortcode:' }) }}
        </span>
      </span>
      <button
        v-if="data.settings.can_toggle"
        type="button"
        :class="primaryButton"
        :disabled="settings.isPending.value"
        @click="turnOn(true)"
      >
        {{ t('webui.admin.emoji.turn_on') }}
      </button>
      <span v-else class="text-small text-mute">{{ t('webui.admin.emoji.admin_only') }}</span>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4" :aria-busy="!stats">
      <template v-if="stats">
        <section aria-labelledby="emoji-local" class="flex flex-col gap-1.5 rounded-[32px] bg-ink p-[26px] text-bg">
          <h2 id="emoji-local" class="text-small font-semibold opacity-75">
            {{ t('webui.admin.emoji.on_domain', { domain: appConfig.domain }) }}
          </h2>
          <span class="font-display text-[40px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
            {{ compactNumber(stats.local) }}
          </span>
          <span class="text-small opacity-75">
            {{
              stats.hidden
                ? t('webui.admin.emoji.stats_off', { count: formatCount(stats.hidden) })
                : t('webui.admin.emoji.stats_all_on')
            }}
          </span>
        </section>
        <button
          type="button"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] text-left hover:bg-screen"
          :aria-pressed="filter === 'remote'"
          @click="setQuery({ filter: filter === 'remote' ? null : 'remote', category: null, page: null, id: null })"
        >
          <span class="text-label text-mute">{{ t('webui.admin.emoji.seen_remote') }}</span>
          <span class="font-display text-[40px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
            {{ compactNumber(stats.remote) }}
          </span>
          <span class="text-body text-ink-soft">
            {{
              stats.servers
                ? t('webui.admin.emoji.seen_from', { count: formatCount(stats.servers) }, stats.servers)
                : t('webui.admin.emoji.seen_none')
            }}
          </span>
        </button>
        <section
          aria-labelledby="emoji-import"
          class="flex flex-col gap-3 rounded-[28px] bg-tile p-[22px] sm:col-span-2"
        >
          <h2 id="emoji-import" class="text-title">{{ t('webui.admin.emoji.import_title') }}</h2>
          <form class="flex flex-wrap gap-2" @submit.prevent="findRemote">
            <label class="sr-only" for="emoji-domain">{{ t('webui.admin.emoji.domain_label') }}</label>
            <input
              id="emoji-domain"
              v-model="domain"
              type="text"
              autocomplete="off"
              spellcheck="false"
              placeholder="mastodon.social"
              :class="inputClass"
              class="min-w-[200px] flex-1 rounded-full bg-surface px-[18px]"
            />
            <button type="submit" :class="primaryButton" :disabled="!domain.trim() || browse.isPending.value">
              {{ browse.isPending.value ? t('webui.admin.emoji.looking') : t('webui.admin.emoji.find_emoji') }}
            </button>
          </form>
          <p v-if="browseError" class="text-small text-like" role="alert">{{ browseError }}</p>
          <p v-else class="text-small text-mute">{{ t('webui.admin.emoji.import_hint') }}</p>
        </section>
      </template>
      <template v-else>
        <div v-for="n in 2" :key="n" class="h-[150px] rounded-[28px] bg-tile" />
        <div class="h-[150px] rounded-[28px] bg-tile sm:col-span-2" />
      </template>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
      <label
        class="flex h-11 w-full items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink sm:w-[300px]"
      >
        <AppIcon name="search-outline" :size="18" />
        <span class="sr-only">{{ t('webui.admin.emoji.search_label') }}</span>
        <input
          v-model="search"
          type="text"
          autocomplete="off"
          spellcheck="false"
          :placeholder="
            filter === 'remote'
              ? t('webui.admin.emoji.search_placeholder_remote')
              : t('webui.admin.emoji.search_placeholder')
          "
          class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
        />
      </label>
      <div role="group" :aria-label="t('webui.common.category')" class="flex flex-1 flex-wrap gap-1.5">
        <button
          v-for="chip in chips"
          :key="chip.key"
          type="button"
          :aria-pressed="chip.active"
          class="inline-flex h-9 items-center rounded-full px-3.5 text-small font-semibold"
          :class="chip.active ? 'bg-ink text-bg' : 'border border-edge text-ink-soft hover:bg-tile'"
          @click="setQuery({ ...chip.patch, page: null, id: null })"
        >
          {{ chip.label }}
        </button>
      </div>
    </div>

    <div v-if="list.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.emoji.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else class="flex flex-wrap items-start gap-5">
      <div class="flex min-w-0 flex-[2_1_560px] flex-col gap-3">
        <div
          v-if="list.isPending.value"
          class="grid grid-cols-[repeat(auto-fill,minmax(124px,1fr))] gap-2"
          aria-busy="true"
        >
          <div v-for="n in 16" :key="n" class="h-[128px] rounded-[24px] bg-tile" />
        </div>
        <div
          v-else-if="!items.length"
          class="flex flex-col items-center gap-1.5 rounded-[32px] bg-tile p-12 text-center"
        >
          <span class="font-display text-title">
            {{
              q || filter !== 'all' || category
                ? t('webui.admin.emoji.empty_filtered_title')
                : t('webui.admin.emoji.empty_title')
            }}
          </span>
          <span class="text-body text-mute">
            {{
              q || filter !== 'all' || category
                ? t('webui.admin.emoji.empty_filtered_body')
                : t('webui.admin.emoji.empty_body')
            }}
          </span>
        </div>
        <ul
          v-else
          :aria-label="t('webui.admin.emoji.list_label')"
          class="m-0 grid list-none grid-cols-[repeat(auto-fill,minmax(124px,1fr))] gap-2 p-0"
          :aria-busy="list.isFetching.value"
        >
          <li v-for="item in items" :key="item.id">
            <button
              type="button"
              class="flex w-full flex-col items-center gap-2 rounded-[24px] px-2.5 pt-[18px] pb-3.5"
              :class="[
                item.id === selected?.id
                  ? 'bg-surface shadow-[inset_0_0_0_2px_var(--color-ink)]'
                  : 'bg-tile hover:bg-screen',
                item.enabled ? '' : 'opacity-45',
              ]"
              :aria-pressed="item.id === selected?.id"
              @click="select(item)"
            >
              <img v-if="item.url" :src="item.url" alt="" loading="lazy" class="size-[52px] object-contain" />
              <span class="max-w-full truncate text-small font-semibold">:{{ item.shortcode }}:</span>
              <span class="max-w-full truncate text-caption text-mute">{{ subLine(item) }}</span>
            </button>
          </li>
        </ul>
        <div v-if="page > 1 || meta?.has_more" class="flex flex-wrap items-center gap-2.5">
          <span class="flex-1 text-small text-mute">
            {{ t('webui.admin.emoji.page', { page: formatCount(page) }) }}
          </span>
          <button
            type="button"
            :class="secondaryButton"
            :disabled="page <= 1"
            @click="setQuery({ page: page > 2 ? String(page - 1) : null, id: null })"
          >
            {{ t('webui.common.previous') }}
          </button>
          <button
            type="button"
            :class="secondaryButton"
            :disabled="!meta?.has_more"
            @click="setQuery({ page: String(page + 1), id: null })"
          >
            {{ t('webui.common.next') }}
          </button>
        </div>
      </div>

      <aside
        ref="asideEl"
        aria-labelledby="emoji-selected"
        class="flex w-full min-w-0 scroll-mt-4 flex-col gap-4 rounded-[32px] bg-tile p-6 lg:sticky lg:top-4 lg:flex-[1_1_300px]"
      >
        <template v-if="selected">
          <div class="flex h-40 items-center justify-center gap-7 rounded-[24px] bg-surface">
            <img v-if="selected.url" :src="selected.url" alt="" class="size-24 object-contain" />
            <img v-if="selected.url" :src="selected.url" alt="" class="size-6 object-contain" />
          </div>
          <div class="flex flex-col gap-0.5">
            <h2 id="emoji-selected" class="text-title break-all">:{{ selected.shortcode }}:</h2>
            <span class="text-small text-mute">
              {{
                selected.local
                  ? selected.copied_from
                    ? t('webui.admin.emoji.origin_copied', { domain: selected.copied_from })
                    : t('webui.admin.emoji.on_domain', { domain: appConfig.domain })
                  : t('webui.admin.emoji.origin_remote', { domain: selected.domain })
              }}
            </span>
          </div>
          <div v-if="fileLine" class="flex flex-col gap-1.5 rounded-[18px] bg-surface px-4 py-3.5" data-emoji-file>
            <span class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-small">
              <span
                class="size-2.5 shrink-0 rounded-full"
                :class="selected.file?.cloud ? 'bg-accent' : 'bg-ink'"
                aria-hidden="true"
              />
              <span class="font-semibold">{{ fileLine.where }}</span>
              <span v-if="fileLine.details" class="text-mute">· {{ fileLine.details }}</span>
            </span>
            <span v-if="fileLine.shrunk" class="text-small text-mute">{{ fileLine.shrunk }}</span>
            <span v-if="fileLine.shared" class="flex items-start gap-2 border-t border-line pt-2 text-small">
              <AppIcon name="copy-outline" :size="15" class="mt-0.5 shrink-0" />
              <span class="min-w-0 break-all">
                {{ t('webui.admin.emoji.same_image') }}
                <b class="font-semibold">{{ fileLine.shared }}</b>
              </span>
            </span>
          </div>
          <form class="flex flex-col gap-3.5" @submit.prevent="save">
            <FormField
              :label="t('webui.admin.emoji.shortcode_label')"
              for="emoji-edit-shortcode"
              :error="formErrors.shortcode"
            >
              <input
                id="emoji-edit-shortcode"
                v-model="form.shortcode"
                type="text"
                autocomplete="off"
                spellcheck="false"
                maxlength="62"
                :class="inputClass"
                class="bg-surface"
              />
            </FormField>
            <FormField v-if="selected.local" :label="t('webui.common.category')" for="emoji-edit-category">
              <input
                id="emoji-edit-category"
                v-model="form.category"
                type="text"
                list="emoji-categories"
                maxlength="60"
                :placeholder="t('webui.admin.emoji.no_category')"
                :class="inputClass"
                class="bg-surface"
              />
              <datalist id="emoji-categories">
                <option v-for="item in categories" :key="item.id" :value="item.name" />
              </datalist>
            </FormField>
            <div class="flex items-center gap-3">
              <span class="flex flex-1 flex-col">
                <span class="font-semibold">{{ t('webui.admin.emoji.enabled_label') }}</span>
                <span class="text-small text-mute">
                  {{ t('webui.admin.emoji.enabled_hint') }}
                </span>
              </span>
              <AdminSwitch
                :checked="form.enabled"
                :label="t('webui.admin.emoji.enabled_label')"
                :disabled="update.isPending.value"
                @toggle="quickToggle"
              />
            </div>
            <p v-if="formError" class="text-small text-like" role="alert">{{ formError }}</p>
            <div class="flex gap-2">
              <button
                v-if="selected.local"
                type="submit"
                class="h-11 flex-1 rounded-full bg-ink font-semibold text-bg disabled:opacity-40"
                :disabled="!dirty || update.isPending.value"
              >
                {{ update.isPending.value ? t('webui.common.saving') : t('webui.common.save') }}
              </button>
              <button
                v-else
                type="button"
                class="h-11 flex-1 rounded-full bg-ink font-semibold text-bg disabled:opacity-40"
                :disabled="copy.isPending.value"
                @click="copyHere"
              >
                {{ copy.isPending.value ? t('webui.admin.emoji.copying') : t('webui.admin.emoji.copy_here') }}
              </button>
              <button
                type="button"
                class="h-11 flex-1 rounded-full bg-surface font-semibold hover:bg-screen"
                @click="((deleteError = ''), (deleting = true))"
              >
                {{ t('webui.common.delete') }}
              </button>
            </div>
            <p v-if="!selected.local" class="text-small text-mute">
              {{ t('webui.admin.emoji.copy_hint') }}
            </p>
          </form>
        </template>
        <p v-else id="emoji-selected" class="p-2 text-body text-mute">{{ t('webui.admin.emoji.pick_prompt') }}</p>
      </aside>
    </div>

    <EmojiUploadModal
      v-if="uploading && data"
      :categories="categories"
      :limits="data.settings.storage"
      @close="uploading = false"
      @uploaded="onUploaded"
    />

    <EmojiCopyModal
      v-if="remoteList && data"
      :list="remoteList"
      :categories="categories"
      :limits="data.settings.storage"
      @close="remoteList = null"
      @imported="onImported"
    />

    <EmojiStorageSheet v-if="storageOpen" @close="storageOpen = false" @changed="list.refetch()" />

    <ConfirmModal
      v-if="deleting && selected"
      :title="t('webui.admin.emoji.delete_title', { emoji: `:${selected.shortcode}:` })"
      :body="
        selected.local
          ? t('webui.admin.emoji.delete_body_local', { emoji: `:${selected.shortcode}:` })
          : t('webui.admin.emoji.delete_body_remote', { domain: selected.domain })
      "
      :confirm-label="t('webui.common.delete')"
      :pending-label="t('webui.common.deleting')"
      tone="danger"
      :pending="remove.isPending.value"
      :error="deleteError"
      @confirm="confirmDelete"
      @close="deleting = false"
    />
  </div>
</template>
