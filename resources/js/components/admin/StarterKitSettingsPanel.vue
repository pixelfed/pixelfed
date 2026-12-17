<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import AppIcon from '@/components/AppIcon.vue'
import { useStarterKitSettings, useUnblockStarterKitServer } from '@/composables/useAdminContent'
import { getErrorMessage } from '@/lib/http'
import type { StarterKitCreateMode, StarterKitSettings, StarterKitSettingsInput } from '@/types/admin'
import { primaryButton, secondaryButton, selectClass } from '@/utils/form'

const props = defineProps<{
  settings: StarterKitSettings
}>()

const save = useStarterKitSettings()
const unblock = useUnblockStarterKitServer()
const form = ref<StarterKitSettingsInput>(pick(props.settings))
const error = ref('')
const unblockError = ref('')
const saved = ref(false)

const modes = computed<{ key: StarterKitCreateMode; label: string }[]>(() => [
  { key: 'everyone', label: 'Everyone' },
  { key: 'established', label: `Accounts older than ${props.settings.established_days} days` },
  { key: 'staff', label: 'Staff only' },
  { key: 'nobody', label: 'Nobody' },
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
        error.value = getErrorMessage(failure, 'The settings could not be saved.')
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
      unblockError.value = getErrorMessage(failure, `${domain} could not be unblocked.`)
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
    <h2 id="kit-settings-title" class="mb-2 text-title">Starter kit settings</h2>

    <div class="flex items-center gap-3.5 border-t border-line py-3">
      <span class="flex flex-1 flex-col">
        <span class="font-semibold">Starter kits</span>
        <span class="text-small text-mute">Turn off to hide kits everywhere</span>
      </span>
      <AdminSwitch :checked="form.enabled" label="Starter kits" @toggle="form.enabled = !form.enabled" />
    </div>

    <div class="flex items-center gap-3.5 border-t border-line py-3" data-kit-remote-switch>
      <span class="flex flex-1 flex-col">
        <span class="font-semibold">Kits from other servers</span>
        <span class="text-small text-mute">Let people open starter kits from other servers here</span>
      </span>
      <AdminSwitch :checked="form.remote" label="Kits from other servers" @toggle="form.remote = !form.remote" />
    </div>

    <div
      v-if="settings.blocked_servers.length"
      class="flex flex-col gap-2 border-t border-line py-3"
      data-kit-blocked-servers
    >
      <span class="text-small font-semibold">Kits from these servers can't be opened</span>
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
            :aria-label="`Unblock ${domain}`"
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
      Who can make kits
      <select v-model="form.create_mode" :class="selectClass" class="bg-surface font-normal">
        <option v-for="mode in modes" :key="mode.key" :value="mode.key">{{ mode.label }}</option>
      </select>
    </label>

    <div class="grid grid-cols-2 items-end gap-2.5 border-t border-line py-3">
      <label class="flex flex-col gap-1.5 text-small font-semibold">
        Kits per person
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
        People per kit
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
        Kits people already made stay as they are if you lower these. People per kit can be up to
        {{ settings.items_ceiling }}.
      </p>
    </div>

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-line pt-3.5">
      <p v-if="error" class="mr-auto text-small text-like" role="alert">{{ error }}</p>
      <p v-else-if="saved" class="mr-auto text-small text-ink-soft" role="status">Saved.</p>
      <button v-if="dirty" type="button" :class="secondaryButton" :disabled="save.isPending.value" @click="discard">
        Discard
      </button>
      <button type="submit" :class="primaryButton" :disabled="!dirty || !valid || save.isPending.value">
        {{ save.isPending.value ? 'Saving' : 'Save' }}
      </button>
    </div>
  </form>
</template>
