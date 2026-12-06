<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { fetchAccountSettings, updateAccountSettings } from '@/api/settings'
import FormField from '@/components/FormField.vue'
import SelectInput from '@/components/Settings/SelectInput.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import { useSettingsResource } from '@/composables/useSettings'
import { getValidationErrors } from '@/lib/http'

const account = useSettingsResource({
  section: 'account',
  fetch: fetchAccountSettings,
  update: updateAccountSettings,
  invalidateSession: true,
})

const language = ref('')

watch(
  () => account.data.value?.language,
  (value) => {
    language.value = value ?? ''
  },
  { immediate: true },
)

const options = computed(() =>
  (account.data.value?.languages ?? []).map((option) => ({
    value: option.code,
    label:
      option.native_name && option.native_name !== option.name ? `${option.native_name} (${option.name})` : option.name,
  })),
)
const error = computed(() => getValidationErrors(account.mutation.error.value).language?.[0] ?? '')

function onChange(value: string) {
  language.value = value
  if (value && value !== account.data.value?.language) {
    account.save({ language: value })
  }
}
</script>

<template>
  <SettingsPage page="Language" title="Language" :status="error ? null : account.status.value">
    <SettingsSkeleton v-if="account.query.isPending.value" :rows="1" :avatars="false" />
    <SettingsLoadError v-else-if="account.query.isError.value" @retry="account.query.refetch()" />
    <FormField v-else label="Language" for="settings-language" :error="error">
      <SelectInput id="settings-language" :model-value="language" :options="options" @update:model-value="onChange" />
    </FormField>
  </SettingsPage>
</template>
