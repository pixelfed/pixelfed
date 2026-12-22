<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import AdminChoice from '@/components/admin/AdminChoice.vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import { useGroupImages, useGroupSettings } from '@/composables/useAdminContent'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type {
  GroupBusyLevel,
  GroupCreateMode,
  GroupImageKeepDays,
  GroupImageStorage,
  GroupSettings,
  GroupSettingsInput,
} from '@/types/admin'
import { primaryButton, secondaryButton, selectClass } from '@/utils/form'
import { formatBytes, formatCount } from '@/utils/format'

const props = defineProps<{
  settings: GroupSettings
}>()

const SOFTWARE_NAMES: Record<string, string> = {
  pixelfed: 'Pixelfed',
  lemmy: 'Lemmy',
  piefed: 'PieFed',
  mbin: 'Mbin',
  smithereen: 'Smithereen',
  bonfire: 'Bonfire',
  mastodon: 'Mastodon',
  friendica: 'Friendica',
}
const SOFTWARE_PATTERN = /^[a-z0-9_.-]{1,64}(:\d+(\.\d+){0,3})?$/
const SOFTWARE_LIMIT = 20

const { t } = useI18n()

const BUSY = computed<{ key: GroupBusyLevel; label: string }[]>(() => [
  { key: 'fewer', label: t('webui.admin.group_settings_panel.busy_fewer') },
  { key: 'normal', label: t('webui.admin.group_settings_panel.busy_normal') },
  { key: 'more', label: t('webui.common.more') },
])

const KEEP = computed<{ key: GroupImageKeepDays; label: string }[]>(() => [
  { key: 30, label: t('webui.admin.group_settings_panel.keep_30_days') },
  { key: 90, label: t('webui.admin.group_settings_panel.keep_90_days') },
  { key: 365, label: t('webui.admin.group_settings_panel.keep_1_year') },
  { key: 0, label: t('webui.common.never') },
])

const save = useGroupSettings()
const images = useGroupImages()
const clearing = ref(false)
const imagesError = ref('')
const form = ref<GroupSettingsInput>(pick(props.settings))
const software = ref('')
const softwareError = ref('')
const error = ref('')
const saved = ref(false)

const modes = computed<{ key: GroupCreateMode; label: string }[]>(() => [
  { key: 'everyone', label: t('webui.admin.group_settings_panel.mode_everyone') },
  {
    key: 'established',
    label: t('webui.admin.group_settings_panel.mode_established', { days: props.settings.established_days }),
  },
  { key: 'staff', label: t('webui.admin.group_settings_panel.mode_staff') },
  { key: 'nobody', label: t('webui.admin.group_settings_panel.mode_nobody') },
])

const createMaxValid = computed(
  () => Number.isInteger(form.value.create_max) && form.value.create_max >= 1 && form.value.create_max <= 1000,
)
const memberMaxValid = computed(
  () => Number.isInteger(form.value.member_max) && form.value.member_max >= 0 && form.value.member_max <= 1000000,
)
const storages = computed<{ key: GroupImageStorage; label: string; disabled?: boolean }[]>(() => [
  { key: 'off', label: t('webui.common.off') },
  { key: 'local', label: t('webui.admin.group_settings_panel.storage_local') },
  {
    key: 'cloud',
    label: t('webui.admin.group_settings_panel.storage_cloud'),
    disabled: !props.settings.cloud_ready && props.settings.images_storage !== 'cloud',
  },
])
const copying = computed(() => form.value.images_storage !== 'off')
const stats = computed(() => props.settings.images)
const busyImages = computed(
  () => stats.value.state !== null || images.copy.isPending.value || images.clear.isPending.value,
)
const where = computed(() =>
  props.settings.images_storage === 'cloud'
    ? t('webui.admin.group_settings_panel.where_cloud')
    : props.settings.images_storage === 'local'
      ? t('webui.admin.group_settings_panel.where_local')
      : t('webui.admin.group_settings_panel.where_stored'),
)
const clearBody = computed(() => {
  const key =
    props.settings.images_storage === 'cloud'
      ? 'webui.admin.group_settings_panel.clear_body_cloud'
      : props.settings.images_storage === 'local'
        ? 'webui.admin.group_settings_panel.clear_body_local'
        : 'webui.admin.group_settings_panel.clear_body_stored'
  return t(key, { count: formatCount(stats.value.count) })
})
const dirty = computed(() => JSON.stringify(form.value) !== JSON.stringify(pick(props.settings)))
const valid = computed(() => createMaxValid.value && memberMaxValid.value)
const busyHint = computed(
  () =>
    ({
      fewer: t('webui.admin.group_settings_panel.busy_fewer_hint'),
      normal: t('webui.admin.group_settings_panel.busy_normal_hint'),
      more: t('webui.admin.group_settings_panel.busy_more_hint'),
    })[form.value.busy_level],
)

