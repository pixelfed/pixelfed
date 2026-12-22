<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useDocumentTitle } from '@/composables/useDocumentTitle'
import { GROUPS_START_TABS, useGroupsPrefs, type GroupsStartTab } from '@/composables/useGroupsPrefs'
import { useLayout } from '@/composables/useLayout'
const { t } = useI18n()

const { active } = useLayout()
const router = useRouter()
const { start, hideJoined, setStart, setHideJoined } = useGroupsPrefs()

useDocumentTitle(() => t('webui.groups.preferences_page.title'))

function goBack() {
  if (window.history.state?.back) {
    router.back()
  } else {
    void router.push({ name: 'groups' })
  }
}

const START_OPTIONS: Record<GroupsStartTab, { label: string; hint: string }> = {
  discover: { label: 'webui.groups.preferences_page.discover', hint: 'webui.groups.preferences_page.discover_hint' },
  feed: { label: 'webui.groups.preferences_page.feed', hint: 'webui.groups.preferences_page.feed_hint' },
  yours: { label: 'webui.groups.preferences_page.yours', hint: 'webui.groups.preferences_page.yours_hint' },
}

const titleClass = computed(() =>
  active.value === 'dock' ? 'text-[30px] leading-[1.08] font-bold tracking-[-0.035em]' : 'text-display',
)
</script>

<template>
  <div class="mx-auto flex w-full max-w-[600px] flex-col gap-7" :class="active === 'dock' ? '' : 'pt-8'">
    <header class="flex items-center gap-2">
      <button
        type="button"
        :aria-label="t('webui.common.back')"
        class="-ml-2.5 flex size-touch shrink-0 items-center justify-center rounded-full hover:bg-tile"
        data-groups-settings-back
        data-page-back
        @click="goBack"
      >
        <AppIcon name="chevron-back" :size="24" />
      </button>
      <h1 class="min-w-0 flex-1 font-display" :class="titleClass">{{ t('webui.groups.preferences_page.title') }}</h1>
    </header>

    <section class="flex flex-col gap-1" aria-labelledby="groups-start-heading">
      <h2 id="groups-start-heading" class="text-small font-semibold text-mute">
        {{ t('webui.groups.preferences_page.start_heading') }}
      </h2>
      <div role="radiogroup" aria-labelledby="groups-start-heading" class="flex flex-col" data-groups-start>
        <button
          v-for="key in GROUPS_START_TABS"
          :key="key"
          type="button"
          role="radio"
          :aria-checked="start === key"
          class="flex min-h-16 w-full items-center gap-3 border-b border-line py-2 text-left"
          :data-groups-start-option="key"
          @click="setStart(key)"
        >
          <span class="flex min-w-0 flex-1 flex-col gap-0.5 leading-[1.3]">
            <span class="text-[15px]" :class="start === key ? 'font-semibold' : ''">
              {{ t(START_OPTIONS[key].label) }}
            </span>
            <span class="text-small text-mute">{{ t(START_OPTIONS[key].hint) }}</span>
          </span>
          <span
            aria-hidden="true"
            class="size-[22px] shrink-0 rounded-full"
            :class="start === key ? 'border-[7px] border-ink' : 'border-2 border-faint'"
          />
        </button>
      </div>
      <p class="pt-2 text-caption text-mute">
        {{ t('webui.groups.preferences_page.start_hint') }}
      </p>
    </section>

    <section class="flex flex-col gap-1" aria-labelledby="groups-discover-heading">
      <h2 id="groups-discover-heading" class="text-small font-semibold text-mute">
        {{ t('webui.groups.preferences_page.discover') }}
      </h2>
      <SwitchRow
        :model-value="hideJoined"
        :label="t('webui.groups.preferences_page.hide_joined_label')"
        :hint="t('webui.groups.preferences_page.hide_joined_hint')"
        @update:model-value="setHideJoined"
      />
    </section>

    <section class="flex flex-col gap-1" aria-labelledby="groups-more-heading">
      <h2 id="groups-more-heading" class="text-small font-semibold text-mute">{{ t('webui.common.more') }}</h2>
      <RouterLink
        :to="{ name: 'settingsGroupNotifications' }"
        class="flex min-h-14 items-center gap-3 border-b border-line text-[15px]"
      >
        <AppIcon name="notifications-outline" :size="20" />
        <span class="flex-1">{{ t('webui.groups.preferences_page.notifications_link') }}</span>
        <AppIcon name="chevron-forward" :size="16" class="text-mute" />
      </RouterLink>
    </section>
  </div>
</template>
