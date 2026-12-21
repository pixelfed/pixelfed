<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupCover from '@/components/groups/GroupCover.vue'
import GroupHandleInput from '@/components/groups/GroupHandleInput.vue'
import GroupUnavailable from '@/components/groups/GroupUnavailable.vue'
import SelectInput from '@/components/Settings/SelectInput.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useCreateGroup, useGroupsConfig } from '@/composables/useGroups'
import { useLayout } from '@/composables/useLayout'
import { appConfig } from '@/lib/config'
import { getErrorMessage, getValidationErrors, type ValidationErrors } from '@/lib/http'
import type { GroupMembership } from '@/types/groups'
import { primaryButton, inputClass, textareaClass } from '@/utils/form'
import { handleFromName, handleProblem } from '@/utils/groupHandle'
import { groupRoute, membershipLabel } from '@/utils/groups'
const { t } = useI18n()

const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp']

const router = useRouter()
const { active } = useLayout()
const config = useGroupsConfig()
const create = useCreateGroup()

const name = ref('')
const handle = ref('')
const handleTouched = ref(false)
const description = ref('')
const category = ref('')
const membership = ref<GroupMembership>('public')
const discoverable = ref(true)
const sensitive = ref(false)
const avatar = ref<File | null>(null)
const header = ref<File | null>(null)
const avatarPreview = ref<string | null>(null)
const headerPreview = ref<string | null>(null)
const errors = ref<ValidationErrors>({})
const failure = ref('')

const avatarInput = ref<HTMLInputElement | null>(null)
const headerInput = ref<HTMLInputElement | null>(null)

const limits = computed(() => config.data.value?.limits)
const nameMax = computed(() => limits.value?.name ?? 60)
const descriptionMax = computed(() => limits.value?.description ?? 500)
const categoryOptions = computed(() =>
  (config.data.value?.categories ?? []).map((item) => ({ value: item.id, label: item.name })),
)
const domain = computed(() => config.data.value?.domain || appConfig.domain)
const showHandle = computed(() => !!config.data.value?.federation && membership.value !== 'local')
const handleError = computed(() => (showHandle.value ? handleProblem(handle.value) : ''))
const categoryName = computed(
  () => config.data.value?.categories.find((item) => item.id === category.value)?.name ?? null,
)

const options = computed<{ value: GroupMembership; title: string; text: string }[]>(() => [
  { value: 'public', title: t('webui.common.public'), text: t('webui.groups.create_page.public_text') },
  {
    value: 'local',
    title: t('webui.groups.create_page.local_title'),
    text: t('webui.groups.create_page.local_text', { domain: appConfig.domain }),
  },
  { value: 'private', title: t('webui.common.private'), text: t('webui.groups.create_page.private_text') },
])

const previewMeta = computed(() =>
  [
    t('webui.groups.create_page.membership_group', { membership: membershipLabel(membership.value) }),
    categoryName.value,
    t('webui.groups.create_page.one_member'),
  ]
    .filter(Boolean)
    .join(' · '),
)
const canSubmit = computed(
  () =>
    name.value.trim().length >= 2 &&
    [...name.value].length <= nameMax.value &&
    [...description.value].length <= descriptionMax.value &&
    !handleError.value &&
    !create.isPending.value,
)

watch(name, (value) => {
  if (!handleTouched.value) {
    handle.value = handleFromName(value)
  }
})

function onHandle(value: string) {
  handleTouched.value = true
  handle.value = value
  if (errors.value.handle) {
    const next = { ...errors.value }
    delete next.handle
    errors.value = next
  }
}

function pick(kind: 'avatar' | 'header') {
  ;(kind === 'avatar' ? avatarInput : headerInput).value?.click()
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
    failure.value = t('webui.groups.create_page.image_type_error')
    return
  }
  if (file.size > maxKb * 1024) {
    failure.value = t('webui.groups.create_page.image_too_large', { size: Math.round(maxKb / 1024) || 1 })
    return
  }
  const url = URL.createObjectURL(file)
  if (kind === 'avatar') {
    if (avatarPreview.value) {
      URL.revokeObjectURL(avatarPreview.value)
    }
    avatar.value = file
    avatarPreview.value = url
  } else {
    if (headerPreview.value) {
      URL.revokeObjectURL(headerPreview.value)
    }
    header.value = file
    headerPreview.value = url
  }
}

