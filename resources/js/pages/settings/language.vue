<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { fetchAccountSettings, updateAccountSettings } from '@/api/settings'
import FormField from '@/components/FormField.vue'
import SelectInput from '@/components/Settings/SelectInput.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import { useSettingsResource } from '@/composables/useSettings'
import { setLocale } from '@/i18n'
import { getValidationErrors } from '@/lib/http'
import { languageName, languageOptions, localeLanguage } from '@/lib/languages'

const { t } = useI18n()

const account = useSettingsResource({
  section: 'account',
  fetch: fetchAccountSettings,
  update: updateAccountSettings,
  invalidateSession: true,
  onSaved: (saved) => {
    if (saved.language) {
      void setLocale(saved.language)
    }
  },
})

const language = ref('')
const postLanguage = ref('')

watch(
  () => account.data.value,
  (value) => {
    language.value = value?.language ?? ''
    postLanguage.value = value?.post_language ?? ''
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
const interfaceLanguage = computed(() => languageName(localeLanguage(language.value)))
const postOptions = computed(() => [
  {
    value: '',
    label: interfaceLanguage.value
      ? t('webui.settings.language.same_as_above_named', { language: interfaceLanguage.value })
      : t('webui.settings.language.same_as_above'),
  },
  ...languageOptions([account.data.value?.post_language], true),
])
const errors = computed(() => getValidationErrors(account.mutation.error.value))
const error = computed(() => errors.value.language?.[0] ?? errors.value.post_language?.[0] ?? '')

function onChange(value: string) {
  language.value = value
  if (value && value !== account.data.value?.language) {
    account.save({ language: value })
  }
}

function onPostChange(value: string) {
  postLanguage.value = value
  if (value !== (account.data.value?.post_language ?? '')) {
    account.save({ post_language: value || null })
  }
}
</script>

<template>
  <SettingsPage page="Language" :title="t('webui.common.language')" :status="error ? null : account.status.value">
    <SettingsSkeleton v-if="account.query.isPending.value" :rows="2" :avatars="false" />
    <SettingsLoadError v-else-if="account.query.isError.value" @retry="account.query.refetch()" />
    <div v-else class="flex flex-col gap-6">
      <FormField :label="t('webui.common.language')" for="settings-language" :error="errors.language?.[0]">
        <SelectInput id="settings-language" :model-value="language" :options="options" @update:model-value="onChange" />
        <span class="text-caption text-mute">{{ t('webui.settings.language.interface_hint') }}</span>
      </FormField>
      <FormField
        :label="t('webui.settings.language.post_language')"
        for="settings-post-language"
        :error="errors.post_language?.[0]"
      >
        <SelectInput
          id="settings-post-language"
          :model-value="postLanguage"
          :options="postOptions"
          @update:model-value="onPostChange"
        />
        <span class="text-caption leading-[1.45] text-mute">
          {{ t('webui.settings.language.post_language_hint') }}
        </span>
      </FormField>
    </div>
  </SettingsPage>
</template>
