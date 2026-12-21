<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { keys } from '@/api/keys'
import {
  fetchTranslationConfig,
  updateTranslationConfig,
  type TranslationAuto,
  type TranslationConfig,
} from '@/api/translation'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { useSettingsResource } from '@/composables/useSettings'
import { languageName, languageOptions } from '@/lib/languages'
import {
  deleteAllDownloads,
  deleteDownloads,
  listDownloads,
  setTranslationSource,
  type DownloadedModel,
} from '@/lib/translate/bergamot'
import { formatBytes } from '@/utils/format'

const { t } = useI18n()

const queryClient = useQueryClient()
const resource = useSettingsResource<TranslationConfig, { languages?: string[]; auto?: TranslationAuto }>({
  section: 'translation',
  fetch: fetchTranslationConfig,
  update: updateTranslationConfig,
  onSaved: (data) => queryClient.setQueryData(keys.translation(), data),
})

const AUTO = computed<{ value: TranslationAuto; label: string }[]>(() => [
  { value: 'nowhere', label: t('webui.settings.translation.auto_nowhere') },
  { value: 'captions', label: t('webui.settings.shared.captions') },
  { value: 'everywhere', label: t('webui.settings.translation.auto_everywhere') },
])

const data = computed(() => resource.data.value)
const languages = computed(() => data.value?.languages ?? [])
const addable = computed(() =>
  languageOptions([], true).filter(
    (option) => option.value !== data.value?.interface && !languages.value.includes(option.value),
  ),
)
const source = computed(() => (data.value?.source === 'mozilla' ? 'Mozilla' : location.host))

const downloads = ref<DownloadedModel[] | null>(null)
const removing = ref(false)
const total = computed(() => (downloads.value ?? []).reduce((sum, model) => sum + model.bytes, 0))

function pairLabel(model: DownloadedModel): string {
  if (model.key === 'engine') {
    return t('webui.settings.translation.engine')
  }
  if (model.from && model.to) {
    return t('webui.settings.translation.language_pair', { from: languageName(model.from), to: languageName(model.to) })
  }
  return t('webui.settings.translation.older_files')
}

function detail(model: DownloadedModel): string {
  const when =
    model.key === 'engine'
      ? t('webui.settings.translation.shared_by_all')
      : model.downloadedAt
        ? t('webui.settings.translation.downloaded', {
            date: new Date(model.downloadedAt).toLocaleDateString(undefined, { month: 'short', day: 'numeric' }),
          })
        : ''
  return [formatBytes(model.bytes), when].filter(Boolean).join(' · ')
}

async function refresh() {
  downloads.value = await listDownloads().catch(() => [])
}

async function remove(model: DownloadedModel) {
  removing.value = true
  await deleteDownloads(model.hashes).catch(() => null)
  await refresh()
  removing.value = false
}

async function removeAll() {
  removing.value = true
  await deleteAllDownloads().catch(() => null)
  await refresh()
  removing.value = false
}

function addLanguage(event: Event) {
  const select = event.target as HTMLSelectElement
  const code = select.value
  select.value = ''
  if (code) {
    resource.save({ languages: [...languages.value, code] })
  }
}

function removeLanguage(code: string) {
  resource.save({ languages: languages.value.filter((item) => item !== code) })
}

onMounted(async () => {
  const config = await resource.query.refetch().then((result) => result.data)
  if (config) {
    setTranslationSource(config.source)
  }
  await refresh()
})

const chip = 'inline-flex h-[34px] items-center gap-1.5 rounded-full bg-tile pr-3 pl-3.5 text-[14px] font-semibold'
</script>

