<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import AppIcon from '@/components/AppIcon.vue'
import { useStarterKitSettings, useUnblockStarterKitServer } from '@/composables/useAdminContent'
import { getErrorMessage } from '@/lib/http'
import type { StarterKitCreateMode, StarterKitSettings, StarterKitSettingsInput } from '@/types/admin'
import { primaryButton, secondaryButton, selectClass } from '@/utils/form'

const props = defineProps<{
  settings: StarterKitSettings
}>()

const { t } = useI18n()
const save = useStarterKitSettings()
const unblock = useUnblockStarterKitServer()
const form = ref<StarterKitSettingsInput>(pick(props.settings))
const error = ref('')
const unblockError = ref('')
const saved = ref(false)

const modes = computed<{ key: StarterKitCreateMode; label: string }[]>(() => [
  { key: 'everyone', label: t('webui.admin.starter_kit_settings_panel.mode_everyone') },
  {
    key: 'established',
    label: t('webui.admin.starter_kit_settings_panel.mode_established', { count: props.settings.established_days }),
  },
  { key: 'staff', label: t('webui.admin.starter_kit_settings_panel.mode_staff') },
  { key: 'nobody', label: t('webui.admin.starter_kit_settings_panel.mode_nobody') },
])

const perPersonValid = computed(
  () =>
    Number.isInteger(form.value.max_per_account) &&
    form.value.max_per_account >= 1 &&
    form.value.max_per_account <= 100,
)
const itemsValid = computed(
  () =>
    Number.isInteger(form.value.max_items) &&
    form.value.max_items >= 1 &&
    form.value.max_items <= props.settings.items_ceiling,
)
const dirty = computed(() => JSON.stringify(form.value) !== JSON.stringify(pick(props.settings)))
const valid = computed(() => perPersonValid.value && itemsValid.value)

function pick(value: StarterKitSettings): StarterKitSettingsInput {
  return {
    enabled: value.enabled,
    remote: value.remote,
    create_mode: value.create_mode,
    max_per_account: value.max_per_account,
    max_items: value.max_items,
  }
}

function discard() {
  form.value = pick(props.settings)
  error.value = ''
}

function submit() {
  if (!dirty.value || !valid.value || save.isPending.value) {
    return
  }
  error.value = ''
  saved.value = false
  save.mutate(
    { ...form.value },
    {
      onSuccess: () => {
        saved.value = true
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, t('webui.admin.starter_kit_settings_panel.save_failed'))
      },
    },
  )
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

function unblockServer(domain: string) {
  if (unblock.isPending.value) {
    return
  }
  unblockError.value = ''
  unblock.mutate(domain, {
    onError: (failure) => {
      unblockError.value = getErrorMessage(
        failure,
        t('webui.admin.starter_kit_settings_panel.unblock_failed', { domain }),
      )
    },
  })
}

const field =
  'h-11 w-full rounded-[12px] border border-edge bg-surface px-3 text-[15px] font-normal tabular-nums aria-[invalid=true]:border-like'
</script>

