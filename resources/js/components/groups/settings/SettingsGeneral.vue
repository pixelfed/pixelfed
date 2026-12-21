<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupCover from '@/components/groups/GroupCover.vue'
import GroupHandleInput from '@/components/groups/GroupHandleInput.vue'
import MediaLayoutPicker from '@/components/groups/settings/MediaLayoutPicker.vue'
import PinnedLayoutPicker from '@/components/groups/settings/PinnedLayoutPicker.vue'
import SelectInput from '@/components/Settings/SelectInput.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useGroupAdminSummary, useUpdateGroupSettings } from '@/composables/useGroupAdmin'
import { useGroupsConfig } from '@/composables/useGroups'
import { getErrorMessage, getValidationErrors, type ValidationErrors } from '@/lib/http'
import type { Group, GroupMediaLayout, GroupPinnedLayout } from '@/types/groups'
import { appConfig } from '@/lib/config'
import { inputClass, primaryButton, textareaClass } from '@/utils/form'
import { handleProblem } from '@/utils/groupHandle'
const { t } = useI18n()

const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp']

const props = defineProps<{
  group: Group
}>()

const config = useGroupsConfig()
const update = useUpdateGroupSettings(() => props.group.id)
const summary = useGroupAdminSummary(() => props.group.id)

const name = ref(props.group.name)
const handle = ref(props.group.handle ?? '')
const description = ref(props.group.description ?? '')
const category = ref(props.group.category?.id ?? '')
const discoverable = ref(props.group.discoverable)
const sensitive = ref(props.group.sensitive)
const mediaLayout = ref<GroupMediaLayout>(props.group.media_layout ?? 'strip')
const pinnedLayout = ref<GroupPinnedLayout>(props.group.pinned_layout ?? 'shelf')
const avatar = ref<File | null>(null)
const header = ref<File | null>(null)
const avatarPreview = ref<string | null>(null)
const headerPreview = ref<string | null>(null)
const removeAvatar = ref(false)
const removeHeader = ref(false)
const errors = ref<ValidationErrors>({})
const failure = ref('')
const saved = ref(false)

const avatarInput = ref<HTMLInputElement | null>(null)
const headerInput = ref<HTMLInputElement | null>(null)

const domain = computed(() => config.data.value?.domain || appConfig.domain)
const showHandle = computed(() => !!config.data.value?.federation && props.group.membership !== 'local')
const handleLocked = computed(() => !!summary.data.value?.handle_locked)
const handleChanged = computed(() => showHandle.value && handle.value !== (props.group.handle ?? ''))
const handleError = computed(() => (handleChanged.value ? handleProblem(handle.value) : ''))

watch(handle, () => {
  if (errors.value.handle) {
    const next = { ...errors.value }
    delete next.handle
    errors.value = next
  }
})
const limits = computed(() => config.data.value?.limits)
const nameMax = computed(() => limits.value?.name ?? 60)
const descriptionMax = computed(() => limits.value?.description ?? 500)
const categoryOptions = computed(() =>
  (config.data.value?.categories ?? []).map((item) => ({ value: item.id, label: item.name })),
)
const shownAvatar = computed(() => avatarPreview.value ?? (removeAvatar.value ? null : props.group.avatar))
const shownHeader = computed(() => headerPreview.value ?? (removeHeader.value ? null : props.group.header))
const dirty = computed(
  () =>
    name.value.trim() !== props.group.name ||
    handleChanged.value ||
    description.value.trim() !== (props.group.description ?? '').trim() ||
    category.value !== (props.group.category?.id ?? '') ||
    discoverable.value !== props.group.discoverable ||
    sensitive.value !== props.group.sensitive ||
    mediaLayout.value !== (props.group.media_layout ?? 'strip') ||
    pinnedLayout.value !== (props.group.pinned_layout ?? 'shelf') ||
    !!avatar.value ||
    !!header.value ||
    removeAvatar.value ||
    removeHeader.value,
)
const canSave = computed(
  () =>
    dirty.value &&
    name.value.trim().length >= 2 &&
    [...name.value].length <= nameMax.value &&
    [...description.value].length <= descriptionMax.value &&
    !handleError.value &&
    !(handleChanged.value && !handle.value) &&
    !update.isPending.value,
)

