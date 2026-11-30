<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { keys } from '@/api/keys'
import { addAlias, fetchAliases, removeAlias } from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsNotice from '@/components/Settings/SettingsNotice.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { AccountAlias, AliasSettings } from '@/types/settings'
import { timeAgo } from '@/utils/format'
import { inputClass, primaryButton, secondaryButton } from '@/utils/form'

const queryClient = useQueryClient()

const query = useQuery({
  queryKey: keys.settings('aliases'),
  queryFn: fetchAliases,
})

const acct = ref('')
const pending = ref<AccountAlias | null>(null)

function store(data: AliasSettings) {
  queryClient.setQueryData(keys.settings('aliases'), data)
  queryClient.invalidateQueries({ queryKey: keys.settings('migration') })
}

const add = useMutation({
  mutationFn: addAlias,
  onSuccess: (data) => {
    store(data)
    acct.value = ''
  },
})

const remove = useMutation({
  mutationFn: (alias: AccountAlias) => removeAlias(alias.id),
  onSuccess: (data) => {
    store(data)
    pending.value = null
  },
})

const settings = computed(() => query.data.value)
const full = computed(() => !!settings.value && settings.value.aliases.length >= settings.value.limit)
const addError = computed(() => {
  const errors = getValidationErrors(add.error.value)
  return errors.acct?.[0] ?? (add.isError.value ? getErrorMessage(add.error.value) : '')
})

function submit() {
  if (acct.value.trim() && !add.isPending.value) {
    add.mutate(acct.value.trim())
  }
}

function ask(alias: AccountAlias) {
  remove.reset()
  pending.value = alias
}

function confirmRemove() {
  if (pending.value) {
    remove.mutate(pending.value)
  }
}
</script>

<template>
  <SettingsPage
    page="Account"
    title="Account aliases"
    description="Moving here from another account? Add your old account as an alias first, then start the move from your old account."
    :back="{ to: { name: 'settings' }, label: 'Account' }"
  >
    <SettingsSkeleton v-if="query.isPending.value" :rows="2" />
    <SettingsLoadError v-else-if="query.isError.value" @retry="query.refetch()" />

    <SettingsNotice v-else-if="settings && !settings.enabled">
      <p>Account aliases aren't available because federation is turned off on this server.</p>
    </SettingsNotice>

    <template v-else-if="settings">
      <form aria-label="Add an alias" @submit.prevent="submit">
        <FormField label="Old account" for="alias-acct" :error="addError">
          <div class="flex items-center gap-3">
            <input
              id="alias-acct"
              v-model="acct"
              type="text"
              autocapitalize="off"
              autocomplete="off"
              spellcheck="false"
              placeholder="username@example.social"
              :disabled="full"
              :class="[inputClass, 'min-w-0 flex-1']"
            />
            <button type="submit" :class="primaryButton" :disabled="full || !acct.trim() || add.isPending.value">
              {{ add.isPending.value ? 'Adding' : 'Add' }}
            </button>
          </div>
        </FormField>
      </form>
      <p class="-mt-3 text-caption text-mute">
        {{
          full
            ? `You can add up to ${settings.limit} aliases.`
            : `${settings.aliases.length} of ${settings.limit} aliases used.`
        }}
      </p>

      <p v-if="settings.aliases.length === 0" class="py-2 text-mute">No aliases yet.</p>
      <ul v-else class="flex flex-col divide-y divide-line border-y border-line">
        <li v-for="alias in settings.aliases" :key="alias.id" class="flex min-h-[64px] items-center gap-3 py-2">
          <AppIcon name="link-outline" :size="22" class="shrink-0 text-mute" />
          <div class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span class="truncate text-[15px] font-semibold">{{ alias.acct }}</span>
            <span class="truncate text-caption text-mute">Added {{ timeAgo(alias.created_at) }}</span>
          </div>
          <button type="button" :class="secondaryButton" @click="ask(alias)">Remove</button>
        </li>
      </ul>
    </template>
  </SettingsPage>

  <ConfirmModal
    v-if="pending"
    title="Remove alias"
    :body="`${pending.acct} will no longer be linked to this account. If this account was moved to it, that redirect is removed too.`"
    confirm-label="Remove"
    pending-label="Removing"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="confirmRemove"
    @close="pending = null"
  />
</template>
