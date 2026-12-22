<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useAdminCounts } from '@/composables/useAdmin'
import { COUNTS_REFRESH_MINUTES, OVERVIEW_REFRESH_MINUTES, useAdminRefresh } from '@/composables/useAdminRefresh'
import { useTheme, type ThemePreference } from '@/composables/useTheme'
import { appConfig } from '@/lib/config'
import { transition } from '@/lib/viewTransition'
import { timeAgo } from '@/utils/format'
import type { IconName } from '@/utils/ionicons'

const emit = defineEmits<{
  close: []
}>()

const { t } = useI18n()
const { preference, setPreference } = useTheme()
const refresh = useAdminRefresh()
const counts = useAdminCounts()
const now = ref(Date.now())
let timer: ReturnType<typeof setInterval> | undefined

const THEMES: { key: ThemePreference; label: string; icon: IconName }[] = [
  { key: 'system', label: 'webui.admin.admin_settings_modal.theme_system', icon: 'desktop-outline' },
  { key: 'light', label: 'webui.admin.admin_settings_modal.theme_light', icon: 'sunny-outline' },
  { key: 'dark', label: 'webui.admin.admin_settings_modal.theme_dark', icon: 'moon-outline' },
]

const sections = computed(() => [
  {
    key: 'counts',
    title: t('webui.admin.admin_settings_modal.counts_title'),
    hint: t('webui.admin.admin_settings_modal.counts_hint'),
    options: COUNTS_REFRESH_MINUTES,
    value: refresh.counts.value,
    set: refresh.setCounts,
  },
  {
    key: 'overview',
    title: t('webui.admin.admin_settings_modal.overview_title'),
    hint: t('webui.admin.admin_settings_modal.overview_hint'),
    options: OVERVIEW_REFRESH_MINUTES,
    value: refresh.overview.value,
    set: refresh.setOverview,
  },
])

const updated = computed(() => {
  const at = counts.dataUpdatedAt.value
  return at ? t('webui.admin.admin_settings_modal.counts_updated', { time: timeAgo(at, 'long', now.value) }) : ''
})

function minutesLabel(minutes: number): string {
  return minutes === 0 ? t('webui.common.off') : t('webui.admin.admin_settings_modal.minutes_short', { minutes })
}

function pickTheme(key: ThemePreference, event: MouseEvent) {
  if (key === preference.value) {
    return
  }
  const rect = (event.currentTarget as HTMLElement).getBoundingClientRect()
  void transition(() => setPreference(key), {
    kind: 'theme',
    origin: { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 },
  })
}

async function refreshNow() {
  await counts.refetch()
  now.value = Date.now()
}

onMounted(() => {
  timer = setInterval(() => {
    now.value = Date.now()
  }, 15_000)
})

onBeforeUnmount(() => clearInterval(timer))
</script>

<template>
  <ModalShell :label="t('webui.admin.admin_settings_modal.title')" @close="emit('close')">
    <div class="flex w-full flex-col gap-6 overflow-y-auto rounded-tile bg-surface px-7 pt-6 pb-7">
      <div class="flex items-center justify-between">
        <h2 class="font-display text-title">{{ t('webui.admin.admin_settings_modal.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" class="-mr-2.5" @click="emit('close')" />
      </div>

      <div class="flex flex-col gap-3">
        <h3 class="text-small font-semibold text-mute">{{ t('webui.admin.admin_settings_modal.theme') }}</h3>
        <div
          role="radiogroup"
          :aria-label="t('webui.admin.admin_settings_modal.theme')"
          class="flex gap-1 rounded-full bg-tile p-1"
        >
          <button
            v-for="option in THEMES"
            :key="option.key"
            type="button"
            role="radio"
            :aria-checked="preference === option.key"
            class="flex h-touch flex-1 basis-0 items-center justify-center gap-2 rounded-full text-[15px] font-semibold"
            :class="preference === option.key ? 'bg-ink text-bg' : ''"
            @click="pickTheme(option.key, $event)"
          >
            <AppIcon :name="option.icon" :size="18" />
            {{ t(option.label) }}
          </button>
        </div>
        <p class="text-caption text-mute">
          {{ t('webui.admin.admin_settings_modal.theme_note', { domain: appConfig.domain }) }}
        </p>
      </div>

      <div v-for="section in sections" :key="section.key" class="flex flex-col gap-3">
        <h3 :id="`admin-refresh-${section.key}`" class="text-small font-semibold text-mute">{{ section.title }}</h3>
        <div
          role="radiogroup"
          :aria-labelledby="`admin-refresh-${section.key}`"
          class="flex gap-1 rounded-full bg-tile p-1"
        >
          <button
            v-for="minutes in section.options"
            :key="minutes"
            type="button"
            role="radio"
            :aria-checked="section.value === minutes"
            class="flex h-touch min-w-0 flex-1 basis-0 items-center justify-center rounded-full text-[15px] font-semibold whitespace-nowrap"
            :class="section.value === minutes ? 'bg-ink text-bg' : ''"
            @click="section.set(minutes)"
          >
            {{ minutesLabel(minutes) }}
          </button>
        </div>
        <p class="text-caption text-mute">{{ section.hint }}</p>
      </div>

      <div class="flex items-center justify-between gap-3 border-t border-line pt-5">
        <span class="flex min-w-0 items-center gap-2 text-small text-mute">
          <AppIcon name="time-outline" :size="16" />
          {{ updated }}
        </span>
        <button
          type="button"
          class="flex h-9 shrink-0 items-center gap-1.5 rounded-full bg-tile px-3.5 text-small font-semibold disabled:opacity-50"
          :disabled="counts.isFetching.value"
          @click="refreshNow"
        >
          <AppIcon
            name="refresh-outline"
            :size="16"
            :class="counts.isFetching.value ? 'motion-safe:animate-spin' : ''"
          />
          {{ t('webui.admin.admin_settings_modal.refresh_now') }}
        </button>
      </div>
    </div>
  </ModalShell>
</template>
