<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { onBeforeRouteLeave, RouterLink, useRoute, useRouter, type RouteLocationRaw } from 'vue-router'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import RichTextEditor from '@/components/admin/RichTextEditor.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useResetSitePage, useSaveSitePage, useSitePages } from '@/composables/useAdminServer'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { AdminSitePage, SitePageKey, SitePageStatus } from '@/types/admin'
import { primaryButton, secondaryButton, textButton } from '@/utils/form'
import { timeAgo } from '@/utils/format'

const STATUS: Record<SitePageStatus, { label: string; dot: string }> = {
  custom: { label: 'Live', dot: 'bg-accent' },
  off: { label: 'Off', dot: 'bg-faint' },
  default: { label: 'Pixelfed default', dot: 'bg-mute' },
  none: { label: 'Not set up', dot: 'bg-faint' },
}

const route = useRoute()
const router = useRouter()
const { can } = useAdminSession()
const pages = useSitePages()
const save = useSaveSitePage()
const reset = useResetSitePage()

const selectedKey = ref<SitePageKey>('terms')
const title = ref('')
const content = ref('')
const notice = ref('')
const error = ref('')
const switching = ref<SitePageKey | null>(null)
const leaving = ref<RouteLocationRaw | null>(null)
const confirmReset = ref(false)
let allowLeave = false
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const list = computed(() => pages.data.value?.data ?? [])
const page = computed(() => list.value.find((item) => item.key === selectedKey.value) ?? null)
const dirty = computed(() => !!page.value && (title.value !== page.value.title || content.value !== page.value.content))
const empty = computed(
  () =>
    content.value
      .replace(/<[^>]*>/g, '')
      .replace(/&nbsp;/g, ' ')
      .trim() === '',
)
const busy = computed(() => save.isPending.value || reset.isPending.value)

const savedLine = computed(() => {
  const p = page.value
  if (!p) {
    return ''
  }
  if (dirty.value) {
    return 'Unsaved changes'
  }
  switch (p.status) {
    case 'custom':
      return `Live, saved ${timeAgo(p.updated_at)}`
    case 'off':
      return `Off, saved ${timeAgo(p.updated_at)}. People see ${p.has_default ? 'the Pixelfed default' : 'nothing'}.`
    case 'default':
      return 'Showing the Pixelfed default. Publish to use your own text.'
    default:
      return 'Not published. The link only shows once you publish.'
  }
})

function load(item: AdminSitePage | null) {
  title.value = item?.title ?? ''
  content.value = item?.content ?? ''
  error.value = ''
}

function pick(key: SitePageKey) {
  if (key === selectedKey.value) {
    return
  }
  if (dirty.value) {
    switching.value = key
    return
  }
  selectedKey.value = key
}

function confirmSwitch() {
  if (switching.value) {
    selectedKey.value = switching.value
    switching.value = null
  }
}

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function submit(active: boolean) {
  const p = page.value
  if (!p || busy.value || empty.value) {
    return
  }
  error.value = ''
  save.mutate(
    { key: p.key, input: { title: title.value.trim() || null, content: content.value, active } },
    {
      onSuccess: (result) => {
        load(result)
        showNotice(active ? `${result.title} is live.` : `${result.title} is off.`)
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, 'The page could not be saved.')
      },
    },
  )
}

function useDefault() {
  const p = page.value
  if (!p) {
    return
  }
  error.value = ''
  reset.mutate(p.key, {
    onSuccess: (result) => {
      confirmReset.value = false
      load(result)
      showNotice(
        result.has_default
          ? `${result.default_title} uses the Pixelfed default again.`
          : `${result.default_title} is removed.`,
      )
    },
    onError: (failure) => {
      confirmReset.value = false
      error.value = getErrorMessage(failure, 'The page could not be reset.')
    },
  })
}

function leave() {
  const target = leaving.value
  leaving.value = null
  if (target) {
    allowLeave = true
    router.push(target)
  }
}

watch(
  () => [selectedKey.value, list.value.length] as const,
  () => load(page.value),
  { immediate: true },
)

watch(
  () => route.query.page,
  (value) => {
    if (typeof value === 'string' && list.value.some((item) => item.key === value)) {
      selectedKey.value = value as SitePageKey
    }
  },
  { immediate: true },
)

watch(list, (value) => {
  const wanted = route.query.page
  if (typeof wanted === 'string' && value.some((item) => item.key === wanted)) {
    selectedKey.value = wanted as SitePageKey
  }
})

onBeforeRouteLeave((to) => {
  if (dirty.value && !allowLeave) {
    leaving.value = to.fullPath
    return false
  }
  return true
})

