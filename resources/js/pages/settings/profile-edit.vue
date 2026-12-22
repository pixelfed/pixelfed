<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, onBeforeUnmount, reactive, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { keys } from '@/api/keys'
import { deleteAvatar, fetchAccountSettings, updateAccountSettings } from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiButton from '@/components/emoji/EmojiButton.vue'
import FormField from '@/components/FormField.vue'
import AvatarEditor, { type AvatarDraft, type AvatarResult } from '@/components/Settings/AvatarEditor.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SelectInput from '@/components/Settings/SelectInput.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import { useLayout } from '@/composables/useLayout'
import { useLinksSettings } from '@/composables/useProfileLinks'
import { useUpdateProfile } from '@/composables/useProfileSettings'
import { useSession } from '@/composables/useSession'
import { useSettingsResource } from '@/composables/useSettings'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import { PHOTO_ACCEPT, workingPhoto } from '@/lib/imageDecode'
import { inputClass, textareaClass } from '@/utils/form'

const { t } = useI18n()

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

const links = useLinksSettings()

const form = reactive({
  display_name: '',
  note: '',
})
const extras = reactive({
  pronouns: [] as string[],
})
const pronounPick = ref('')
const avatarFile = ref<File | null>(null)
const avatarPreview = ref<string | null>(null)
const avatarDraft = shallowRef<AvatarDraft | null>(null)
const editorDraft = shallowRef<AvatarDraft | null>(null)
const preparing = ref(false)
const photoError = ref('')
const removed = ref(false)
const fileInput = ref<HTMLInputElement | null>(null)
const nameInput = ref<HTMLInputElement | null>(null)
const bioInput = ref<HTMLTextAreaElement | null>(null)
const saved = ref(false)
const saving = ref(false)
const confirmRemove = ref(false)

const removePhoto = useMutation({
  mutationFn: deleteAvatar,
  onSuccess: async () => {
    removed.value = true
    await queryClient.invalidateQueries({ queryKey: keys.session() })
    queryClient.invalidateQueries({ queryKey: keys.settings('account') })
    queryClient.invalidateQueries({ queryKey: keys.accounts() })
  },
})

function reset() {
  const current = user.value
  form.display_name = current?.display_name ?? ''
  form.note = current?.note_text ?? ''
}

function resetExtras() {
  const settings = account.data.value
  extras.pronouns = [...(settings?.pronouns ?? [])]
}

watch(user, reset, { immediate: true })
watch(() => account.data.value, resetExtras, { immediate: true })

