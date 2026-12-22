<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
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
const { t } = useI18n()

const STATUS = computed<Record<SitePageStatus, { label: string; dot: string }>>(() => ({
  custom: { label: t('webui.admin.pages.status_live'), dot: 'bg-accent' },
  off: { label: t('webui.common.off'), dot: 'bg-faint' },
  default: { label: t('webui.admin.pages.status_default'), dot: 'bg-mute' },
  none: { label: t('webui.admin.pages.status_none'), dot: 'bg-faint' },
}))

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
    return t('webui.admin.pages.saved_unsaved')
  }
  switch (p.status) {
    case 'custom':
      return t('webui.admin.pages.saved_live', { time: timeAgo(p.updated_at) })
    case 'off':
      return t(p.has_default ? 'webui.admin.pages.saved_off_default' : 'webui.admin.pages.saved_off_nothing', {
        time: timeAgo(p.updated_at),
      })
    case 'default':
      return t('webui.admin.pages.saved_default')
    default:
      return t('webui.admin.pages.saved_none')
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
        showNotice(
          active
            ? t('webui.admin.pages.notice_live', { title: result.title })
            : t('webui.admin.pages.notice_off', { title: result.title }),
        )
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, t('webui.admin.pages.save_failed'))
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
          ? t('webui.admin.pages.notice_default', { title: result.default_title })
          : t('webui.admin.pages.notice_removed', { title: result.default_title }),
      )
    },
    onError: (failure) => {
      confirmReset.value = false
      error.value = getErrorMessage(failure, t('webui.admin.pages.reset_failed'))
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
      <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
        {{ t('webui.admin.pages.title') }}
      </h1>
      <p class="text-body-lg text-ink-soft">{{ t('webui.admin.pages.subtitle', { domain: appConfig.domain }) }}</p>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="pages.isError.value && !list.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.pages.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(pages.error.value) }}</p>
      <button type="button" :class="textButton" @click="pages.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else-if="!page" class="flex flex-wrap gap-5" aria-busy="true">
      <div class="h-[320px] flex-[1_1_260px] rounded-[28px] bg-tile" />
      <div class="h-[560px] flex-[3_1_560px] rounded-[28px] bg-tile" />
    </div>

    <div v-else class="flex flex-wrap items-start gap-5">
      <div class="flex min-w-0 flex-[1_1_260px] flex-col gap-3">
        <ul class="m-0 flex list-none flex-col gap-1 p-0" :aria-label="t('webui.admin.pages.title')">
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
        <I18nT keypath="webui.admin.pages.about_note" tag="p" scope="global" class="m-0 px-4 text-small text-mute">
          <template #settings>
            <RouterLink v-if="can('settings')" :to="{ name: 'adminSettings' }" class="font-semibold text-accent">
              {{ t('webui.common.settings') }}
            </RouterLink>
            <template v-else>{{ t('webui.common.settings') }}</template>
          </template>
        </I18nT>
      </div>

      <article
        :aria-label="t('webui.admin.pages.editor_label')"
        class="flex min-w-0 flex-[3_1_560px] flex-col gap-3.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
      >
        <div class="flex flex-col gap-1">
          <label for="page-title" class="sr-only">{{ t('webui.admin.pages.title_label') }}</label>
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
                {{ t('webui.admin.pages.view_page') }}
              </a>
            </template>
          </span>
        </div>

        <RichTextEditor
          :key="page.key"
          v-model="content"
          :label="title || page.default_title"
          :placeholder="t('webui.admin.pages.editor_placeholder')"
          :min-height="380"
        />

        <div class="flex flex-wrap items-center gap-2.5">
          <span class="min-w-0 flex-1 text-small" :class="dirty ? 'font-semibold text-ink' : 'text-mute'">
            {{ savedLine }}
          </span>
          <button v-if="dirty" type="button" :class="textButton" :disabled="busy" @click="load(page)">
            {{ t('webui.admin.pages.undo_changes') }}
          </button>
          <button
            v-if="page.status === 'custom' || page.status === 'off'"
            type="button"
            :class="textButton"
            :disabled="busy"
            @click="confirmReset = true"
          >
            {{ page.has_default ? t('webui.admin.pages.use_default') : t('webui.common.remove') }}
          </button>
          <button
            v-if="page.status === 'custom'"
            type="button"
            :class="secondaryButton"
            :disabled="busy || empty"
            @click="submit(false)"
          >
            {{ t('webui.common.turn_off') }}
          </button>
          <button
            type="button"
            :class="primaryButton"
            :disabled="busy || empty || (page.status === 'custom' && !dirty)"
            @click="submit(true)"
          >
            {{
              save.isPending.value
                ? t('webui.common.saving')
                : page.status === 'custom'
                  ? t('webui.admin.pages.update')
                  : t('webui.admin.pages.publish')
            }}
          </button>
          <span v-if="error" class="basis-full text-small text-like" role="alert">{{ error }}</span>
        </div>
      </article>
    </div>

    <ConfirmModal
      v-if="switching"
      :title="t('webui.admin.pages.switch_title')"
      :body="t('webui.admin.pages.unsaved_body')"
      :confirm-label="t('webui.admin.pages.switch')"
      tone="danger"
      @confirm="confirmSwitch"
      @close="switching = null"
    />
    <ConfirmModal
      v-if="leaving"
      :title="t('webui.admin.pages.leave_title')"
      :body="t('webui.admin.pages.unsaved_body')"
      :confirm-label="t('webui.common.leave')"
      tone="danger"
      @confirm="leave"
      @close="leaving = null"
    />
    <ConfirmModal
      v-if="confirmReset && page"
      :title="
        page.has_default
          ? t('webui.admin.pages.use_default_title', { page: page.default_title.toLowerCase() })
          : t('webui.admin.pages.remove_title', { page: page.default_title.toLowerCase() })
      "
      :body="page.has_default ? t('webui.admin.pages.reset_body_default') : t('webui.admin.pages.reset_body_remove')"
      :confirm-label="page.has_default ? t('webui.admin.pages.use_default') : t('webui.common.remove')"
      :pending-label="t('webui.admin.pages.working')"
      tone="danger"
      :pending="reset.isPending.value"
      @confirm="useDefault"
      @close="confirmReset = false"
    />
  </div>
</template>