<template>
  <SettingsPage page="Translation" :title="t('webui.settings.translation.title')" :status="resource.status.value">
    <SettingsSkeleton v-if="resource.query.isPending.value" :rows="3" :avatars="false" />
    <SettingsLoadError v-else-if="resource.query.isError.value" @retry="resource.query.refetch()" />
    <p v-else-if="data && !data.enabled" class="rounded-2xl bg-tile px-4 py-3.5 text-[14px] leading-[1.45]">
      {{ t('webui.settings.translation.disabled') }}
    </p>
    <div v-else-if="data" class="flex flex-col gap-6" data-translation-settings>
      <div class="flex gap-2.5 rounded-2xl bg-tile px-4 py-3.5 text-[13.5px] leading-[1.45]">
        <AppIcon name="information-circle-outline" :size="17" class="mt-px shrink-0" />
        <span>
          {{ t('webui.settings.translation.how_it_works', { source }) }}
        </span>
      </div>

      <FormField :label="t('webui.settings.translation.languages_read')" for="translation-add-language">
        <div class="flex flex-wrap gap-2" data-read-languages>
          <span :class="chip" class="pr-3.5">
            {{ t('webui.settings.translation.interface_chip', { language: languageName(data.interface) }) }}
          </span>
          <span v-for="code in languages" :key="code" :class="chip">
            {{ languageName(code) }}
            <button
              type="button"
              class="-mr-1 flex size-6 items-center justify-center rounded-full hover:bg-hover"
              :aria-label="t('webui.settings.translation.remove_language', { language: languageName(code) })"
              @click="removeLanguage(code)"
            >
              <AppIcon name="close" :size="14" />
            </button>
          </span>
          <label
            class="relative inline-flex h-[34px] cursor-pointer items-center gap-1.5 rounded-full px-3.5 text-[14px] font-semibold ring-1 ring-edge ring-inset focus-within:ring-2 focus-within:ring-accent"
          >
            <AppIcon name="add" :size="16" />
            {{ t('webui.settings.translation.add_language') }}
            <select
              id="translation-add-language"
              :aria-label="t('webui.settings.translation.add_language')"
              class="absolute inset-0 cursor-pointer opacity-0"
              data-add-language
              @change="addLanguage"
            >
              <option value="">{{ t('webui.settings.translation.add_language') }}</option>
              <option v-for="option in addable" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
          </label>
        </div>
        <span class="text-caption leading-[1.45] text-mute">
          {{ t('webui.settings.translation.languages_read_hint') }}
        </span>
      </FormField>

      <FormField :label="t('webui.settings.translation.translate_auto')" for="translation-auto">
        <div
          id="translation-auto"
          role="radiogroup"
          :aria-label="t('webui.settings.translation.translate_auto')"
          class="flex flex-wrap gap-1.5"
        >
          <button
            v-for="option in AUTO"
            :key="option.value"
            type="button"
            role="radio"
            :aria-checked="data.auto === option.value"
            class="inline-flex h-9 items-center rounded-full px-4 text-[14px] font-semibold"
            :class="data.auto === option.value ? 'bg-ink text-bg' : 'bg-tile hover:bg-hover'"
            @click="resource.save({ auto: option.value })"
          >
            {{ option.label }}
          </button>
        </div>
        <span class="text-caption leading-[1.45] text-mute">
          {{ t('webui.settings.translation.translate_auto_hint') }}
        </span>
      </FormField>

      <FormField :label="t('webui.settings.translation.downloaded_to_device')" for="translation-downloads">
        <p v-if="downloads && !downloads.length" class="text-[14px] text-mute">
          {{ t('webui.settings.translation.downloads_empty') }}
        </p>
        <div v-else-if="downloads" id="translation-downloads" class="flex flex-col" data-downloads>
          <div
            v-for="model in downloads"
            :key="model.key"
            class="flex items-center gap-3 border-t border-line py-3"
            data-download-row
          >
            <span class="flex min-w-0 flex-1 flex-col gap-0.5">
              <span class="text-[14.5px] font-semibold">{{ pairLabel(model) }}</span>
              <span class="text-caption text-mute">{{ detail(model) }}</span>
            </span>
            <button
              type="button"
              class="flex size-9 items-center justify-center rounded-full hover:bg-hover disabled:opacity-50"
              :aria-label="t('webui.settings.translation.delete_label', { label: pairLabel(model) })"
              :disabled="removing"
              @click="remove(model)"
            >
              <AppIcon name="trash-outline" :size="18" />
            </button>
          </div>
          <div class="flex items-center justify-between border-t border-line pt-3">
            <span class="text-[13px] text-mute">
              {{ t('webui.settings.translation.size_on_device', { size: formatBytes(total) }) }}
            </span>
            <button
              type="button"
              class="text-[14px] font-semibold text-like disabled:opacity-50"
              :disabled="removing"
              @click="removeAll"
            >
              {{ t('webui.settings.translation.delete_all') }}
            </button>
          </div>
        </div>
      </FormField>
    </div>
  </SettingsPage>
</template>
