<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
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
    toast.show({ message: 'Discover is starting over', icon: 'refresh-outline' })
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
  <SettingsPage page="Discover" title="Discover" :status="discover.status.value">
    <SettingsSkeleton v-if="discover.query.isPending.value" :rows="2" />
    <SettingsLoadError v-else-if="discover.query.isError.value" @retry="discover.query.refetch()" />

    <template v-else-if="settings">
      <SettingsSection title="Navigation">
        <SwitchRow
          :model-value="settings.in_navigation ?? false"
          label="Show Discover in the navigation"
          hint="Puts Discover next to Search. Trending posts are always in Search."
          data-discover-nav
          @update:model-value="(value) => discover.save({ in_navigation: value })"
        />
      </SettingsSection>
      <SettingsSection :footer="`What Discover learns is only used for Discover and stays on ${server}.`">
        <SwitchRow
          :model-value="settings.personalized && settings.available"
          :disabled="!settings.available"
          label="Personalize Discover"
          :hint="
            settings.available
              ? `Picks posts from what you like, bookmark and add to collections here. When it's off, Discover shows what's popular on ${server}.`
              : `${server} shows everyone what's popular in Discover for now.`
          "
          @update:model-value="(value) => discover.save({ personalized: value })"
        />
        <SwitchRow
          :model-value="settings.show_own_posts ?? true"
          label="Show my posts"
          hint="Your own posts can show up in Discover when they're popular."
          @update:model-value="(value) => discover.save({ show_own_posts: value })"
        />
        <div class="flex min-h-[72px] items-center gap-3 py-2">
          <div class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span class="text-[15px] font-semibold">Start over</span>
            <span class="text-caption text-pretty text-mute">
              Forget what Discover learned about you, including posts you hid.
            </span>
          </div>
          <button type="button" :class="secondaryButton" data-discover-reset @click="ask">Reset</button>
        </div>
      </SettingsSection>
    </template>
  </SettingsPage>

  <ConfirmModal
    v-if="confirming"
    title="Start Discover over?"
    body="Discover forgets what it learned about you, and posts and people you hid can show up again."
    confirm-label="Reset"
    pending-label="Resetting"
    :pending="reset.isPending.value"
    :error="reset.isError.value ? getErrorMessage(reset.error.value) : ''"
    @confirm="reset.mutate()"
    @close="confirming = false"
  />
</template>