const isDock = computed(() => active.value === 'dock')
const photoStatus = computed(() => {
  if (preparing.value) {
    return t('webui.settings.profile_edit.opening_photo')
  }
  if (avatarPreview.value) {
    return t('webui.settings.profile_edit.new_photo')
  }
  if (removed.value) {
    return t('webui.settings.profile_edit.photo_removed')
  }
  return t('webui.settings.profile_edit.photo_formats')
})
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
    form.note !== (current?.note_text ?? '')
  )
})
const extrasDirty = computed(() => {
  const current = settings.value
  if (!current) {
    return false
  }
  return extras.pronouns.join(',') !== current.pronouns.join(',')
})
const dirty = computed(() => profileDirty.value || extrasDirty.value)
const linksSummary = computed(() => {
  const data = links.data.value
  if (!data) {
    return { title: t('webui.settings.profile_edit.website_and_links'), sub: '' }
  }
  const entries = [
    ...(data.website.url ? [{ value: data.website.url, verified: !!data.website.verified_at, link: true }] : []),
    ...data.fields.map((field) => ({
      value: field.url ?? field.value,
      verified: !!field.verified_at,
      link: !!field.url,
    })),
  ]
  if (!entries.length) {
    return {
      title: t('webui.settings.profile_edit.add_website_links'),
      sub: t('webui.settings.profile_edit.add_website_links_hint'),
    }
  }
  const first = entries.find((entry) => entry.link) ?? entries[0]!
  const label = first.link ? first.value.replace(/^https?:\/\//i, '').replace(/\/$/, '') : first.value
  const others = entries.length - 1
  const verified = entries.filter((entry) => entry.verified).length
  return {
    title: others > 0 ? t('webui.settings.profile_edit.links_and_more', { label, count: others }) : label,
    sub: verified > 0 ? t('webui.settings.profile_edit.links_verified', { count: verified }) : '',
  }
})
const tooLong = computed(
  () => form.display_name.length > limits.value.nameLength || form.note.length > limits.value.bioLength,
)
const pronounOptions = computed(() =>
  (settings.value?.pronoun_options ?? [])
    .filter((pronoun) => !extras.pronouns.includes(pronoun))
    .map((pronoun) => ({ value: pronoun, label: pronoun })),
)
const pronounLimit = computed(() => settings.value?.pronoun_limit ?? 4)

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

function draftUrls(draft: AvatarDraft | null): string[] {
  return draft ? [draft.original.url, ...(draft.edited ? [draft.edited.url] : [])] : []
}

function dropDraft(draft: AvatarDraft | null, keep: AvatarDraft | null = null) {
  const kept = new Set(draftUrls(keep))
  draftUrls(draft)
    .filter((url) => !kept.has(url))
    .forEach((url) => URL.revokeObjectURL(url))
}

function clearPreview() {
  if (avatarPreview.value) {
    URL.revokeObjectURL(avatarPreview.value)
  }
  avatarPreview.value = null
  avatarFile.value = null
  dropDraft(avatarDraft.value)
  avatarDraft.value = null
}

function choosePhoto() {
  photoError.value = ''
  fileInput.value?.click()
}

async function onAvatar(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0] ?? null
  input.value = ''
  if (!file) {
    return
  }
  photoError.value = ''
  removed.value = false
  preparing.value = true
  try {
    const original = await workingPhoto(file)
    editorDraft.value = { original, edited: null, edits: null, zoom: 1, x: 0, y: 0, rotation: 0 }
  } catch (error) {
    photoError.value = error instanceof Error ? error.message : t('webui.settings.profile_edit.photo_open_failed')
  } finally {
    preparing.value = false
  }
}

function adjustPhoto() {
  editorDraft.value = avatarDraft.value
}

function closeEditor() {
  if (editorDraft.value && editorDraft.value !== avatarDraft.value) {
    dropDraft(editorDraft.value, avatarDraft.value)
  }
  editorDraft.value = null
}

function onEditorApply(result: AvatarResult) {
  if (avatarPreview.value) {
    URL.revokeObjectURL(avatarPreview.value)
  }
  dropDraft(avatarDraft.value, result.draft)
  if (editorDraft.value && editorDraft.value !== avatarDraft.value) {
    dropDraft(editorDraft.value, result.draft)
  }
  avatarDraft.value = result.draft
  avatarFile.value = result.file
  avatarPreview.value = result.url
  editorDraft.value = null
}

