<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { fetchDiscoverSettings, resetDiscover, updateDiscoverSettings } from '@/api/discover'
import { keys } from '@/api/keys'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { clearDiscoverDismissals } from '@/composables/useDiscover'
import { setDiscoverInNav } from '@/composables/useNavItems'
import { useSettingsResource } from '@/composables/useSettings'
import { useToast } from '@/composables/useToast'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import { secondaryButton } from '@/utils/form'

const { t } = useI18n()

const queryClient = useQueryClient()
const toast = useToast()
const confirming = ref(false)

function refreshDiscover() {
  queryClient.invalidateQueries({ queryKey: keys.discoverHome() })
  queryClient.resetQueries({ queryKey: keys.discoverFeeds() })
}

const discover = useSettingsResource({
  section: 'discover',
  fetch: fetchDiscoverSettings,
  update: updateDiscoverSettings,
  onSaved: (saved) => {
    setDiscoverInNav(queryClient, saved.in_navigation)
    refreshDiscover()
  },
})

const reset = useMutation({
  mutationFn: resetDiscover,
  onSuccess: (settings) => {
    queryClient.setQueryData(keys.settings('discover'), settings)
    clearDiscoverDismissals()
    refreshDiscover()
    confirming.value = false
    toast.show({ message: t('webui.settings.discover.restarting'), icon: 'refresh-outline' })
  },
})

const settings = computed(() => discover.data.value)
const server = appConfig.domain

function ask() {
  reset.reset()
  confirming.value = true
}
</script>

<template>
  <SettingsPage page="Discover" :title="t('webui.settings.discover.title')" :status="discover.status.value">
    <SettingsSkeleton v-if="discover.query.isPending.value" :rows="2" />
    <SettingsLoadError v-else-if="discover.query.isError.value" @retry="discover.query.refetch()" />

    <template v-else-if="settings">
      <SettingsSection :title="t('webui.settings.discover.navigation')">
        <SwitchRow
          :model-value="settings.in_navigation ?? false"
          :label="t('webui.settings.discover.show_in_nav')"
          :hint="t('webui.settings.discover.show_in_nav_hint')"
          data-discover-nav
          @update:model-value="(value) => discover.save({ in_navigation: value })"
        />
      </SettingsSection>
      <SettingsSection :footer="t('webui.settings.discover.footer', { server })">
        <SwitchRow
          :model-value="settings.personalized && settings.available"
          :disabled="!settings.available"
          :label="t('webui.settings.discover.personalize')"
          :hint="
            settings.available
              ? t('webui.settings.discover.personalize_hint_on', { server })
              : t('webui.settings.discover.personalize_hint_off', { server })
          "
          @update:model-value="(value) => discover.save({ personalized: value })"
        />
        <SwitchRow
          :model-value="settings.show_own_posts ?? true"
          :label="t('webui.settings.discover.show_own_posts')"
          :hint="t('webui.settings.discover.show_own_posts_hint')"
          @update:model-value="(value) => discover.save({ show_own_posts: value })"
        />
        <div class="flex min-h-[72px] items-center gap-3 py-2">
          <div class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span class="text-[15px] font-semibold">{{ t('webui.settings.discover.start_over') }}</span>
            <span class="text-caption text-pretty text-mute">
              {{ t('webui.settings.discover.start_over_hint') }}
            </span>
          </div>
          <button type="button" :class="secondaryButton" data-discover-reset @click="ask">
            {{ t('webui.common.reset') }}
          </button>
        </div>
      </SettingsSection>
    </template>
  </SettingsPage>

  <ConfirmModal
    v-if="confirming"
    :title="t('webui.settings.discover.reset_title')"
    :body="t('webui.settings.discover.reset_body')"
    :confirm-label="t('webui.common.reset')"
    :pending-label="t('webui.settings.discover.resetting')"
    :pending="reset.isPending.value"
    :error="reset.isError.value ? getErrorMessage(reset.error.value) : ''"
    @confirm="reset.mutate()"
    @close="confirming = false"
  />
</template>
