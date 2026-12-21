<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { onBeforeRouteLeave, useRouter } from 'vue-router'
import { keys } from '@/api/keys'
import { fetchAccountSettings, updateAccountSettings } from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import ChoiceChips from '@/components/ChoiceChips.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import CollectionStylePicker from '@/components/Settings/CollectionStylePicker.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import KitStylePicker from '@/components/Settings/KitStylePicker.vue'
import PinnedCollectionsField from '@/components/Settings/PinnedCollectionsField.vue'
import ProfileLayoutPicker from '@/components/Settings/ProfileLayoutPicker.vue'
import ProfileLayoutPreview from '@/components/Settings/ProfileLayoutPreview.vue'
import ProfilePostStylePicker from '@/components/Settings/ProfilePostStylePicker.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useProfile } from '@/composables/useAccount'
import { useSelfCollections } from '@/composables/useCollections'
import { useLayout } from '@/composables/useLayout'
import { useSession } from '@/composables/useSession'
import { useSettingHighlight } from '@/composables/useSettingHighlight'
import { getErrorMessage } from '@/lib/http'
import type { ProfileCorners, ProfileDisplay, ProfileLayout, ProfileSpacing } from '@/types/pixelfed'
import type { AccountSettings } from '@/types/settings'
import { primaryButton, secondaryButton } from '@/utils/form'
import { withDisplay } from '@/utils/profileDisplay'

const { t } = useI18n()

interface Draft {
  layout: ProfileLayout
  display: ProfileDisplay
}

const COLUMN_OPTIONS: { value: '2' | '3' | '4'; label: string }[] = [
  { value: '2', label: '2' },
  { value: '3', label: '3' },
  { value: '4', label: '4' },
]
const SPACING_OPTIONS = computed<{ value: ProfileSpacing; label: string }[]>(() => [
  { value: 'none', label: t('webui.common.none') },
  { value: 'small', label: t('webui.settings.shared.small') },
  { value: 'large', label: t('webui.settings.shared.large') },
])
const CORNER_OPTIONS = computed<{ value: ProfileCorners; label: string }[]>(() => [
  { value: 'none', label: t('webui.common.none') },
  { value: 'light', label: t('webui.settings.profile_layout.corners_light') },
  { value: 'rounded', label: t('webui.settings.profile_layout.corners_rounded') },
])
const START_OPTIONS = computed<{ value: ProfileDisplay['start']; label: string }[]>(() => [
  { value: 'posts', label: t('webui.common.posts') },
  { value: 'collections', label: t('webui.common.collections') },
])

const queryClient = useQueryClient()
const router = useRouter()
const { active } = useLayout()

useSettingHighlight()
const { user } = useSession()

const query = useQuery({
  queryKey: keys.settings('account'),
  queryFn: fetchAccountSettings,
  staleTime: 60_000,
})

const mine = useSelfCollections()
const profile = useProfile(() => user.value?.username ?? '')
const hasPins = computed(() => (profile.data.value?.pinned?.length ?? 0) > 0)

const draft = ref<Draft | null>(null)
const previewOpen = ref(false)
const saved = ref(false)
const leaveTarget = ref<string | null>(null)
let leaving = false
let savedTimer: ReturnType<typeof setTimeout> | undefined

function toDraft(settings: AccountSettings): Draft {
  return { layout: settings.profile_layout ?? 'classic', display: withDisplay(settings.profile_display) }
}

const data = computed(() => query.data.value)
const dirty = computed(
  () => !!draft.value && !!data.value && JSON.stringify(draft.value) !== JSON.stringify(toDraft(data.value)),
)
const isRows = computed(() => draft.value?.display.posts === 'rows')
const largePinHint = computed(() => {
  if (!hasPins.value) {
    return t('webui.settings.profile_layout.large_pin_no_pins')
  }
  return isRows.value
    ? t('webui.settings.profile_layout.large_pin_rows')
    : t('webui.settings.profile_layout.large_pin_hint')
})
const columns = computed({
  get: () => String(draft.value?.display.columns ?? 3) as '2' | '3' | '4',
  set: (value: '2' | '3' | '4') => {
    if (draft.value) {
      draft.value.display.columns = Number(value) as ProfileDisplay['columns']
    }
  },
})
const columnsHint = computed(() =>
  isRows.value
    ? t('webui.settings.profile_layout.not_used_rows')
    : draft.value?.display.posts === 'masonry'
      ? t('webui.settings.profile_layout.phones_masonry')
      : t('webui.settings.profile_layout.phones_grid'),
)

watch(
  data,
  (value) => {
    if (value && (!draft.value || !dirty.value)) {
      draft.value = toDraft(value)
    }
  },
  { immediate: true },
)

