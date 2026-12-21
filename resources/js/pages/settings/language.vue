<script setup lang="ts">
import { computed, ref, watch } from 'vue'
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
  { value: '', label: interfaceLanguage.value ? `Same as above (${interfaceLanguage.value})` : 'Same as above' },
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
  <SettingsPage page="Language" title="Language" :status="error ? null : account.status.value">
    <SettingsSkeleton v-if="account.query.isPending.value" :rows="2" :avatars="false" />
    <SettingsLoadError v-else-if="account.query.isError.value" @retry="account.query.refetch()" />
    <div v-else class="flex flex-col gap-6">
      <FormField label="Language" for="settings-language" :error="errors.language?.[0]">
        <SelectInput id="settings-language" :model-value="language" :options="options" @update:model-value="onChange" />
        <span class="text-caption text-mute">The language Pixelfed uses for you.</span>
      </FormField>
      <FormField label="Posts I write are in" for="settings-post-language" :error="errors.post_language?.[0]">
        <SelectInput
          id="settings-post-language"
          :model-value="postLanguage"
          :options="postOptions"
          @update:model-value="onPostChange"
        />
        <span class="text-caption leading-[1.45] text-mute">
          New posts, comments and messages start in this language. You can change it on each post, and Pixelfed switches
          it when your text is clearly another language.
        </span>
      </FormField>
    </div>
  </SettingsPage>
</template>
