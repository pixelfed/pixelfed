<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { keys } from '@/api/keys'
import { fetchMediaSettings, updateMediaSettings } from '@/api/settings'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import RadioList from '@/components/Settings/RadioList.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useSettingsResource } from '@/composables/useSettings'
import { getErrorMessage } from '@/lib/http'
import type { MediaSettings } from '@/types/settings'
import { secondaryButton } from '@/utils/form'

const queryClient = useQueryClient()
const media = useSettingsResource({
  section: 'media',
  fetch: fetchMediaSettings,
  update: updateMediaSettings,
})

const syncOpen = ref(false)
const synced = ref(false)

const sync = useMutation({
  mutationFn: () => updateMediaSettings({ sync_licenses: true }),
  onSuccess: (data: MediaSettings) => {
    queryClient.setQueryData(keys.settings('media'), data)
    syncOpen.value = false
    synced.value = true
  },
})

const settings = computed(() => media.data.value)
const licenseOptions = computed(() =>
  (settings.value?.licenses ?? []).map((license) => ({
    value: license.id,
    label: license.title,
    hint: license.title === license.name ? '' : license.name,
  })),
)
const currentLicense = computed(() =>
  settings.value?.licenses.find((license) => license.id === settings.value?.default_license),
)

function setLicense(value: number | null) {
  if (value != null && value !== settings.value?.default_license) {
    synced.value = false
    media.save({ default_license: value })
  }
}

function openSync() {
  sync.reset()
  syncOpen.value = true
}
</script>

<template>
  <SettingsPage page="Media" title="Media" :status="media.status.value">
    <SettingsSkeleton v-if="media.query.isPending.value" :rows="5" />
    <SettingsLoadError v-else-if="media.query.isError.value" @retry="media.query.refetch()" />

    <template v-else-if="settings">
      <section aria-label="Default license" class="flex flex-col gap-3">
        <div class="flex flex-col gap-0.5">
          <h3 class="text-small font-semibold text-mute">Default license</h3>
          <p class="text-caption text-pretty text-mute">Applied to new posts. You can still change it on each post.</p>
        </div>
        <RadioList
          :model-value="settings.default_license"
          name="default-license"
          :options="licenseOptions"
          @update:model-value="setLicense"
        />
        <p v-if="currentLicense?.description" class="text-caption text-pretty text-mute">
          {{ currentLicense.description }}
        </p>
      </section>

      <div class="flex flex-col items-start gap-2 border-y border-line py-4">
        <span class="text-[15px]">Apply to existing posts</span>
        <span class="text-caption text-pretty text-mute">
          Update all your posts to {{ currentLicense?.title ?? 'your default license' }}. Servers that already have your
          posts may keep the old license.
        </span>
        <button
          type="button"
          :class="[secondaryButton, 'mt-1']"
          :disabled="settings.syncs_remaining < 1 || synced"
          @click="openSync"
        >
          {{ synced ? 'Applying to your posts' : 'Apply to existing posts' }}
        </button>
        <span v-if="settings.syncs_remaining < 1 && !synced" class="text-caption text-mute">
          You've used both syncs for today. Try again tomorrow.
        </span>
      </div>

      <SettingsSection title="Descriptions">
        <SwitchRow
          :model-value="settings.media_descriptions"
          label="Require image descriptions"
          hint="Remind yourself to describe every photo before posting, for people who use screen readers."
          @update:model-value="(value) => media.save({ media_descriptions: value })"
        />
      </SettingsSection>
    </template>
  </SettingsPage>

  <ConfirmModal
    v-if="syncOpen"
    title="Apply license to existing posts"
    :body="`Every post you've shared will use ${currentLicense?.title ?? 'your default license'}. It can take a few minutes. You can do this twice a day.`"
    confirm-label="Apply"
    pending-label="Applying"
    :pending="sync.isPending.value"
    :error="sync.isError.value ? getErrorMessage(sync.error.value) : ''"
    @confirm="sync.mutate()"
    @close="syncOpen = false"
  />
</template>