onBeforeUnmount(() => clearTimeout(noticeTimer))
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-col gap-2">
      <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">Pages</h1>
      <p class="text-body-lg text-ink-soft">Legal and help pages on {{ appConfig.domain }}</p>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="pages.isError.value && !list.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">Pages could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(pages.error.value) }}</p>
      <button type="button" :class="textButton" @click="pages.refetch()">Try again</button>
    </div>

    <div v-else-if="!page" class="flex flex-wrap gap-5" aria-busy="true">
      <div class="h-[320px] flex-[1_1_260px] rounded-[28px] bg-tile" />
      <div class="h-[560px] flex-[3_1_560px] rounded-[28px] bg-tile" />
    </div>

    <div v-else class="flex flex-wrap items-start gap-5">
      <div class="flex min-w-0 flex-[1_1_260px] flex-col gap-3">
        <ul class="m-0 flex list-none flex-col gap-1 p-0" aria-label="Pages">
          <li v-for="item in list" :key="item.key">
            <button
              type="button"
              :aria-current="item.key === selectedKey ? 'true' : undefined"
              class="flex w-full flex-col gap-0.5 rounded-[18px] px-4 py-3 text-left"
              :class="item.key === selectedKey ? 'bg-tile' : 'hover:bg-tile'"
              @click="pick(item.key)"
            >
              <span class="font-semibold">{{ item.key === selectedKey ? title || item.title : item.title }}</span>
              <span class="truncate text-caption text-mute">{{ item.path }}</span>
              <span class="mt-0.5 inline-flex items-center gap-1.5 text-caption font-semibold text-ink-soft">
                <span class="size-2 rounded-full" :class="STATUS[item.status].dot" aria-hidden="true" />
                {{ STATUS[item.status].label }}
              </span>
            </button>
          </li>
        </ul>
        <p class="m-0 px-4 text-small text-mute">
          The About page uses the description in
          <RouterLink v-if="can('settings')" :to="{ name: 'adminSettings' }" class="font-semibold text-accent">
            Settings
          </RouterLink>
          <template v-else>Settings</template>
          .
        </p>
      </div>

      <article
        aria-label="Editor"
        class="flex min-w-0 flex-[3_1_560px] flex-col gap-3.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
      >
        <div class="flex flex-col gap-1">
          <label for="page-title" class="sr-only">Page title</label>
          <input
            id="page-title"
            v-model="title"
            type="text"
            maxlength="120"
            :placeholder="page.default_title"
            class="w-full bg-transparent font-display text-[28px] leading-tight font-extrabold tracking-[-0.04em] outline-none placeholder:text-faint"
          />
          <span class="text-small text-mute">
            {{ appConfig.domain }}{{ page.path }}
            <template v-if="page.status === 'custom' || page.status === 'default'">
              ·
              <a :href="page.url" target="_blank" rel="noopener noreferrer" class="font-semibold text-accent">
                View page
              </a>
            </template>
          </span>
        </div>

        <RichTextEditor
          :key="page.key"
          v-model="content"
          :label="title || page.default_title"
          placeholder="Write the page here"
          :min-height="380"
        />

        <div class="flex flex-wrap items-center gap-2.5">
          <span class="min-w-0 flex-1 text-small" :class="dirty ? 'font-semibold text-ink' : 'text-mute'">
            {{ savedLine }}
          </span>
          <button v-if="dirty" type="button" :class="textButton" :disabled="busy" @click="load(page)">
            Undo changes
          </button>
          <button
            v-if="page.status === 'custom' || page.status === 'off'"
            type="button"
            :class="textButton"
            :disabled="busy"
            @click="confirmReset = true"
          >
            {{ page.has_default ? 'Use the default' : 'Remove' }}
          </button>
          <button
            v-if="page.status === 'custom'"
            type="button"
            :class="secondaryButton"
            :disabled="busy || empty"
            @click="submit(false)"
          >
            Turn off
          </button>
          <button
            type="button"
            :class="primaryButton"
            :disabled="busy || empty || (page.status === 'custom' && !dirty)"
            @click="submit(true)"
          >
            {{ save.isPending.value ? 'Saving' : page.status === 'custom' ? 'Update' : 'Publish' }}
          </button>
          <span v-if="error" class="basis-full text-small text-like" role="alert">{{ error }}</span>
        </div>
      </article>
    </div>

    <ConfirmModal
      v-if="switching"
      title="Switch pages without saving"
      body="Your changes to this page are not saved yet."
      confirm-label="Switch"
      tone="danger"
      @confirm="confirmSwitch"
      @close="switching = null"
    />
    <ConfirmModal
      v-if="leaving"
      title="Leave without saving"
      body="Your changes to this page are not saved yet."
      confirm-label="Leave"
      tone="danger"
      @confirm="leave"
      @close="leaving = null"
    />
    <ConfirmModal
      v-if="confirmReset && page"
      :title="
        page.has_default
          ? `Use the default ${page.default_title.toLowerCase()}`
          : `Remove the ${page.default_title.toLowerCase()}`
      "
      :body="
        page.has_default
          ? 'Your text is deleted and people see the Pixelfed default again.'
          : 'Your text is deleted and the page and its link disappear.'
      "
      :confirm-label="page.has_default ? 'Use the default' : 'Remove'"
      pending-label="Working"
      tone="danger"
      :pending="reset.isPending.value"
      @confirm="useDefault"
      @close="confirmReset = false"
    />
  </div>
</template>
