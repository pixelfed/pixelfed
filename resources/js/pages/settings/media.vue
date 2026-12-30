<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { keys } from '@/api/keys'
import { fetchMediaSettings, updateMediaSettings } from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import RadioList from '@/components/Settings/RadioList.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useSettingsResource } from '@/composables/useSettings'
import { getErrorMessage } from '@/lib/http'
import type { CameraStyle, LicenseView, MediaSettings } from '@/types/settings'
import { secondaryButton } from '@/utils/form'
import type { IconName } from '@/utils/ionicons'

const CAMERA_STYLES: { key: CameraStyle; label: string; hint: string }[] = [
  { key: 'inline', label: 'Inline', hint: 'A button under the post' },
  { key: 'badge', label: 'Badge', hint: 'A badge on the photo' },
  { key: 'menu', label: 'Menu', hint: 'In the post menu' },
  { key: 'overlay', label: 'Overlay', hint: 'A strip over the photo' },
]

const LICENSE_VIEWS: { value: LicenseView; label: string; hint: string }[] = [
  { value: 'photo', label: 'On the photo', hint: 'A CC chip next to ALT. Tap it to see what the license allows.' },
  { value: 'viewer', label: 'Only in the photo viewer', hint: 'Beside ALT in the viewer, and in About this photo.' },
  { value: 'off', label: 'Off', hint: 'Licenses are never shown.' },
]

const CAMERA_SHOWN: { icon: IconName; label: string }[] = [
  { icon: 'camera-outline', label: 'Camera and lens' },
  { icon: 'aperture-outline', label: 'Aperture, shutter, ISO' },
  { icon: 'scan-outline', label: 'Focal length' },
  { icon: 'calendar-outline', label: 'Date taken, if included' },
  { icon: 'create-outline', label: 'Editing app' },
]

const CAMERA_NEVER: { icon: IconName; label: string }[] = [
  { icon: 'location-outline', label: 'Location' },
  { icon: 'barcode-outline', label: 'Serial numbers' },
  { icon: 'document-text-outline', label: 'File names' },
]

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

const cameraLists = [
  { title: 'Shown', items: CAMERA_SHOWN },
  { title: 'Never saved', items: CAMERA_NEVER },
]

function setLicenseView(value: LicenseView | null) {
  if (value && settings.value && value !== settings.value.license_view) {
    media.save({ license_view: value })
  }
}