<template>
  <form
    class="flex flex-col rounded-[28px] bg-tile p-[22px]"
    aria-labelledby="kit-settings-title"
    data-kit-settings
    @submit.prevent="submit"
  >
    <h2 id="kit-settings-title" class="mb-2 text-title">{{ t('webui.admin.starter_kit_settings_panel.title') }}</h2>

    <div class="flex items-center gap-3.5 border-t border-line py-3">
      <span class="flex flex-1 flex-col">
        <span class="font-semibold">{{ t('webui.admin.starter_kit_settings_panel.enabled_label') }}</span>
        <span class="text-small text-mute">{{ t('webui.admin.starter_kit_settings_panel.enabled_hint') }}</span>
      </span>
      <AdminSwitch
        :checked="form.enabled"
        :label="t('webui.admin.starter_kit_settings_panel.enabled_label')"
        @toggle="form.enabled = !form.enabled"
      />
    </div>

    <div class="flex items-center gap-3.5 border-t border-line py-3" data-kit-remote-switch>
      <span class="flex flex-1 flex-col">
        <span class="font-semibold">{{ t('webui.admin.starter_kit_settings_panel.remote_label') }}</span>
        <span class="text-small text-mute">{{ t('webui.admin.starter_kit_settings_panel.remote_hint') }}</span>
      </span>
      <AdminSwitch
        :checked="form.remote"
        :label="t('webui.admin.starter_kit_settings_panel.remote_label')"
        @toggle="form.remote = !form.remote"
      />
    </div>

    <div
      v-if="settings.blocked_servers.length"
      class="flex flex-col gap-2 border-t border-line py-3"
      data-kit-blocked-servers
    >
      <span class="text-small font-semibold">{{ t('webui.admin.starter_kit_settings_panel.blocked_servers') }}</span>
      <ul class="flex flex-wrap gap-1.5">
        <li
          v-for="domain in settings.blocked_servers"
          :key="domain"
          class="inline-flex h-8 items-center gap-1 rounded-full bg-surface pr-1 pl-3 text-small shadow-[inset_0_0_0_1px_var(--color-line)]"
        >
          {{ domain }}
          <button
            type="button"
            class="flex size-6 items-center justify-center rounded-full text-mute hover:bg-tile hover:text-ink"
            :aria-label="t('webui.admin.starter_kit_settings_panel.unblock_label', { domain })"
            :disabled="unblock.isPending.value"
            @click="unblockServer(domain)"
          >
            <AppIcon name="close" :size="14" />
          </button>
        </li>
      </ul>
      <p v-if="unblockError" class="text-small text-like" role="alert">{{ unblockError }}</p>
    </div>

    <label class="flex flex-col gap-1.5 border-t border-line py-3 font-semibold">
      {{ t('webui.admin.starter_kit_settings_panel.create_mode_label') }}
      <select v-model="form.create_mode" :class="selectClass" class="bg-surface font-normal">
        <option v-for="mode in modes" :key="mode.key" :value="mode.key">{{ mode.label }}</option>
      </select>
    </label>

    <div class="grid grid-cols-2 items-end gap-2.5 border-t border-line py-3">
      <label class="flex flex-col gap-1.5 text-small font-semibold">
        {{ t('webui.admin.starter_kit_settings_panel.per_person_label') }}
        <input
          v-model.number="form.max_per_account"
          type="number"
          min="1"
          max="100"
          inputmode="numeric"
          :class="field"
          :aria-invalid="!perPersonValid"
        />
      </label>
      <label class="flex flex-col gap-1.5 text-small font-semibold">
        {{ t('webui.admin.starter_kit_settings_panel.per_kit_label') }}
        <input
          v-model.number="form.max_items"
          type="number"
          min="1"
          :max="settings.items_ceiling"
          inputmode="numeric"
          :class="field"
          :aria-invalid="!itemsValid"
        />
      </label>
      <p class="col-span-2 text-small text-mute">
        {{ t('webui.admin.starter_kit_settings_panel.limits_hint', { max: settings.items_ceiling }) }}
      </p>
    </div>

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-line pt-3.5">
      <p v-if="error" class="mr-auto text-small text-like" role="alert">{{ error }}</p>
      <p v-else-if="saved" class="mr-auto text-small text-ink-soft" role="status">{{ t('webui.common.saved') }}</p>
      <button v-if="dirty" type="button" :class="secondaryButton" :disabled="save.isPending.value" @click="discard">
        {{ t('webui.common.discard') }}
      </button>
      <button type="submit" :class="primaryButton" :disabled="!dirty || !valid || save.isPending.value">
        {{ save.isPending.value ? t('webui.common.saving') : t('webui.common.save') }}
      </button>
    </div>
  </form>
</template>
