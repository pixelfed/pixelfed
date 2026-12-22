<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import Avatar from '@/components/Avatar.vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useRemoveStory, useRestoreStory, useStories, useStorySettings } from '@/composables/useAdminContent'
import { getErrorMessage, getErrorStatus } from '@/lib/http'
import type { AdminStory, StoryFilter } from '@/types/admin'
import { compactNumber } from '@/utils/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatBytes, formatCount } from '@/utils/format'
const { t } = useI18n()

const FILTERS = computed<{ key: StoryFilter; label: string }[]>(() => [
  { key: 'all', label: t('webui.common.all') },
  { key: 'local', label: t('webui.admin.stories.filter_local') },
  { key: 'remote', label: t('webui.admin.stories.filter_remote') },
])

const route = useRoute()
const router = useRouter()
const { can } = useAdminSession()

const filter = computed<StoryFilter>(() => {
  const value = route.query.filter
  return value === 'local' || value === 'remote' ? value : 'all'
})
const page = computed(() => Math.max(1, Number(route.query.page) || 1))

const list = useStories(filter, page)
const remove = useRemoveStory()
const restore = useRestoreStory()
const saveSettings = useStorySettings()

const notice = ref('')
const undo = ref<{ id: string; acct: string; left: number } | null>(null)
const form = ref({ enabled: true, federation: true, replies: true, max_video_seconds: 60, max_per_day: 20 })
const settingsError = ref('')
const settingsSaved = ref(false)
let undoTimer: ReturnType<typeof setInterval> | undefined
let noticeTimer: ReturnType<typeof setTimeout> | undefined
const now = ref(Date.now())
const clock = setInterval(() => (now.value = Date.now()), 30_000)

const stories = computed<AdminStory[]>(() => list.data.value?.data ?? [])
const stats = computed(() => list.data.value?.stats ?? null)
const settings = computed(() => list.data.value?.settings ?? null)
const meta = computed(() => list.data.value?.meta ?? null)

const dirty = computed(() => {
  const s = settings.value
  if (!s) {
    return false
  }
  return (
    form.value.enabled !== s.enabled ||
    form.value.federation !== s.federation ||
    form.value.replies !== s.replies ||
    form.value.max_video_seconds !== s.max_video_seconds ||
    form.value.max_per_day !== s.max_per_day
  )
})

const perDayValid = computed(
  () => Number.isInteger(form.value.max_per_day) && form.value.max_per_day >= 1 && form.value.max_per_day <= 100,
)

const tiles = computed(() => {
  const s = stats.value
  if (!s) {
    return []
  }
  const perStory = Math.round(s.views_today / Math.max(1, s.live))
  return [
    {
      label: t('webui.admin.stories.live_now'),
      value: compactNumber(s.live),
      hint: s.accounts
        ? t('webui.admin.stories.tile_accounts', { count: formatCount(s.accounts) }, s.accounts)
        : t('webui.admin.stories.tile_accounts_none'),
      dark: true,
    },
    {
      label: t('webui.admin.stories.tile_today'),
      value: compactNumber(s.posted_today),
      hint:
        s.video_share == null
          ? t('webui.admin.stories.tile_today_none')
          : t('webui.admin.stories.tile_videos', { percent: s.video_share }),
    },
    {
      label: t('webui.admin.stories.tile_views'),
      value: compactNumber(s.views_today),
      hint:
        s.views_today && s.live
          ? t('webui.admin.stories.tile_views_per', { count: formatCount(perStory) })
          : t('webui.admin.stories.tile_views_none'),
    },
    {
      label: t('webui.admin.stories.tile_storage'),
      value: formatBytes(s.storage),
      hint: t('webui.admin.stories.tile_storage_hint'),
    },
  ]
})