function onRemovePhoto() {
  removed.value = false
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
      clearPreview()
    }
    if (extrasDirty.value) {
      const current = settings.value
      await account.mutation.mutateAsync(
        extras.pronouns.join(',') !== current?.pronouns.join(',') ? { pronouns: [...extras.pronouns] } : {},
      )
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

const pillButton =
  'inline-flex h-touch items-center justify-center rounded-full border-[1.5px] border-ink px-[18px] text-[15px] font-semibold disabled:opacity-40'
const linkButton = 'min-h-touch pl-2 text-small font-semibold text-accent disabled:opacity-40'

onBeforeUnmount(() => {
  clearPreview()
  if (editorDraft.value) {
    dropDraft(editorDraft.value)
  }
})
</script>

<template>
  <SettingsPage page="Edit profile" :title="t('webui.settings.profile_edit.title')">
    <form :aria-label="t('webui.settings.profile_edit.title')" class="flex flex-col gap-5" @submit.prevent="save">
      <input
        ref="fileInput"
        type="file"
        :accept="PHOTO_ACCEPT"
        class="sr-only"
        :aria-label="t('webui.settings.profile_edit.profile_photo')"
        tabindex="-1"
        @change="onAvatar"
      />

      <div v-if="isDock" data-setting="Profile photo" class="flex flex-col items-center gap-3 pb-1 text-center">
        <span class="rounded-full" :class="avatarPreview ? 'ring-2 ring-accent ring-offset-2 ring-offset-bg' : ''">
          <Avatar :src="avatarPreview ?? user?.avatar" :name="user?.username" :size="112" />
        </span>
        <h1 class="max-w-full font-display text-display wrap-anywhere">{{ user?.username }}</h1>
        <p class="text-caption text-mute" role="status" data-avatar-status>{{ photoStatus }}</p>
        <div class="flex flex-wrap items-center justify-center gap-2">
          <template v-if="avatarPreview">
            <button type="button" :class="pillButton" data-avatar-adjust @click="adjustPhoto">
              {{ t('webui.settings.profile_edit.adjust') }}
            </button>
            <button type="button" :class="pillButton" @click="choosePhoto">
              {{ t('webui.settings.profile_edit.choose_another') }}
            </button>
            <button type="button" :class="[pillButton, 'border-transparent text-mute']" @click="clearPreview">
              {{ t('webui.common.undo') }}
            </button>
          </template>
          <template v-else>
            <button type="button" :class="pillButton" :disabled="preparing" data-avatar-choose @click="choosePhoto">
              {{
                settings?.has_custom_avatar
                  ? t('webui.settings.profile_edit.change_photo')
                  : t('webui.settings.profile_edit.add_photo')
              }}
            </button>
            <button
              v-if="settings?.has_custom_avatar"
              type="button"
              :class="[pillButton, 'border-transparent text-like']"
              :disabled="removePhoto.isPending.value"
              @click="confirmRemove = true"
            >
              {{ t('webui.common.remove') }}
            </button>
          </template>
        </div>
      </div>

      <div v-else data-setting="Profile photo" class="flex items-center gap-4">
        <span class="rounded-full" :class="avatarPreview ? 'ring-2 ring-accent ring-offset-2 ring-offset-bg' : ''">
          <Avatar :src="avatarPreview ?? user?.avatar" :name="user?.username" :size="72" />
        </span>
        <div class="flex min-w-0 flex-1 flex-col">
          <span class="truncate text-[15px] font-semibold">{{ user?.username }}</span>
          <span class="text-caption text-mute" role="status" data-avatar-status>{{ photoStatus }}</span>
        </div>
        <div class="flex flex-col items-end">
          <template v-if="avatarPreview">
            <button type="button" :class="linkButton" data-avatar-adjust @click="adjustPhoto">
              {{ t('webui.settings.profile_edit.adjust') }}
            </button>
            <button type="button" :class="[linkButton, '-mt-3']" @click="choosePhoto">
              {{ t('webui.settings.profile_edit.choose_another') }}
            </button>
            <button type="button" :class="[linkButton, '-mt-3 text-mute']" @click="clearPreview">
              {{ t('webui.common.undo') }}
            </button>
          </template>
          <template v-else>
            <button type="button" :class="linkButton" :disabled="preparing" data-avatar-choose @click="choosePhoto">
              {{ settings?.has_custom_avatar ? 'Change photo' : 'Add photo' }}
            </button>
            <button
              v-if="settings?.has_custom_avatar"
              type="button"
              :class="[linkButton, '-mt-3 text-like']"
              :disabled="removePhoto.isPending.value"
              @click="confirmRemove = true"
            >
              {{ t('webui.common.remove_photo') }}
            </button>
          </template>
        </div>
      </div>

      <p v-if="photoError" class="text-caption text-like" role="alert">{{ photoError }}</p>
      <p v-if="errors.avatar" class="text-caption text-like" role="alert">{{ errors.avatar[0] }}</p>

      <FormField
        :label="t('webui.common.name')"
        for="settings-name"
        :error="errors.display_name?.[0]"
        :count="form.display_name.length"
        :max="limits.nameLength"
      >
        <div class="relative">
          <input
            id="settings-name"
            ref="nameInput"
            v-model="form.display_name"
            type="text"
            autocomplete="name"
            :class="[inputClass, 'pr-12']"
          />
          <span class="absolute top-1.5 right-1.5 flex">
            <EmojiButton :field="nameInput" />
          </span>
        </div>
      </FormField>

      <div class="flex flex-col gap-1.5" data-setting="Links">
        <span id="settings-links-label" class="text-small font-semibold text-mute">{{ t('webui.common.links') }}</span>
        <RouterLink
          :to="{ name: 'settingsLinks' }"
          aria-describedby="settings-links-label"
          class="flex min-h-14 items-center gap-3 rounded-xl border border-edge px-3.5 py-2 hover:bg-tile"
          data-links-row
        >
          <AppIcon name="link-outline" :size="18" class="shrink-0" />
          <span class="flex min-w-0 flex-1 flex-col">
            <span class="truncate text-[15px] font-semibold">{{ linksSummary.title }}</span>
            <span v-if="linksSummary.sub" class="truncate text-caption text-mute">{{ linksSummary.sub }}</span>
          </span>
          <AppIcon name="chevron-forward" :size="16" class="shrink-0 text-mute" />
        </RouterLink>
      </div>

      <FormField
        :label="t('webui.common.bio')"
        for="settings-bio"
        :error="errors.note?.[0]"
        :count="form.note.length"
        :max="limits.bioLength"
      >
        <div class="relative">
          <textarea id="settings-bio" ref="bioInput" v-model="form.note" rows="3" :class="[textareaClass, 'pb-11']" />
          <span class="absolute right-1.5 bottom-1.5 flex">
            <EmojiButton :field="bioInput" />
          </span>
        </div>
      </FormField>

      <FormField
        v-if="settings"
        :label="t('webui.settings.profile_edit.pronouns')"
        for="settings-pronouns"
        :error="errors.pronouns?.[0]"
      >
        <div v-if="extras.pronouns.length" class="flex flex-wrap gap-2">
          <button
            v-for="pronoun in extras.pronouns"
            :key="pronoun"
            type="button"
            :aria-label="t('webui.settings.profile_edit.remove_pronoun', { pronoun })"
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
          :placeholder="
            extras.pronouns.length >= pronounLimit
              ? t('webui.settings.profile_edit.pronoun_limit', { limit: pronounLimit })
              : t('webui.settings.profile_edit.add_pronouns')
          "
        />
      </FormField>

      <p v-if="failure" class="text-small text-like" role="alert">{{ failure }}</p>

      <div class="flex items-center gap-3" :class="isDock ? 'flex-col' : 'justify-end'">
        <span v-if="saved" class="text-small text-mute" role="status">{{ t('webui.common.saved') }}</span>
        <button
          type="submit"
          class="inline-flex items-center justify-center rounded-full bg-ink font-semibold text-bg disabled:opacity-40"
          :class="isDock ? 'h-[52px] w-full text-[16px]' : 'h-touch px-7 text-[15px]'"
          :disabled="!dirty || tooLong || saving"
        >
          {{ saving ? t('webui.common.saving') : t('webui.common.save') }}
        </button>
      </div>
    </form>
  </SettingsPage>

  <ConfirmModal
    v-if="confirmRemove"
    :title="t('webui.common.remove_photo')"
    :body="t('webui.settings.profile_edit.remove_photo_body')"
    :confirm-label="t('webui.common.remove')"
    :pending-label="t('webui.common.removing')"
    tone="danger"
    :pending="removePhoto.isPending.value"
    :error="removePhoto.isError.value ? getErrorMessage(removePhoto.error.value) : ''"
    @confirm="onRemovePhoto"
    @close="confirmRemove = false"
  />

  <AvatarEditor
    v-if="editorDraft"
    :draft="editorDraft"
    :name="form.display_name"
    :username="user?.username ?? ''"
    @close="closeEditor"
    @apply="onEditorApply"
  />
</template>