function submit() {
  if (!canSubmit.value) {
    return
  }
  errors.value = {}
  failure.value = ''
  create.mutate(
    {
      name: name.value.trim(),
      handle: showHandle.value ? handle.value : '',
      description: description.value.trim(),
      membership: membership.value,
      category: category.value || null,
      discoverable: discoverable.value,
      sensitive: sensitive.value,
      avatar: avatar.value,
      header: header.value,
    },
    {
      onSuccess: (group) => {
        router.replace(groupRoute(group.id))
      },
      onError: (error) => {
        errors.value = getValidationErrors(error)
        failure.value = Object.keys(errors.value).length
          ? ''
          : getErrorMessage(error, t('webui.groups.create_page.create_failed'))
      },
    },
  )
}

onBeforeUnmount(() => {
  if (avatarPreview.value) {
    URL.revokeObjectURL(avatarPreview.value)
  }
  if (headerPreview.value) {
    URL.revokeObjectURL(headerPreview.value)
  }
})
</script>

<template>
  <GroupUnavailable
    v-if="config.isError.value"
    :error="config.error.value"
    :title="t('webui.groups.create_page.unavailable_title')"
  />

  <div v-else class="@container flex flex-col gap-5" :class="active === 'dock' ? '' : 'pt-7'">
    <header class="flex flex-col gap-1">
      <RouterLink
        :to="{ name: 'groups' }"
        class="inline-flex min-h-8 items-center gap-1 self-start text-[14px] font-semibold text-mute hover:text-ink"
        data-page-back
      >
        <AppIcon name="chevron-back" :size="16" />
        {{ t('webui.groups.create_page.back') }}
      </RouterLink>
      <h1 class="font-display text-display">{{ t('webui.groups.create_page.title') }}</h1>
    </header>

    <div v-if="config.isPending.value" class="h-80 rounded-tile bg-tile" aria-busy="true" />

    <div
      v-else-if="config.data.value && !config.data.value.can_create"
      class="flex flex-col items-center gap-2 rounded-tile bg-tile px-6 py-12 text-center"
    >
      <AppIcon name="people-outline" :size="32" class="text-mute" />
      <p class="font-semibold">{{ t('webui.groups.create_page.blocked_title') }}</p>
      <p class="max-w-[360px] text-small text-pretty text-mute">
        <template v-if="limits?.groups">
          {{ t('webui.groups.create_page.limit_reached', { count: limits.groups }) }}
        </template>
        <template v-else>{{ t('webui.groups.create_page.creation_off') }}</template>
      </p>
    </div>

    <form
      v-else
      class="flex flex-col gap-8 @3xl:flex-row-reverse @3xl:items-start @3xl:gap-12"
      @submit.prevent="submit"
    >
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

      <aside class="flex flex-col gap-3.5 @3xl:sticky @3xl:top-6 @3xl:w-[380px] @3xl:shrink-0">
        <span class="text-small text-mute">{{ t('webui.common.preview') }}</span>
        <div class="overflow-hidden rounded-tile bg-tile">
          <GroupCover id="new-group" :src="headerPreview" class="h-[120px]">
            <button
              type="button"
              class="absolute inset-0 flex flex-col items-center justify-center gap-1 text-small font-semibold"
              :class="
                headerPreview
                  ? 'text-white opacity-0 hover:bg-black/40 hover:opacity-100 focus-visible:bg-black/40 focus-visible:opacity-100'
                  : 'text-ink-soft'
              "
              @click="pick('header')"
            >
              <AppIcon name="image-outline" :size="22" />
              {{ headerPreview ? t('webui.groups.create_page.change_cover') : t('webui.groups.create_page.add_cover') }}
            </button>
          </GroupCover>
          <div class="flex flex-col gap-2 px-5 pb-5">
            <button
              type="button"
              class="relative -mt-9 self-start rounded-[22px] border-4 border-tile"
              :aria-label="
                avatarPreview ? t('webui.groups.create_page.change_photo') : t('webui.groups.create_page.add_photo')
              "
              @click="pick('avatar')"
            >
              <GroupAvatar v-if="avatarPreview" :src="avatarPreview" :name="name" :size="64" />
              <span v-else class="flex size-16 items-center justify-center rounded-[18px] bg-screen text-ink-soft">
                <AppIcon name="camera-outline" :size="24" />
              </span>
            </button>
            <span class="font-display text-[22px] leading-[1.15] font-bold tracking-[-0.03em] wrap-anywhere">
              {{ name.trim() || t('webui.groups.create_page.name_fallback') }}
            </span>
            <span v-if="showHandle && handle" class="truncate text-small text-mute" data-group-acct>
              !{{ handle }}@{{ domain }}
            </span>
            <span class="text-small text-mute">{{ previewMeta }}</span>
            <p v-if="description.trim()" class="line-clamp-4 text-[14px] whitespace-pre-line text-ink-soft">
              {{ description.trim() }}
            </p>
          </div>
        </div>

        <div class="flex flex-col rounded-tile bg-tile px-5 py-1.5">
          <SwitchRow
            v-model="discoverable"
            :label="t('webui.groups.create_page.discoverable_label')"
            :hint="t('webui.groups.create_page.discoverable_hint')"
          />
          <div class="h-px bg-line" />
          <SwitchRow
            v-model="sensitive"
            :label="t('webui.common.sensitive_content')"
            :hint="t('webui.groups.create_page.sensitive_hint')"
          />
        </div>
      </aside>

      <div class="flex min-w-0 flex-1 flex-col gap-5">
        <FormField
          :label="t('webui.common.name')"
          for="group-name"
          :error="errors.name?.[0]"
          :count="[...name].length"
          :max="nameMax"
        >
          <input
            id="group-name"
            v-model="name"
            type="text"
            autocomplete="off"
            required
            :placeholder="t('webui.groups.create_page.name_placeholder')"
            :class="inputClass"
          />
        </FormField>

        <FormField
          v-if="showHandle"
          :label="t('webui.groups.create_page.handle')"
          for="group-handle"
          :error="errors.handle?.[0] || handleError"
        >
          <GroupHandleInput id="group-handle" :model-value="handle" :domain="domain" @update:model-value="onHandle" />
          <p class="text-caption text-pretty text-mute">
            {{ t('webui.groups.create_page.handle_hint') }}
          </p>
        </FormField>

        <FormField
          :label="t('webui.common.description')"
          for="group-description"
          :error="errors.description?.[0]"
          :count="[...description].length"
          :max="descriptionMax"
        >
          <textarea
            id="group-description"
            v-model="description"
            rows="4"
            :placeholder="t('webui.groups.create_page.description_placeholder')"
            :class="textareaClass"
          />
        </FormField>

        <FormField
          v-if="categoryOptions.length"
          :label="t('webui.common.category')"
          for="group-category"
          :error="errors.category?.[0]"
        >
          <SelectInput
            id="group-category"
            v-model="category"
            :options="categoryOptions"
            :placeholder="t('webui.groups.create_page.category_placeholder')"
          />
        </FormField>

        <fieldset class="flex flex-col gap-2">
          <legend class="pb-1.5 text-small font-semibold text-mute">
            {{ t('webui.groups.create_page.join_legend') }}
          </legend>
          <label
            v-for="option in options"
            :key="option.value"
            class="flex min-h-[60px] cursor-pointer items-center gap-3.5 rounded-2xl px-4 py-2.5 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-ink"
            :class="membership === option.value ? 'border-[1.5px] border-ink' : 'border border-edge'"
          >
            <input v-model="membership" type="radio" name="membership" :value="option.value" class="sr-only" />
            <span
              aria-hidden="true"
              class="size-5 shrink-0 rounded-full"
              :class="membership === option.value ? 'border-[6px] border-ink' : 'border-[1.5px] border-edge'"
            />
            <span class="flex min-w-0 flex-col leading-[1.3]">
              <span class="font-semibold">{{ option.title }}</span>
              <span class="text-small text-mute">{{ option.text }}</span>
            </span>
          </label>
          <span v-if="errors.membership" class="text-caption text-like" role="alert">{{ errors.membership[0] }}</span>
        </fieldset>

        <p v-if="failure || errors.avatar || errors.header" class="text-small text-like" role="alert">
          {{ failure || errors.avatar?.[0] || errors.header?.[0] }}
        </p>

        <div class="flex items-center gap-2 pt-1">
          <button type="submit" :class="primaryButton" :disabled="!canSubmit">
            {{ create.isPending.value ? t('webui.common.creating') : t('webui.groups.create_page.create') }}
          </button>
          <RouterLink
            :to="{ name: 'groups' }"
            class="inline-flex h-touch items-center rounded-full px-5 text-[15px] font-semibold text-ink-soft hover:bg-tile"
          >
            {{ t('webui.common.cancel') }}
          </RouterLink>
        </div>
      </div>
    </form>
  </div>
</template>
