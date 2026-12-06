<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { keys } from '@/api/keys'
import { deleteAvatar, fetchAccountSettings, updateAccountSettings } from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import FormField from '@/components/FormField.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SelectInput from '@/components/Settings/SelectInput.vue'
import SettingsLinkRow from '@/components/Settings/SettingsLinkRow.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useLayout } from '@/composables/useLayout'
import { useUpdateProfile } from '@/composables/useProfileSettings'
import { useSession } from '@/composables/useSession'
import { useSettingsResource } from '@/composables/useSettings'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import { formatBytes } from '@/utils/format'
import { inputClass, textareaClass } from '@/utils/form'

const { active } = useLayout()
const { user } = useSession()
const { limits } = useSiteConfig()
const update = useUpdateProfile()
const queryClient = useQueryClient()
const account = useSettingsResource({
  section: 'account',
  fetch: fetchAccountSettings,
  update: updateAccountSettings,
  invalidateSession: true,
})

const form = reactive({
  display_name: '',
  website: '',
  note: '',
  locked: false,
})
const extras = reactive({
  pronouns: [] as string[],
  language: '',
})
const pronounPick = ref('')
const avatarFile = ref<File | null>(null)
const avatarPreview = ref<string | null>(null)
const fileInput = ref<HTMLInputElement | null>(null)
const saved = ref(false)
const saving = ref(false)
const confirmRemove = ref(false)

const removePhoto = useMutation({
  mutationFn: deleteAvatar,
  onSuccess: async () => {
    await queryClient.invalidateQueries({ queryKey: keys.session() })
    queryClient.invalidateQueries({ queryKey: keys.settings('account') })
    queryClient.invalidateQueries({ queryKey: keys.accounts() })
  },
})

function reset() {
  const current = user.value
  form.display_name = current?.display_name ?? ''
  form.website = current?.website ?? ''
  form.note = current?.note_text ?? ''
  form.locked = !!current?.locked
}

function resetExtras() {
  const settings = account.data.value
  extras.pronouns = [...(settings?.pronouns ?? [])]
  extras.language = settings?.language ?? ''
}

watch(user, reset, { immediate: true })
watch(() => account.data.value, resetExtras, { immediate: true })

const isDock = computed(() => active.value === 'dock')
const settings = computed(() => account.data.value)
const errors = computed(() => ({
  ...getValidationErrors(update.error.value),
  ...getValidationErrors(account.mutation.error.value),
}))
const failure = computed(() => {
  const error = update.error.value ?? account.mutation.error.value
  return error && Object.keys(errors.value).length === 0 ? getErrorMessage(error) : ''
})
const profileDirty = computed(() => {
  const current = user.value
  return (
    !!avatarFile.value ||
    form.display_name !== (current?.display_name ?? '') ||
    form.website !== (current?.website ?? '') ||
    form.note !== (current?.note_text ?? '') ||
    form.locked !== !!current?.locked
  )
})
const extrasDirty = computed(() => {
  const current = settings.value
  if (!current) {
    return false
  }
  return extras.language !== current.language || extras.pronouns.join(',') !== current.pronouns.join(',')
})
const dirty = computed(() => profileDirty.value || extrasDirty.value)
const tooLong = computed(
  () => form.display_name.length > limits.value.nameLength || form.note.length > limits.value.bioLength,
)
const languageOptions = computed(() =>
  (settings.value?.languages ?? []).map((language) => ({
    value: language.code,
    label:
      language.native_name && language.native_name !== language.name
        ? `${language.native_name} (${language.name})`
        : language.name,
  })),
)
const pronounOptions = computed(() =>
  (settings.value?.pronoun_options ?? [])
    .filter((pronoun) => !extras.pronouns.includes(pronoun))
    .map((pronoun) => ({ value: pronoun, label: pronoun })),
)
const pronounLimit = computed(() => settings.value?.pronoun_limit ?? 4)
const storage = computed(() => settings.value?.storage ?? null)

watch(pronounPick, (value) => {
  if (value && extras.pronouns.length < pronounLimit.value) {
    extras.pronouns = [...extras.pronouns, value]
  }
  if (value) {
    pronounPick.value = ''
  }
})

function removePronoun(pronoun: string) {
  extras.pronouns = extras.pronouns.filter((entry) => entry !== pronoun)
}

function clearPreview() {
  if (avatarPreview.value) {
    URL.revokeObjectURL(avatarPreview.value)
  }
  avatarPreview.value = null
}