function pick(value: GroupSettings): GroupSettingsInput {
  return {
    enabled: value.enabled,
    federation: value.federation,
    federation_remote: value.federation_remote,
    create_mode: value.create_mode,
    create_max: value.create_max,
    member_max: value.member_max,
    private_software: [...value.private_software],
    busy_level: value.busy_level,
    milestones: value.milestones,
    images_storage: value.images_storage,
    images_avatars: value.images_avatars,
    images_photos: value.images_photos,
    images_links: value.images_links,
    images_keep_days: value.images_keep_days,
  }
}

function softwareLabel(entry: string): string {
  const [name, version] = entry.split(':')
  const label = SOFTWARE_NAMES[name] ?? name.charAt(0).toUpperCase() + name.slice(1)
  return version ? t('webui.admin.group_settings_panel.software_version', { label, version }) : label
}

function addSoftware() {
  const value = software.value.trim().toLowerCase().replace(/\s+/g, ':')
  softwareError.value = ''
  if (!value) {
    return
  }
  if (!SOFTWARE_PATTERN.test(value)) {
    softwareError.value = t('webui.admin.group_settings_panel.software_invalid')
    return
  }
  const name = value.split(':')[0]
  if (form.value.private_software.some((entry) => entry.split(':')[0] === name)) {
    softwareError.value = t('webui.admin.group_settings_panel.software_duplicate', { name: softwareLabel(name) })
    return
  }
  if (form.value.private_software.length >= SOFTWARE_LIMIT) {
    softwareError.value = t('webui.admin.group_settings_panel.software_limit', { max: SOFTWARE_LIMIT })
    return
  }
  form.value.private_software = [...form.value.private_software, value]
  software.value = ''
}

function removeSoftware(entry: string) {
  form.value.private_software = form.value.private_software.filter((item) => item !== entry)
}

function discard() {
  form.value = pick(props.settings)
  softwareError.value = ''
  error.value = ''
}

function submit() {
  if (!dirty.value || !valid.value || save.isPending.value) {
    return
  }
  error.value = ''
  saved.value = false
  save.mutate(
    { ...form.value, private_software: [...form.value.private_software] },
    {
      onSuccess: () => {
        saved.value = true
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, t('webui.admin.group_settings_panel.save_error'))
      },
    },
  )
}

function copyImages() {
  imagesError.value = ''
  images.copy.mutate(undefined, {
    onError: (failure) => {
      imagesError.value = getErrorMessage(failure, t('webui.admin.group_settings_panel.copy_error'))
    },
  })
}

function clearImages() {
  imagesError.value = ''
  images.clear.mutate(undefined, {
    onSuccess: () => {
      clearing.value = false
    },
    onError: (failure) => {
      imagesError.value = getErrorMessage(failure, t('webui.admin.group_settings_panel.clear_error'))
    },
  })
}

watch(
  () => props.settings,
  (value) => {
    if (!save.isPending.value) {
      form.value = pick(value)
    }
  },
)

watch(form, () => (saved.value = false), { deep: true })

const card = 'flex flex-col rounded-[28px] bg-tile p-[22px]'
const row = 'flex items-center gap-3.5 border-t border-line py-3'
const field =
  'h-11 rounded-[12px] border border-edge bg-surface px-3 text-[15px] font-normal tabular-nums aria-[invalid=true]:border-like'
</script>