const save = useMutation({
  mutationFn: (input: Draft) => updateAccountSettings({ profile_layout: input.layout, profile_display: input.display }),
  onSuccess: (response) => {
    queryClient.setQueryData(keys.settings('account'), response)
    queryClient.invalidateQueries({ queryKey: keys.profiles() })
    draft.value = toDraft(response)
    saved.value = true
    clearTimeout(savedTimer)
    savedTimer = setTimeout(() => {
      saved.value = false
    }, 2500)
  },
})

const failure = computed(() => (save.isError.value ? getErrorMessage(save.error.value) : ''))
const barLabel = computed(() => {
  if (failure.value) {
    return failure.value
  }
  if (save.isPending.value) {
    return t('webui.common.saving')
  }
  if (dirty.value) {
    return t('webui.settings.shared.unsaved_changes')
  }
  return saved.value ? t('webui.common.saved_status') : ''
})

function submit() {
  if (draft.value && dirty.value && !save.isPending.value) {
    save.mutate(draft.value)
  }
}

function discard() {
  if (data.value) {
    draft.value = toDraft(data.value)
    save.reset()
  }
}

function onBeforeUnload(event: BeforeUnloadEvent) {
  if (dirty.value) {
    event.preventDefault()
  }
}

function confirmLeave() {
  const target = leaveTarget.value
  leaveTarget.value = null
  if (target) {
    leaving = true
    router.push(target)
  }
}

onBeforeRouteLeave((to) => {
  if (dirty.value && !leaving) {
    leaveTarget.value = to.fullPath
    return false
  }
  return true
})

onMounted(() => window.addEventListener('beforeunload', onBeforeUnload))
onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', onBeforeUnload)
  clearTimeout(savedTimer)
})

const textButton = 'inline-flex h-touch items-center px-2 text-[15px] font-semibold text-accent'
</script>