function revoke() {
  for (const url of [avatarPreview.value, headerPreview.value]) {
    if (url) {
      URL.revokeObjectURL(url)
    }
  }
}

function onImage(kind: 'avatar' | 'header', event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0] ?? null
  input.value = ''
  failure.value = ''
  if (!file) {
    return
  }
  const maxKb = kind === 'avatar' ? (limits.value?.avatar ?? 2000) : (limits.value?.header ?? 15000)
  if (!IMAGE_TYPES.includes(file.type)) {
    failure.value = t('webui.groups.settings_general.image_type_error')
    return
  }
  if (file.size > maxKb * 1024) {
    failure.value = t('webui.groups.settings_general.image_too_large', { size: Math.round(maxKb / 1024) || 1 })
    return
  }
  const url = URL.createObjectURL(file)
  if (kind === 'avatar') {
    if (avatarPreview.value) {
      URL.revokeObjectURL(avatarPreview.value)
    }
    avatar.value = file
    avatarPreview.value = url
    removeAvatar.value = false
  } else {
    if (headerPreview.value) {
      URL.revokeObjectURL(headerPreview.value)
    }
    header.value = file
    headerPreview.value = url
    removeHeader.value = false
  }
}

function clearImage(kind: 'avatar' | 'header') {
  if (kind === 'avatar') {
    if (avatarPreview.value) {
      URL.revokeObjectURL(avatarPreview.value)
    }
    avatar.value = null
    avatarPreview.value = null
    removeAvatar.value = !!props.group.avatar
  } else {
    if (headerPreview.value) {
      URL.revokeObjectURL(headerPreview.value)
    }
    header.value = null
    headerPreview.value = null
    removeHeader.value = !!props.group.header
  }
}

function submit() {
  if (!canSave.value) {
    return
  }
  errors.value = {}
  failure.value = ''
  saved.value = false
  update.mutate(
    {
      name: name.value.trim(),
      handle: handleChanged.value ? handle.value : undefined,
      description: description.value.trim(),
      category: category.value || undefined,
      discoverable: discoverable.value,
      sensitive: sensitive.value,
      media_layout: mediaLayout.value !== (props.group.media_layout ?? 'strip') ? mediaLayout.value : undefined,
      pinned_layout: pinnedLayout.value !== (props.group.pinned_layout ?? 'shelf') ? pinnedLayout.value : undefined,
      avatar: avatar.value,
      header: header.value,
      remove_avatar: removeAvatar.value || undefined,
      remove_header: removeHeader.value || undefined,
    },
    {
      onSuccess: () => {
        revoke()
        avatar.value = null
        header.value = null
        avatarPreview.value = null
        headerPreview.value = null
        removeAvatar.value = false
        removeHeader.value = false
        saved.value = true
      },
      onError: (error) => {
        errors.value = getValidationErrors(error)
        failure.value = Object.keys(errors.value).length
          ? ''
          : getErrorMessage(error, t('webui.groups.settings_general.save_failed'))
      },
    },
  )
}

onBeforeUnmount(revoke)

const imageButton =
  'inline-flex h-9 items-center rounded-full bg-surface px-4 text-[14px] font-semibold hover:bg-screen dark:bg-screen'
</script>