function setCameraStyle(style: CameraStyle) {
  if (settings.value && style !== settings.value.camera_style) {
    media.save({ camera_style: style })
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
      <section aria-label="Default license" data-setting="Default license" class="flex flex-col gap-3">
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

      <section aria-label="Showing licenses" data-setting="Showing licenses" class="flex flex-col gap-3">
        <div class="flex flex-col gap-0.5">
          <h3 class="text-small font-semibold text-mute">Showing licenses</h3>
          <p class="text-caption text-pretty text-mute">
            On posts you browse, for photos shared under Creative Commons or in the public domain.
          </p>
        </div>
        <RadioList
          :model-value="settings.license_view"
          name="license-view"
          :options="LICENSE_VIEWS"
          @update:model-value="setLicenseView"
        />
      </section>

      <SettingsSection title="Descriptions">
        <SwitchRow
          :model-value="settings.media_descriptions"
          label="Require image descriptions"
          hint="Remind yourself to describe every photo before posting, for people who use screen readers."
          @update:model-value="(value) => media.save({ media_descriptions: value })"
        />
      </SettingsSection>

      <template v-if="settings.camera_mode !== 'off'">
        <div data-camera-sharing class="flex flex-col gap-3">
          <SettingsSection title="Sharing camera details">
            <SwitchRow
              :model-value="settings.camera_details"
              label="Show camera details on my posts"
              hint="The camera, lens and settings from your photos, on every post. Hiding them keeps them saved, so you can show them again anytime. Other servers keep the details they already have."
              @update:model-value="(value) => media.save({ camera_details: value })"
            />
            <SwitchRow
              :model-value="settings.camera_date"
              :disabled="!settings.camera_details"
              label="Include date taken"
              hint="Show when each photo was taken."
              @update:model-value="(value) => media.save({ camera_date: value })"
            />
          </SettingsSection>
          <div class="grid gap-3 sm:grid-cols-2">
            <div
              v-for="list in cameraLists"
              :key="list.title"
              class="flex flex-col gap-1.5 rounded-2xl bg-tile px-4 py-3"
            >
              <h4 class="text-caption font-semibold">{{ list.title }}</h4>
              <ul class="flex flex-col">
                <li v-for="item in list.items" :key="item.label" class="flex items-center gap-2 py-0.5 text-caption">
                  <AppIcon :name="item.icon" :size="16" class="shrink-0 text-mute" />
                  {{ item.label }}
                </li>
              </ul>
            </div>
          </div>
        </div>

        <section data-camera-viewing aria-labelledby="camera-viewing" class="flex flex-col gap-1.5">
          <h3 id="camera-viewing" class="text-small font-semibold text-mute">Viewing camera details</h3>
          <div class="border-y border-line">
            <SwitchRow
              :model-value="settings.camera_view"
              label="Show camera details"
              hint="On posts you browse. The info button in the photo viewer always has the full details."
              @update:model-value="(value) => media.save({ camera_view: value })"
            />
          </div>
          <div
            role="radiogroup"
            aria-label="Camera details style"
            class="mt-2 grid grid-cols-2 gap-2.5 sm:grid-cols-4"
            :class="settings.camera_view ? '' : 'opacity-50'"
          >
            <button
              v-for="option in CAMERA_STYLES"
              :key="option.key"
              type="button"
              role="radio"
              :aria-checked="settings.camera_style === option.key"
              :disabled="!settings.camera_view"
              class="flex min-w-0 flex-col gap-2.5 rounded-2xl border-2 p-2.5 text-left"
              :class="settings.camera_style === option.key ? 'border-ink' : 'border-line'"
              @click="setCameraStyle(option.key)"
            >
              <span aria-hidden="true" class="relative block h-[84px] overflow-hidden rounded-[10px] bg-tile">
                <template v-if="option.key === 'inline'">
                  <span class="absolute inset-x-[22%] top-2.5 h-[44px] rounded-sm bg-faint" />
                  <span class="absolute top-[60px] left-[22%] h-2 w-[30%] rounded-full bg-ink" />
                  <span class="absolute top-[72px] left-[22%] h-1 w-[44%] rounded-full bg-faint" />
                </template>
                <template v-else-if="option.key === 'badge'">
                  <span class="absolute inset-x-[22%] top-2.5 bottom-2.5 rounded-sm bg-faint" />
                  <span class="absolute bottom-4 left-[calc(22%+5px)] h-[7px] w-[11px] rounded-[2px] bg-ink" />
                  <span
                    class="absolute bottom-4 left-[calc(22%+19px)] h-[7px] w-[9px] rounded-[2px] border border-edge bg-surface"
                  />
                </template>
                <template v-else-if="option.key === 'menu'">
                  <span class="absolute inset-x-[22%] top-2.5 bottom-2.5 rounded-sm bg-faint" />
                  <span class="absolute top-3.5 right-[calc(22%+5px)] flex gap-0.5">
                    <span v-for="n in 3" :key="n" class="size-1 rounded-full bg-ink" />
                  </span>
                  <span
                    class="absolute top-6 right-[calc(22%-8px)] flex w-11 flex-col gap-1 rounded-md border border-edge bg-surface p-1.5"
                  >
                    <span class="h-1 rounded-full bg-faint" />
                    <span class="h-1 rounded-full bg-ink" />
                    <span class="h-1 rounded-full bg-faint" />
                  </span>
                </template>
                <template v-else>
                  <span class="absolute inset-x-[22%] top-2.5 bottom-2.5 rounded-sm bg-faint" />
                  <span class="absolute inset-x-[22%] bottom-2.5 h-[22px] rounded-b-sm bg-ink/80" />
                  <span class="absolute bottom-[22px] left-[calc(22%+6px)] h-1 w-[30%] rounded-full bg-surface" />
                  <span class="absolute bottom-4 left-[calc(22%+6px)] h-[3px] w-[18%] rounded-full bg-surface/70" />
                </template>
              </span>
              <span class="flex flex-col gap-0.5 px-0.5 pb-0.5">
                <span class="flex items-center justify-between gap-1 text-[15px] font-semibold">
                  {{ option.label }}
                  <AppIcon v-if="settings.camera_style === option.key" name="checkmark-circle" :size="18" />
                </span>
                <span class="text-caption text-mute">{{ option.hint }}</span>
              </span>
            </button>
          </div>
        </section>
      </template>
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
