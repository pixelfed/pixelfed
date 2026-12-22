<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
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

const { t } = useI18n()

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
    page="Account aliases"
    :title="t('webui.settings.aliases.title')"
    :description="t('webui.settings.aliases.description')"
  >
    <SettingsSkeleton v-if="query.isPending.value" :rows="2" />
    <SettingsLoadError v-else-if="query.isError.value" @retry="query.refetch()" />

    <SettingsNotice v-else-if="settings && !settings.enabled">
      <p>{{ t('webui.settings.aliases.disabled') }}</p>
    </SettingsNotice>

    <template v-else-if="settings">
      <form :aria-label="t('webui.settings.aliases.add_alias')" @submit.prevent="submit">
        <FormField :label="t('webui.settings.aliases.old_account')" for="alias-acct" :error="addError">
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
              {{ add.isPending.value ? t('webui.common.adding') : t('webui.common.add') }}
            </button>
          </div>
        </FormField>
      </form>
      <p class="-mt-3 text-caption text-mute">
        {{
          full
            ? t('webui.settings.aliases.limit_reached', { limit: settings.limit })
            : t('webui.settings.aliases.usage', { count: settings.aliases.length, limit: settings.limit })
        }}
      </p>

      <p v-if="settings.aliases.length === 0" class="py-2 text-mute">{{ t('webui.settings.aliases.empty') }}</p>
      <ul v-else class="flex flex-col divide-y divide-line border-y border-line">
        <li v-for="alias in settings.aliases" :key="alias.id" class="flex min-h-[64px] items-center gap-3 py-2">
          <AppIcon name="link-outline" :size="22" class="shrink-0 text-mute" />
          <div class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span class="truncate text-[15px] font-semibold">{{ alias.acct }}</span>
            <span class="truncate text-caption text-mute">
              {{ t('webui.settings.aliases.added_time', { time: timeAgo(alias.created_at) }) }}
            </span>
          </div>
          <button type="button" :class="secondaryButton" @click="ask(alias)">{{ t('webui.common.remove') }}</button>
        </li>
      </ul>
    </template>
  </SettingsPage>

  <ConfirmModal
    v-if="pending"
    :title="t('webui.settings.aliases.remove_title')"
    :body="t('webui.settings.aliases.remove_body', { acct: pending.acct })"
    :confirm-label="t('webui.common.remove')"
    :pending-label="t('webui.common.removing')"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="confirmRemove"
    @close="pending = null"
  />
</template>