<template>
  <form class="flex flex-col gap-6" @submit.prevent="submit">
    <input
      ref="avatarInput"
      type="file"
      :accept="IMAGE_TYPES.join(',')"
      class="sr-only"
      tabindex="-1"
      aria-hidden="true"
      @change="onImage('avatar', $event)"
    />
    <input
      ref="headerInput"
      type="file"
      :accept="IMAGE_TYPES.join(',')"
      class="sr-only"
      tabindex="-1"
      aria-hidden="true"
      @change="onImage('header', $event)"
    />

    <section
      class="flex flex-col gap-4 rounded-tile bg-tile p-5"
      :aria-label="t('webui.groups.settings_general.images_label')"
    >
      <div class="flex flex-col gap-2.5">
        <span class="text-small font-semibold text-mute">{{ t('webui.groups.settings_general.cover') }}</span>
        <GroupCover :id="group.id" :src="shownHeader" class="h-32 rounded-2xl" />
        <div class="flex gap-2">
          <button type="button" :class="imageButton" @click="headerInput?.click()">
            {{
              shownHeader
                ? t('webui.groups.settings_general.change_cover')
                : t('webui.groups.settings_general.add_cover')
            }}
          </button>
          <button v-if="shownHeader" type="button" :class="imageButton" @click="clearImage('header')">
            {{ t('webui.common.remove') }}
          </button>
        </div>
      </div>
      <div class="flex items-center gap-4">
        <GroupAvatar :src="shownAvatar" :name="name" :size="64" />
        <div class="flex flex-col gap-2">
          <span class="text-small font-semibold text-mute">{{ t('webui.groups.settings_general.group_photo') }}</span>
          <div class="flex gap-2">
            <button type="button" :class="imageButton" @click="avatarInput?.click()">
              {{
                shownAvatar
                  ? t('webui.groups.settings_general.change_photo')
                  : t('webui.groups.settings_general.add_photo')
              }}
            </button>
            <button v-if="shownAvatar" type="button" :class="imageButton" @click="clearImage('avatar')">
              {{ t('webui.common.remove') }}
            </button>
          </div>
        </div>
      </div>
    </section>

    <FormField
      :label="t('webui.common.name')"
      for="settings-name"
      :error="errors.name?.[0]"
      :count="[...name].length"
      :max="nameMax"
    >
      <input id="settings-name" v-model="name" type="text" autocomplete="off" required :class="inputClass" />
    </FormField>

    <FormField
      v-if="showHandle"
      :label="t('webui.groups.settings_general.handle')"
      for="settings-handle"
      :error="errors.handle?.[0] || handleError"
    >
      <GroupHandleInput v-model="handle" id="settings-handle" :domain="domain" :disabled="handleLocked" />
      <p class="text-caption text-pretty text-mute" data-handle-hint>
        {{
          handleLocked
            ? t('webui.groups.settings_general.handle_locked_hint')
            : t('webui.groups.settings_general.handle_hint')
        }}
      </p>
    </FormField>

    <FormField
      :label="t('webui.common.description')"
      for="settings-description"
      :error="errors.description?.[0]"
      :count="[...description].length"
      :max="descriptionMax"
    >
      <textarea id="settings-description" v-model="description" rows="4" :class="textareaClass" />
    </FormField>

    <FormField
      v-if="categoryOptions.length"
      :label="t('webui.common.category')"
      for="settings-category"
      :error="errors.category?.[0]"
    >
      <SelectInput
        id="settings-category"
        v-model="category"
        :options="categoryOptions"
        :placeholder="t('webui.groups.settings_general.category_placeholder')"
      />
    </FormField>

    <div class="flex flex-col rounded-tile bg-tile px-5 py-1.5">
      <SwitchRow
        v-model="discoverable"
        :label="t('webui.groups.settings_general.discoverable_label')"
        :hint="t('webui.groups.settings_general.discoverable_hint')"
      />
      <div class="h-px bg-line" />
      <SwitchRow
        v-model="sensitive"
        :label="t('webui.common.sensitive_content')"
        :hint="t('webui.groups.settings_general.sensitive_hint')"
      />
    </div>

    <MediaLayoutPicker v-model="mediaLayout" />

    <PinnedLayoutPicker v-model="pinnedLayout" />

    <p v-if="failure || errors.avatar || errors.header" class="text-small text-like" role="alert">
      {{ failure || errors.avatar?.[0] || errors.header?.[0] }}
    </p>

    <div class="flex items-center gap-3">
      <button type="submit" :class="primaryButton" :disabled="!canSave">
        {{ update.isPending.value ? t('webui.common.saving') : t('webui.common.save_changes') }}
      </button>
      <span v-if="saved && !dirty" class="flex items-center gap-1.5 text-small text-mute" role="status">
        <AppIcon name="checkmark" :size="16" />
        {{ t('webui.common.saved_status') }}
      </span>
    </div>
  </form>
</template>