<template>
  <form class="flex flex-col gap-4" data-group-settings @submit.prevent="submit">
    <div class="grid items-start gap-4 lg:grid-cols-2">
      <div class="flex flex-col gap-4">
        <section :class="card" aria-labelledby="group-settings-general">
          <h2 id="group-settings-general" class="mb-2 text-title">
            {{ t('webui.admin.group_settings_panel.general') }}
          </h2>
          <div :class="row">
            <span class="flex flex-1 flex-col">
              <span class="font-semibold">{{ t('webui.admin.group_settings_panel.groups') }}</span>
              <span class="text-small text-mute">{{ t('webui.admin.group_settings_panel.groups_hint') }}</span>
            </span>
            <AdminSwitch
              :checked="form.enabled"
              :label="t('webui.admin.group_settings_panel.groups')"
              @toggle="form.enabled = !form.enabled"
            />
          </div>
          <label class="flex flex-col gap-1.5 border-t border-line py-3 font-semibold">
            {{ t('webui.admin.group_settings_panel.create_mode') }}
            <select v-model="form.create_mode" :class="selectClass" class="bg-surface font-normal">
              <option v-for="mode in modes" :key="mode.key" :value="mode.key">{{ mode.label }}</option>
            </select>
          </label>
          <div class="grid grid-cols-2 items-end gap-2.5 border-t border-line py-3">
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              {{ t('webui.admin.group_settings_panel.create_max') }}
              <input
                v-model.number="form.create_max"
                type="number"
                min="1"
                max="1000"
                inputmode="numeric"
                :class="field"
                :aria-invalid="!createMaxValid"
              />
            </label>
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              {{ t('webui.admin.group_settings_panel.member_max') }}
              <input
                v-model.number="form.member_max"
                type="number"
                min="0"
                max="1000000"
                inputmode="numeric"
                :class="field"
                :aria-invalid="!memberMaxValid"
              />
            </label>
            <p class="col-span-2 text-small text-mute">
              {{ t('webui.admin.group_settings_panel.limits_hint') }}
            </p>
          </div>
        </section>

        <section :class="card" aria-labelledby="group-settings-federation">
          <h2 id="group-settings-federation" class="mb-2 text-title">
            {{ t('webui.admin.group_settings_panel.federation') }}
          </h2>
          <p v-if="!settings.activitypub" class="mb-2 rounded-[16px] bg-surface px-4 py-3 text-small" role="status">
            {{ t('webui.admin.group_settings_panel.federation_off') }}
          </p>
          <div :class="row">
            <span class="flex flex-1 flex-col">
              <span class="font-semibold">{{ t('webui.admin.group_settings_panel.federate') }}</span>
              <span class="text-small text-mute">
                {{ t('webui.admin.group_settings_panel.federate_hint', { domain: appConfig.domain }) }}
              </span>
            </span>
            <AdminSwitch
              :checked="form.federation"
              :label="t('webui.admin.group_settings_panel.federate')"
              @toggle="form.federation = !form.federation"
            />
          </div>
          <div :class="row">
            <span class="flex flex-1 flex-col">
              <span class="font-semibold">{{ t('webui.admin.group_settings_panel.join_remote') }}</span>
              <span class="text-small text-mute">
                {{ t('webui.admin.group_settings_panel.join_remote_hint') }}
              </span>
            </span>
            <AdminSwitch
              :checked="form.federation_remote"
              :label="t('webui.admin.group_settings_panel.join_remote')"
              @toggle="form.federation_remote = !form.federation_remote"
            />
          </div>
          <div class="flex flex-col gap-2 border-t border-line py-3" data-group-private-software>
            <span class="font-semibold">{{ t('webui.admin.group_settings_panel.private_software') }}</span>
            <span class="text-small text-mute">
              {{ t('webui.admin.group_settings_panel.private_software_hint') }}
            </span>
            <ul
              class="flex flex-wrap gap-1.5"
              :aria-label="t('webui.admin.group_settings_panel.private_software_list')"
            >
              <li
                v-for="entry in form.private_software"
                :key="entry"
                class="inline-flex h-8 items-center gap-1 rounded-full bg-surface pr-1 pl-3 text-small shadow-[inset_0_0_0_1px_var(--color-line)]"
              >
                {{ softwareLabel(entry) }}
                <button
                  type="button"
                  class="flex size-6 items-center justify-center rounded-full hover:bg-tile"
                  :aria-label="t('webui.admin.group_settings_panel.remove_software', { name: softwareLabel(entry) })"
                  @click="removeSoftware(entry)"
                >
                  <AppIcon name="close" :size="14" />
                </button>
              </li>
              <li v-if="!form.private_software.length" class="text-small text-mute">
                {{ t('webui.admin.group_settings_panel.private_software_none') }}
              </li>
            </ul>
            <div class="flex gap-2">
              <input
                v-model="software"
                type="text"
                autocomplete="off"
                spellcheck="false"
                :placeholder="t('webui.admin.group_settings_panel.software_placeholder')"
                :aria-label="t('webui.admin.group_settings_panel.add_software')"
                :class="field"
                class="min-w-0 flex-1"
                @keydown.enter.prevent="addSoftware"
              />
              <button type="button" :class="secondaryButton" @click="addSoftware">{{ t('webui.common.add') }}</button>
            </div>
            <p v-if="softwareError" class="text-small text-like" role="alert">{{ softwareError }}</p>
          </div>
        </section>

        <section :class="card" aria-labelledby="group-settings-notifications">
          <h2 id="group-settings-notifications" class="mb-2 text-title">
            {{ t('webui.admin.group_settings_panel.notifications') }}
          </h2>
          <div :class="row" class="flex-wrap">
            <span class="flex min-w-[220px] flex-1 flex-col">
              <span class="font-semibold">{{ t('webui.admin.group_settings_panel.busy_alerts') }}</span>
              <span class="text-small text-mute">{{ busyHint }}</span>
            </span>
            <AdminChoice
              v-model="form.busy_level"
              :options="BUSY"
              :label="t('webui.admin.group_settings_panel.busy_alerts')"
            />
          </div>
          <div :class="row">
            <span class="flex flex-1 flex-col">
              <span class="font-semibold">{{ t('webui.admin.group_settings_panel.milestones') }}</span>
              <span class="text-small text-mute">{{ t('webui.admin.group_settings_panel.milestones_hint') }}</span>
            </span>
            <AdminSwitch
              :checked="form.milestones"
              :label="t('webui.admin.group_settings_panel.milestones')"
              @toggle="form.milestones = !form.milestones"
            />
          </div>
        </section>
      </div>

      <div class="flex flex-col gap-4">
        <section :class="card" aria-labelledby="group-settings-images" data-group-images>
          <h2 id="group-settings-images" class="text-title">{{ t('webui.admin.group_settings_panel.images') }}</h2>
          <p class="mb-2 text-small text-mute">{{ t('webui.admin.group_settings_panel.images_hint') }}</p>
          <div :class="row" class="flex-wrap">
            <span class="flex min-w-[200px] flex-1 flex-col">
              <span class="font-semibold">{{ t('webui.admin.group_settings_panel.keep_copy') }}</span>
              <span class="text-small text-mute">{{ t('webui.admin.group_settings_panel.keep_copy_hint') }}</span>
            </span>
            <AdminChoice
              v-model="form.images_storage"
              :options="storages"
              :label="t('webui.admin.group_settings_panel.keep_copy')"
            />
          </div>
          <p v-if="!settings.cloud_ready && settings.images_storage !== 'cloud'" class="pb-3 text-small text-mute">
            {{ t('webui.admin.group_settings_panel.cloud_needed') }}
          </p>
          <fieldset :disabled="!copying" class="flex flex-col disabled:opacity-50">
            <legend class="sr-only">{{ t('webui.admin.group_settings_panel.what_to_copy') }}</legend>
            <div :class="row">
              <span class="flex flex-1 flex-col">
                <span class="font-semibold">{{ t('webui.admin.group_settings_panel.avatars') }}</span>
                <span class="text-small text-mute">
                  {{ t('webui.admin.group_settings_panel.avatars_hint') }}
                </span>
              </span>
              <AdminSwitch
                :checked="form.images_avatars"
                :disabled="!copying"
                :label="t('webui.admin.group_settings_panel.avatars')"
                @toggle="form.images_avatars = !form.images_avatars"
              />
            </div>
            <div :class="row">
              <span class="flex flex-1 flex-col">
                <span class="font-semibold">{{ t('webui.admin.group_settings_panel.photos') }}</span>
                <span class="text-small text-mute">{{ t('webui.admin.group_settings_panel.photos_hint') }}</span>
              </span>
              <AdminSwitch
                :checked="form.images_photos"
                :disabled="!copying"
                :label="t('webui.admin.group_settings_panel.photos')"
                @toggle="form.images_photos = !form.images_photos"
              />
            </div>
            <div :class="row">
              <span class="flex flex-1 flex-col">
                <span class="font-semibold">{{ t('webui.admin.group_settings_panel.links') }}</span>
                <span class="text-small text-mute">{{ t('webui.admin.group_settings_panel.links_hint') }}</span>
              </span>
              <AdminSwitch
                :checked="form.images_links"
                :disabled="!copying"
                :label="t('webui.admin.group_settings_panel.links')"
                @toggle="form.images_links = !form.images_links"
              />
            </div>
            <div class="flex flex-col gap-2 border-t border-line py-3">
              <span class="flex flex-col">
                <span class="font-semibold">{{ t('webui.admin.group_settings_panel.keep_days') }}</span>
                <span class="text-small text-mute">
                  {{ t('webui.admin.group_settings_panel.keep_days_hint') }}
                </span>
              </span>
              <AdminChoice
                v-model="form.images_keep_days"
                :options="KEEP"
                :label="t('webui.admin.group_settings_panel.keep_days')"
              />
            </div>
          </fieldset>

          <div
            class="grid grid-cols-3 gap-2 border-t border-line pt-3"
            :aria-label="t('webui.admin.group_settings_panel.copies')"
            role="group"
          >
            <div class="flex flex-col gap-0.5 rounded-[16px] bg-surface px-3.5 py-3">
              <b class="font-display text-[18px] tabular-nums">{{ formatCount(stats.count) }}</b>
              <span class="text-caption text-mute">{{ t('webui.admin.group_settings_panel.images_kept') }}</span>
            </div>
            <div class="flex flex-col gap-0.5 rounded-[16px] bg-surface px-3.5 py-3">
              <b class="font-display text-[18px] tabular-nums">{{ formatBytes(stats.bytes) }}</b>
              <span class="text-caption text-mute">{{ where }}</span>
            </div>
            <div class="flex flex-col gap-0.5 rounded-[16px] bg-surface px-3.5 py-3">
              <b class="font-display text-[18px] tabular-nums">{{ formatCount(stats.failed) }}</b>
              <span class="text-caption text-mute">{{ t('webui.admin.group_settings_panel.could_not_copy') }}</span>
            </div>
          </div>
          <div class="flex flex-wrap items-center gap-2 pt-3">
            <button
              type="button"
              :class="secondaryButton"
              :disabled="dirty || busyImages || settings.images_storage === 'off'"
              @click="copyImages"
            >
              {{ t('webui.admin.group_settings_panel.copy_existing') }}
            </button>
            <button
              type="button"
              :class="secondaryButton"
              :disabled="dirty || busyImages || stats.count + stats.failed === 0"
              @click="((imagesError = ''), (clearing = true))"
            >
              {{ t('webui.admin.group_settings_panel.clear_copies') }}
            </button>
            <span v-if="stats.state" class="text-small text-ink-soft" role="status">
              {{
                stats.state === 'copying'
                  ? t('webui.admin.group_settings_panel.state_copying')
                  : t('webui.admin.group_settings_panel.state_clearing')
              }}
            </span>
            <span v-else-if="dirty" class="text-small text-mute">
              {{ t('webui.admin.group_settings_panel.save_first') }}
            </span>
          </div>
          <p v-if="imagesError && !clearing" class="pt-2 text-small text-like" role="alert">{{ imagesError }}</p>
          <p class="pt-3 text-small text-mute">
            {{ t('webui.admin.group_settings_panel.copies_note') }}
          </p>
        </section>
      </div>
    </div>

    <div class="flex flex-wrap items-center justify-end gap-2.5">
      <p v-if="error" class="mr-auto text-small text-like" role="alert">{{ error }}</p>
      <p v-else-if="saved" class="mr-auto text-small text-ink-soft" role="status">{{ t('webui.common.saved') }}</p>
      <button type="button" :class="secondaryButton" :disabled="!dirty || save.isPending.value" @click="discard">
        {{ t('webui.common.discard') }}
      </button>
      <button type="submit" :class="primaryButton" :disabled="!dirty || !valid || save.isPending.value">
        {{ save.isPending.value ? t('webui.common.saving') : t('webui.common.save_changes') }}
      </button>
    </div>

    <ConfirmModal
      v-if="clearing"
      :title="t('webui.admin.group_settings_panel.clear_title')"
      :body="clearBody"
      :confirm-label="t('webui.admin.group_settings_panel.clear_copies')"
      :pending-label="t('webui.admin.group_settings_panel.clearing')"
      tone="danger"
      :pending="images.clear.isPending.value"
      :error="imagesError"
      @confirm="clearImages"
      @close="clearing = false"
    />
  </form>
</template>