<template>
  <div class="size-full overflow-y-auto">
    <div
      class="mx-auto flex w-full max-w-[1280px] flex-col gap-8 py-6 lg:flex-row lg:items-start lg:gap-10"
      :class="active === 'dock' ? 'px-4' : 'px-6 lg:px-10'"
    >
      <div class="flex min-w-0 flex-col gap-8 lg:w-[440px] lg:shrink-0">
        <header class="flex flex-col gap-1.5">
          <RouterLink
            :to="{ name: 'settingsProfile' }"
            data-settings-back
            data-page-back
            class="-ml-1 inline-flex min-h-touch items-center gap-1 self-start text-small font-semibold text-mute hover:text-ink"
          >
            <AppIcon name="chevron-back" :size="16" />
            {{ t('webui.common.profile') }}
          </RouterLink>
          <div class="flex items-end justify-between gap-3">
            <h1 class="font-display text-display">{{ t('webui.settings.profile_layout.title') }}</h1>
            <RouterLink
              v-if="user"
              :to="{ name: 'profile', params: { username: user.username } }"
              class="pb-2 text-small font-semibold text-accent"
            >
              {{ t('webui.common.view_profile') }}
            </RouterLink>
          </div>
          <p class="text-pretty text-mute">{{ t('webui.settings.profile_layout.description') }}</p>
        </header>

        <SettingsSkeleton v-if="query.isPending.value" :rows="6" />
        <SettingsLoadError v-else-if="query.isError.value || !draft" @retry="query.refetch()" />

        <template v-else>
          <section class="flex flex-col gap-3" aria-labelledby="layout-look">
            <h3 id="layout-look" class="text-small font-semibold text-mute">{{ t('webui.settings.shared.look') }}</h3>
            <span class="text-[15px]">{{ t('webui.settings.shared.header') }}</span>
            <ProfileLayoutPicker v-model="draft.layout" />
            <span class="mt-2 text-[15px]">{{ t('webui.common.posts') }}</span>
            <ProfilePostStylePicker v-model="draft.display.posts" />
            <fieldset data-columns :disabled="isRows" class="mt-2 flex flex-col gap-2 disabled:opacity-45">
              <legend class="pb-2 text-[15px]">{{ t('webui.settings.shared.columns') }}</legend>
              <ChoiceChips v-model="columns" :options="COLUMN_OPTIONS" :label="t('webui.settings.shared.columns')" />
              <span class="text-caption text-mute">{{ columnsHint }}</span>
            </fieldset>
            <fieldset data-spacing :disabled="isRows" class="mt-2 flex flex-col gap-2 disabled:opacity-45">
              <legend class="pb-2 text-[15px]">{{ t('webui.settings.shared.spacing') }}</legend>
              <ChoiceChips
                v-model="draft.display.spacing"
                :options="SPACING_OPTIONS"
                :label="t('webui.settings.shared.spacing')"
              />
              <span v-if="isRows" class="text-caption text-mute">
                {{ t('webui.settings.profile_layout.not_used_rows') }}
              </span>
            </fieldset>
            <div class="mt-2 flex flex-col gap-2">
              <span class="text-[15px]">{{ t('webui.settings.profile_layout.corners') }}</span>
              <ChoiceChips
                v-model="draft.display.corners"
                :options="CORNER_OPTIONS"
                :label="t('webui.settings.profile_layout.corners')"
              />
              <span class="text-caption text-mute">{{ t('webui.settings.profile_layout.corners_hint') }}</span>
            </div>
          </section>

          <section class="flex flex-col gap-3" aria-labelledby="layout-pinned" data-pinned-section>
            <h3 id="layout-pinned" class="text-small font-semibold text-mute">{{ t('webui.common.pinned') }}</h3>
            <div class="flex flex-col border-y border-line">
              <SwitchRow
                v-model="draft.display.large_pin"
                :label="t('webui.settings.profile_layout.show_pin_bigger')"
                :hint="largePinHint"
                :disabled="!hasPins && !draft.display.large_pin"
              />
            </div>
            <span class="mt-2 text-[15px]">{{ t('webui.settings.profile_layout.pinned_collections') }}</span>
            <PinnedCollectionsField
              v-model="draft.display.pinned_collections"
              :collections="mine.data.value ?? []"
              :loading="mine.isPending.value"
            />
            <span class="text-caption text-mute">{{ t('webui.settings.profile_layout.pinned_collections_hint') }}</span>
            <span class="mt-2 text-[15px]">{{ t('webui.settings.profile_layout.collection_style') }}</span>
            <CollectionStylePicker v-model="draft.display.collection_style" />
          </section>

          <section class="flex flex-col gap-3" aria-labelledby="layout-tabs">
            <h3 id="layout-tabs" class="text-small font-semibold text-mute">
              {{ t('webui.settings.profile_layout.tabs') }}
            </h3>
            <span class="text-[15px]">{{ t('webui.settings.profile_layout.start_on') }}</span>
            <ChoiceChips
              v-model="draft.display.start"
              :options="START_OPTIONS"
              :label="t('webui.settings.profile_layout.start_on')"
            />
            <div class="mt-2 flex flex-col border-t border-line">
              <SwitchRow
                v-model="draft.display.shares"
                :label="t('webui.settings.profile_layout.show_shares')"
                :hint="t('webui.settings.profile_layout.show_shares_hint')"
              />
              <SwitchRow
                v-model="draft.display.switch"
                :label="t('webui.settings.profile_layout.switch_views')"
                :hint="t('webui.settings.profile_layout.switch_views_hint')"
              />
            </div>
            <span class="mt-2 text-[15px]">{{ t('webui.settings.shared.starter_kits') }}</span>
            <KitStylePicker v-model="draft.display.kit_style" />
            <span class="text-caption text-mute">{{ t('webui.settings.profile_layout.starter_kits_hint') }}</span>
          </section>

          <div
            class="sticky z-20 flex items-center gap-3 rounded-full border border-line bg-surface py-2 pr-2 pl-5 shadow-dock"
            :class="active === 'dock' ? 'bottom-4' : 'bottom-6'"
          >
            <button type="button" :class="[textButton, 'lg:hidden']" @click="previewOpen = true">
              {{ t('webui.common.preview') }}
            </button>
            <span
              class="min-w-0 flex-1 truncate text-small"
              :class="failure ? 'text-like' : 'text-mute'"
              :role="failure ? 'alert' : 'status'"
            >
              {{ barLabel }}
            </span>
            <button
              v-if="dirty"
              type="button"
              :class="secondaryButton"
              :disabled="save.isPending.value"
              @click="discard"
            >
              {{ t('webui.common.discard') }}
            </button>
            <button type="button" :class="primaryButton" :disabled="!dirty || save.isPending.value" @click="submit">
              {{ save.isPending.value ? t('webui.common.saving') : t('webui.common.save') }}
            </button>
          </div>
        </template>
      </div>

      <div v-if="draft" class="hidden min-w-0 flex-1 lg:sticky lg:top-6 lg:block">
        <ProfileLayoutPreview :layout="draft.layout" :display="draft.display" />
      </div>
    </div>

    <ModalShell
      v-if="previewOpen && draft"
      :label="t('webui.common.preview')"
      padding="p-3 sm:p-6"
      panel="w-full max-w-[720px]"
      @close="previewOpen = false"
    >
      <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
        <header class="flex h-14 shrink-0 items-center justify-between gap-3 pr-2 pl-5">
          <h2 class="font-display text-title-sm">{{ t('webui.common.preview') }}</h2>
          <IconButton icon="close" :label="t('webui.common.close')" @click="previewOpen = false" />
        </header>
        <div class="min-h-0 overflow-y-auto px-2 pb-2">
          <ProfileLayoutPreview :layout="draft.layout" :display="draft.display" />
        </div>
      </div>
    </ModalShell>

    <ConfirmModal
      v-if="leaveTarget"
      :title="t('webui.settings.shared.leave_without_saving')"
      :body="t('webui.settings.profile_layout.leave_body')"
      :confirm-label="t('webui.common.leave')"
      tone="danger"
      @confirm="confirmLeave"
      @close="leaveTarget = null"
    />
  </div>
</template>
