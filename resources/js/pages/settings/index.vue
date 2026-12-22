<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { keys } from '@/api/keys'
import { fetchAccountSettings } from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import SettingsCard from '@/components/Settings/SettingsCard.vue'
import SettingsLinkRow from '@/components/Settings/SettingsLinkRow.vue'
import SettingsSearch from '@/components/Settings/SettingsSearch.vue'
import { useLayout } from '@/composables/useLayout'
import { useSession } from '@/composables/useSession'
import { pageLabel, SETTINGS_GROUPS, settingsRoute } from '@/lib/settingsNav'

const { t } = useI18n()

const { active } = useLayout()
const { user } = useSession()

const account = useQuery({
  queryKey: keys.settings('account'),
  queryFn: fetchAccountSettings,
  staleTime: 60_000,
})

const query = ref('')

const isDock = computed(() => active.value === 'dock')
const searching = computed(() => query.value.trim() !== '')
const lists = [SETTINGS_GROUPS.slice(0, 4), SETTINGS_GROUPS.slice(4)]
</script>

<template>
  <section
    :aria-label="t('webui.common.settings')"
    data-settings-home
    class="mx-auto flex w-full max-w-[560px] min-w-0 flex-col gap-4 pb-8"
    :class="isDock ? '' : 'pt-2'"
  >
    <header v-if="!isDock" class="flex min-h-16 items-end">
      <h1 class="font-display text-title">{{ t('webui.common.settings') }}</h1>
    </header>

    <SettingsSearch v-model="query" :settings="account.data.value" :large="isDock" />

    <template v-if="!searching">
      <RouterLink
        :to="settingsRoute('Edit profile')"
        data-settings-profile
        class="flex items-center gap-3.5 rounded-2xl border border-line px-4 py-3 hover:bg-tile"
      >
        <Avatar :src="user?.avatar" :name="user?.username" :size="52" />
        <span class="flex min-w-0 flex-1 flex-col">
          <span class="truncate text-[16px] font-semibold">
            <EmojiText v-if="user?.display_name" :text="user.display_name" :emojis="user.emojis" />
            <template v-else>{{ user?.username }}</template>
          </span>
          <span class="truncate text-caption text-mute">{{ t('webui.settings.index.edit_profile_hint') }}</span>
        </span>
        <AppIcon name="chevron-forward" :size="18" class="shrink-0 text-mute" />
      </RouterLink>

      <nav :aria-label="t('webui.common.settings_sections')" class="flex flex-col gap-4">
        <SettingsCard v-for="(list, index) in lists" :key="index">
          <SettingsLinkRow
            v-for="group in list"
            :key="group.key"
            :label="pageLabel(group.key)"
            :icon="group.icon"
            :to="settingsRoute(group.key)"
            data-settings-group
            class="px-4 hover:bg-tile"
          />
        </SettingsCard>
      </nav>
    </template>
  </section>
</template>