const switches = computed(() => [
  {
    key: 'enabled' as const,
    label: t('webui.admin.stories.title'),
    hint: t('webui.admin.stories.switch_enabled_hint'),
  },
  {
    key: 'federation' as const,
    label: t('webui.admin.stories.switch_federation'),
    hint: t('webui.admin.stories.switch_federation_hint'),
  },
  {
    key: 'replies' as const,
    label: t('webui.admin.stories.switch_replies'),
    hint: t('webui.admin.stories.switch_replies_hint'),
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

function timeLeft(story: AdminStory): string {
  if (!story.expires_at) {
    return ''
  }
  const minutes = Math.max(0, Math.round((new Date(story.expires_at).getTime() - now.value) / 60000))
  return t('webui.admin.stories.time_left', {
    time: minutes >= 60 ? `${Math.floor(minutes / 60)}h` : `${Math.max(1, minutes)}m`,
  })
}

function clearUndo() {
  clearInterval(undoTimer)
  undo.value = null
}

function removeOne(story: AdminStory) {
  if (remove.isPending.value) {
    return
  }
  remove.mutate(story.id, {
    onSuccess: (result) => {
      clearUndo()
      undo.value = {
        id: story.id,
        acct: story.account.acct ?? t('webui.admin.stories.someone'),
        left: result.undo_seconds,
      }
      undoTimer = setInterval(() => {
        if (!undo.value) {
          return
        }
        undo.value.left -= 1
        if (undo.value.left <= 0) {
          clearUndo()
        }
      }, 1000)
    },
    onError: (error) => showNotice(getErrorMessage(error, t('webui.admin.stories.remove_failed'))),
  })
}

function runUndo() {
  const target = undo.value
  if (!target || restore.isPending.value) {
    return
  }
  clearUndo()
  restore.mutate(target.id, {
    onSuccess: () => showNotice(t('webui.admin.stories.notice_restored', { acct: target.acct })),
    onError: (error) =>
      showNotice(
        getErrorStatus(error) === 410
          ? t('webui.admin.stories.undo_too_late')
          : getErrorMessage(error, t('webui.admin.stories.restore_failed')),
      ),
  })
}

function submitSettings() {
  if (!dirty.value || !perDayValid.value || saveSettings.isPending.value) {
    return
  }
  settingsError.value = ''
  settingsSaved.value = false
  saveSettings.mutate(
    { ...form.value },
    {
      onSuccess: () => {
        settingsSaved.value = true
      },
      onError: (error) => {
        settingsError.value = getErrorMessage(error, t('webui.admin.stories.settings_failed'))
      },
    },
  )
}

watch(
  settings,
  (value) => {
    if (value && !saveSettings.isPending.value) {
      form.value = {
        enabled: value.enabled,
        federation: value.federation,
        replies: value.replies,
        max_video_seconds: value.max_video_seconds,
        max_per_day: value.max_per_day,
      }
    }
  },
  { immediate: true },
)

watch(form, () => (settingsSaved.value = false), { deep: true })

onBeforeUnmount(() => {
  clearInterval(undoTimer)
  clearInterval(clock)
  clearTimeout(noticeTimer)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-col gap-2">
      <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
        {{ t('webui.admin.stories.title') }}
      </h1>
      <p class="text-body-lg text-ink-soft">{{ t('webui.admin.stories.subtitle') }}</p>
    </div>

    <p v-if="settings && !settings.enabled" class="rounded-[28px] bg-tile px-[22px] py-5" role="status">
      <span class="block font-semibold">{{ t('webui.admin.stories.off_title') }}</span>
      <span class="text-body text-ink-soft">{{ t('webui.admin.stories.off_body') }}</span>
    </p>

    <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4" :aria-busy="!stats">
      <template v-if="stats">
        <section
          v-for="tile in tiles"
          :key="tile.label"
          :aria-label="tile.label"
          class="flex flex-col gap-1.5 rounded-[28px] p-[22px] sm:p-[26px]"
          :class="tile.dark ? 'bg-ink text-bg' : 'bg-tile'"
        >
          <span class="text-small font-semibold" :class="tile.dark ? 'opacity-75' : 'text-mute'">{{ tile.label }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ tile.value }}
          </span>
          <span class="text-small" :class="tile.dark ? 'opacity-75' : 'text-ink-soft'">{{ tile.hint }}</span>
        </section>
      </template>
      <template v-else>
        <div v-for="n in 4" :key="n" class="h-[130px] rounded-[28px] bg-tile" />
      </template>
    </div>

    <div class="flex flex-wrap items-start gap-5">
      <section aria-labelledby="stories-live" class="flex min-w-0 flex-[2_1_600px] flex-col gap-3.5">
        <div class="flex flex-wrap items-center gap-2.5">
          <h2 id="stories-live" class="flex-1 text-title">{{ t('webui.admin.stories.live_now') }}</h2>
          <span
            v-if="undo"
            role="status"
            class="inline-flex h-9 items-center gap-1 rounded-full bg-tile pr-1.5 pl-3.5 text-small font-semibold"
          >
            {{ t('webui.admin.stories.removed_notice', { acct: undo.acct }) }}
            <button type="button" class="h-7 px-2.5 font-semibold text-accent" @click="runUndo">
              {{ t('webui.admin.stories.undo_countdown', { count: undo.left }) }}
            </button>
          </span>
          <span
            v-else-if="notice"
            role="status"
            class="inline-flex h-9 items-center rounded-full bg-tile px-3.5 text-small font-semibold"
          >
            {{ notice }}
          </span>
          <div role="group" :aria-label="t('webui.admin.stories.filter_label')" class="flex gap-1.5">
            <button
              v-for="f in FILTERS"
              :key="f.key"
              type="button"
              :aria-pressed="filter === f.key"
              class="inline-flex h-9 items-center rounded-full px-3.5 text-small font-semibold"
              :class="filter === f.key ? 'bg-ink text-bg' : 'border border-edge text-ink-soft hover:bg-tile'"
              @click="setQuery({ filter: f.key === 'all' ? null : f.key, page: null })"
            >
              {{ f.label }}
            </button>
          </div>
        </div>

        <div v-if="list.isError.value && !stories.length" class="rounded-[32px] bg-tile p-8">
          <p class="text-body-lg font-semibold">{{ t('webui.admin.stories.load_failed') }}</p>
          <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
          <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
        </div>
        <div
          v-else-if="list.isPending.value"
          class="grid grid-cols-[repeat(auto-fill,minmax(138px,1fr))] gap-2.5"
          aria-busy="true"
        >
          <div v-for="n in 10" :key="n" class="aspect-[9/16] rounded-[18px] bg-tile" />
        </div>
        <div
          v-else-if="!stories.length"
          class="flex flex-col items-center gap-1.5 rounded-[32px] bg-tile p-12 text-center"
        >
          <span class="font-display text-title">{{ t('webui.admin.stories.empty_title') }}</span>
          <span class="text-body text-mute">{{ t('webui.admin.stories.empty_body') }}</span>
        </div>
        <ul
          v-else
          :aria-label="t('webui.admin.stories.list_label')"
          class="m-0 grid list-none grid-cols-3 gap-2 p-0 sm:grid-cols-[repeat(auto-fill,minmax(138px,1fr))] sm:gap-2.5"
          :aria-busy="list.isFetching.value"
        >
          <li v-for="story in stories" :key="story.id" class="flex flex-col gap-1.5">
            <div class="relative aspect-[9/16] overflow-hidden rounded-[18px] bg-tile">
              <video
                v-if="story.type === 'video' && story.src"
                :src="`${story.src}#t=0.1`"
                muted
                playsinline
                preload="metadata"
                class="absolute inset-0 size-full object-cover"
                aria-hidden="true"
              />
              <img
                v-else-if="story.src"
                :src="story.src"
                alt=""
                loading="lazy"
                class="absolute inset-0 size-full object-cover"
              />
              <div class="absolute inset-0 flex flex-col justify-between p-2.5">
                <span class="flex flex-col gap-2">
                  <span class="flex gap-[3px]" aria-hidden="true">
                    <span
                      v-for="n in story.count"
                      :key="n"
                      class="h-[3px] flex-1 rounded-full"
                      :class="n === story.position ? 'bg-white' : 'bg-white/40'"
                    />
                  </span>
                  <span class="flex flex-wrap justify-between gap-1">
                    <span class="rounded-full bg-white/85 px-2 py-0.5 text-[11px] font-bold text-[#111113]">
                      {{ timeLeft(story) }}
                    </span>
                    <span
                      v-if="story.type === 'video'"
                      class="rounded-full bg-white px-2 py-0.5 text-[11px] font-bold text-[#111113]"
                    >
                      {{ t('webui.common.video') }}
                    </span>
                  </span>
                </span>
                <span class="flex min-w-0 items-center gap-1.5">
                  <Avatar
                    :src="story.account.avatar"
                    :name="story.account.acct ?? ''"
                    :size="24"
                    class="shrink-0 ring-2 ring-white"
                  />
                  <RouterLink
                    v-if="story.account.user_id && can('users.view')"
                    :to="{ name: 'adminUser', params: { id: story.account.user_id } }"
                    class="min-w-0 truncate rounded-full bg-white/85 px-2 py-0.5 text-[12px] font-bold text-[#111113]"
                  >
                    {{ story.account.acct }}
                  </RouterLink>
                  <span
                    v-else
                    class="min-w-0 truncate rounded-full bg-white/85 px-2 py-0.5 text-[12px] font-bold text-[#111113]"
                  >
                    {{ story.account.acct }}
                  </span>
                </span>
              </div>
            </div>
            <div class="flex items-center justify-between gap-1.5 px-1 text-caption text-mute">
              <span class="truncate">
                {{ t('webui.admin.stories.view_count', { count: formatCount(story.views) }, story.views) }}
              </span>
              <button
                type="button"
                class="py-1 font-semibold text-accent disabled:opacity-40"
                :aria-label="t('webui.admin.stories.remove_story', { acct: story.account.acct })"
                :disabled="remove.isPending.value"
                @click="removeOne(story)"
              >
                {{ t('webui.common.remove') }}
              </button>
            </div>
          </li>
        </ul>
        <div v-if="page > 1 || meta?.has_more" class="flex flex-wrap items-center gap-2.5">
          <span class="flex-1 text-small text-mute">
            {{ t('webui.admin.stories.page', { page: formatCount(page) }) }}
          </span>
          <button
            type="button"
            :class="secondaryButton"
            :disabled="page <= 1"
            @click="setQuery({ page: page > 2 ? String(page - 1) : null })"
          >
            {{ t('webui.common.previous') }}
          </button>
          <button
            type="button"
            :class="secondaryButton"
            :disabled="!meta?.has_more"
            @click="setQuery({ page: String(page + 1) })"
          >
            {{ t('webui.common.next') }}
          </button>
        </div>
      </section>

      <aside
        aria-labelledby="stories-settings"
        class="flex min-w-0 flex-[1_1_300px] flex-col rounded-[28px] bg-tile p-[22px]"
      >
        <h2 id="stories-settings" class="mb-2 text-title">{{ t('webui.common.settings') }}</h2>
        <form v-if="settings" class="flex flex-col" @submit.prevent="submitSettings">
          <div v-for="item in switches" :key="item.key" class="flex items-center gap-3.5 border-t border-line py-3">
            <span class="flex flex-1 flex-col">
              <span class="font-semibold">{{ item.label }}</span>
              <span class="text-small text-mute">{{ item.hint }}</span>
            </span>
            <AdminSwitch :checked="form[item.key]" :label="item.label" @toggle="form[item.key] = !form[item.key]" />
          </div>
          <label class="flex items-center gap-3.5 border-t border-line py-3 font-semibold">
            <span class="flex-1">{{ t('webui.admin.stories.longest_video') }}</span>
            <select
              v-model.number="form.max_video_seconds"
              class="h-10 shrink-0 rounded-[12px] border border-edge bg-surface pr-8 pl-3 text-[15px] font-normal"
            >
              <option v-for="seconds in settings.video_limits" :key="seconds" :value="seconds">
                {{ t('webui.admin.stories.seconds_option', { count: seconds }) }}
              </option>
            </select>
          </label>
          <label class="flex items-center gap-3.5 border-t border-line py-3 font-semibold">
            <span class="flex flex-1 flex-col">
              {{ t('webui.admin.stories.per_day') }}
              <span class="text-small font-normal text-mute">{{ t('webui.admin.stories.per_day_hint') }}</span>
            </span>
            <input
              v-model.number="form.max_per_day"
              type="number"
              min="1"
              max="100"
              inputmode="numeric"
              class="h-10 w-[76px] rounded-[12px] border border-edge bg-surface text-center tabular-nums"
              :aria-invalid="!perDayValid"
            />
          </label>
          <p v-if="settingsError" class="text-small text-like" role="alert">{{ settingsError }}</p>
          <p v-else-if="settingsSaved" class="text-small text-ink-soft" role="status">{{ t('webui.common.saved') }}</p>
          <button
            type="submit"
            class="mt-2 h-12 rounded-full bg-ink font-semibold text-bg disabled:opacity-40"
            :disabled="!dirty || !perDayValid || saveSettings.isPending.value"
          >
            {{ saveSettings.isPending.value ? t('webui.common.saving') : t('webui.common.save') }}
          </button>
        </form>
        <div v-else class="flex flex-col gap-2" aria-busy="true">
          <div v-for="n in 5" :key="n" class="h-12 rounded-[14px] bg-screen" />
        </div>
      </aside>
    </div>
  </div>
</template>