function onAvatar(event: Event) {
  const file = (event.target as HTMLInputElement).files?.[0] ?? null
  clearPreview()
  avatarFile.value = file
  avatarPreview.value = file ? URL.createObjectURL(file) : null
}

function onRemovePhoto() {
  removePhoto.mutate(undefined, {
    onSuccess: () => {
      confirmRemove.value = false
    },
  })
}

async function save() {
  saved.value = false
  saving.value = true
  try {
    if (profileDirty.value) {
      await update.mutateAsync({ ...form, avatar: avatarFile.value })
      avatarFile.value = null
      clearPreview()
      if (fileInput.value) {
        fileInput.value.value = ''
      }
    }
    if (extrasDirty.value) {
      const current = settings.value
      await account.mutation.mutateAsync({
        ...(extras.pronouns.join(',') !== current?.pronouns.join(',') ? { pronouns: [...extras.pronouns] } : {}),
        ...(extras.language !== current?.language ? { language: extras.language } : {}),
      })
    }
    saved.value = true
  } catch {
    saved.value = false
  } finally {
    saving.value = false
  }
}

watch([form, extras, avatarFile], () => {
  saved.value = false
})

onBeforeUnmount(clearPreview)
</script>

<template>
  <SettingsPage page="Account" title="Account">
    <form aria-label="Account" class="flex flex-col gap-5" @submit.prevent="save">
      <input
        ref="fileInput"
        type="file"
        accept="image/jpeg,image/png"
        class="sr-only"
        aria-label="Profile photo"
        tabindex="-1"
        @change="onAvatar"
      />

      <div v-if="isDock" class="flex flex-col items-center gap-3 pb-1 text-center">
        <Avatar :src="avatarPreview ?? user?.avatar" :name="user?.username" :size="112" />
        <h1 class="max-w-full font-display text-display wrap-anywhere">{{ user?.username }}</h1>
        <div class="flex flex-wrap items-center justify-center gap-2">
          <button
            type="button"
            class="inline-flex h-touch items-center justify-center rounded-full border-[1.5px] border-ink px-[18px] text-[15px] font-semibold"
            @click="fileInput?.click()"
          >
            Change photo
          </button>
          <button
            v-if="settings?.has_custom_avatar && !avatarPreview"
            type="button"
            class="inline-flex h-touch items-center justify-center rounded-full px-[18px] text-[15px] font-semibold text-like disabled:opacity-40"
            :disabled="removePhoto.isPending.value"
            @click="confirmRemove = true"
          >
            Remove
          </button>
        </div>
      </div>

      <div v-else class="flex items-center gap-4">
        <Avatar :src="avatarPreview ?? user?.avatar" :name="user?.username" :size="72" />
        <div class="flex min-w-0 flex-1 flex-col">
          <span class="truncate text-[15px] font-semibold">{{ user?.username }}</span>
          <span class="text-caption text-mute">JPG or PNG, shown as a circle.</span>
        </div>
        <div class="flex flex-col items-end">
          <button
            type="button"
            class="min-h-touch pl-2 text-small font-semibold text-accent"
            @click="fileInput?.click()"
          >
            Change photo
          </button>
          <button
            v-if="settings?.has_custom_avatar && !avatarPreview"
            type="button"
            class="-mt-3 min-h-touch pl-2 text-small font-semibold text-like disabled:opacity-40"
            :disabled="removePhoto.isPending.value"
            @click="confirmRemove = true"
          >
            Remove photo
          </button>
        </div>
      </div>

      <p v-if="errors.avatar" class="text-caption text-like" role="alert">{{ errors.avatar[0] }}</p>

      <FormField
        label="Name"
        for="settings-name"
        :error="errors.display_name?.[0]"
        :count="form.display_name.length"
        :max="limits.nameLength"
      >
        <input id="settings-name" v-model="form.display_name" type="text" autocomplete="name" :class="inputClass" />
      </FormField>

      <FormField label="Website" for="settings-website" :error="errors.website?.[0]">
        <input
          id="settings-website"
          v-model="form.website"
          type="url"
          inputmode="url"
          autocomplete="url"
          placeholder="https://"
          :class="inputClass"
        />
      </FormField>

      <FormField
        label="Bio"
        for="settings-bio"
        :error="errors.note?.[0]"
        :count="form.note.length"
        :max="limits.bioLength"
      >
        <textarea id="settings-bio" v-model="form.note" rows="3" :class="textareaClass" />
      </FormField>

      <FormField v-if="settings" label="Pronouns" for="settings-pronouns" :error="errors.pronouns?.[0]">
        <div v-if="extras.pronouns.length" class="flex flex-wrap gap-2">
          <button
            v-for="pronoun in extras.pronouns"
            :key="pronoun"
            type="button"
            :aria-label="`Remove ${pronoun}`"
            class="inline-flex h-9 items-center gap-1.5 rounded-full bg-tile pr-2.5 pl-3.5 text-[15px] font-medium hover:bg-screen"
            @click="removePronoun(pronoun)"
          >
            {{ pronoun }}
            <AppIcon name="close" :size="16" />
          </button>
        </div>
        <SelectInput
          id="settings-pronouns"
          v-model="pronounPick"
          :options="pronounOptions"
          :disabled="extras.pronouns.length >= pronounLimit"
          :placeholder="extras.pronouns.length >= pronounLimit ? `Up to ${pronounLimit} pronouns` : 'Add pronouns'"
        />
      </FormField>

      <FormField
        v-if="settings && languageOptions.length"
        label="Language"
        for="settings-language"
        :error="errors.language?.[0]"
      >
        <SelectInput id="settings-language" v-model="extras.language" :options="languageOptions" />
      </FormField>

      <div class="flex flex-col border-y border-line py-1.5">
        <SwitchRow
          v-model="form.locked"
          label="Private account"
          hint="Only people you approve can follow you and see your posts."
        />
      </div>

      <p v-if="failure" class="text-small text-like" role="alert">{{ failure }}</p>

      <div class="flex items-center gap-3" :class="isDock ? 'flex-col' : 'justify-end'">
        <span v-if="saved" class="text-small text-mute" role="status">Saved.</span>
        <button
          type="submit"
          class="inline-flex items-center justify-center rounded-full bg-ink font-semibold text-bg disabled:opacity-40"
          :class="isDock ? 'h-[52px] w-full text-[16px]' : 'h-touch px-7 text-[15px]'"
          :disabled="!dirty || tooLong || saving"
        >
          {{ saving ? 'Saving' : 'Save' }}
        </button>
      </div>
    </form>

    <RouterLink
      id="profile-layout"
      :to="{ name: 'settingsProfileLayout' }"
      class="flex min-h-[68px] items-center justify-between gap-4 rounded-2xl bg-tile px-4 py-3 hover:bg-screen"
    >
      <span class="flex min-w-0 flex-col gap-0.5">
        <span class="text-[15px] font-semibold">Profile layout</span>
        <span class="text-caption text-pretty text-mute">The header, posts and tabs people see on your profile</span>
      </span>
      <AppIcon name="chevron-forward" :size="18" class="shrink-0 text-mute" />
    </RouterLink>

    <section v-if="storage" aria-label="Storage" class="flex flex-col gap-2 pt-2">
      <h3 class="text-small font-semibold text-mute">Storage</h3>
      <div
        role="progressbar"
        :aria-valuenow="storage.percent"
        aria-valuemin="0"
        aria-valuemax="100"
        aria-label="Storage used"
        class="h-2 overflow-hidden rounded-full bg-tile"
      >
        <span
          class="block h-full rounded-full"
          :class="storage.percent >= 90 ? 'bg-like' : 'bg-ink'"
          :style="{ width: `${storage.percent}%` }"
        />
      </div>
      <p class="flex justify-between text-caption text-mute">
        <span>{{ storage.percent }}% used</span>
        <span>{{ formatBytes(storage.used) }} of {{ formatBytes(storage.limit) }}</span>
      </p>
    </section>

    <SettingsSection v-if="settings?.aliases_enabled" title="Moving accounts">
      <SettingsLinkRow
        label="Account aliases"
        hint="Add your old account here before moving it to this one."
        :to="{ name: 'settingsAliases' }"
      />
      <SettingsLinkRow
        v-if="settings.migration_enabled"
        label="Move to another account"
        hint="Redirect this account and its followers to a new one."
        :to="{ name: 'settingsMigration' }"
      />
    </SettingsSection>
  </SettingsPage>

  <ConfirmModal
    v-if="confirmRemove"
    title="Remove photo"
    body="Your profile will show the default avatar until you add a new photo."
    confirm-label="Remove"
    pending-label="Removing"
    tone="danger"
    :pending="removePhoto.isPending.value"
    :error="removePhoto.isError.value ? getErrorMessage(removePhoto.error.value) : ''"
    @confirm="onRemovePhoto"
    @close="confirmRemove = false"
  />
</template>
