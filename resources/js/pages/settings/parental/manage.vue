<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { keys } from '@/api/keys'
import { cancelChildInvite, stopManagingChild, updateChildPermissions } from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import ChildPermissionsEditor from '@/components/Settings/ChildPermissionsEditor.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SettingsLinkRow from '@/components/Settings/SettingsLinkRow.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsNotice from '@/components/Settings/SettingsNotice.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { childStatus, childTitle, useManagedChild } from '@/composables/useParentalControls'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { ChildPermissions, ManagedChild } from '@/types/settings'
import { formatDate } from '@/utils/format'
import { primaryBlockButton } from '@/utils/form'

const { t } = useI18n()

const route = useRoute()
const router = useRouter()
const queryClient = useQueryClient()

const id = computed(() => String(route.params.id))
const { query, missing } = useManagedChild(id)

const child = computed(() => query.data.value)
const draft = ref<ChildPermissions | null>(null)
const dialog = ref<'save' | 'cancel' | 'stop' | null>(null)
const saved = ref(false)

watch(
  child,
  (value) => {
    if (value) {
      draft.value = { ...value.permissions }
    }
  },
  { immediate: true },
)

const dirty = computed(() => {
  if (!child.value || !draft.value) {
    return false
  }
  const current = child.value.permissions
  return (Object.keys(current) as (keyof ChildPermissions)[]).some((key) => current[key] !== draft.value?.[key])
})

const steps = computed(() => {
  const status = child.value?.status
  return [
    { label: t('webui.settings.parental_manage.step_created'), done: true },
    { label: t('webui.settings.parental_manage.step_emailed'), done: true },
    { label: t('webui.settings.parental_manage.step_joined'), done: status === 'joined' || status === 'active' },
    { label: t('webui.settings.parental_manage.step_active'), done: status === 'active' },
  ]
})

function remember(updated: ManagedChild) {
  queryClient.setQueryData([...keys.settings('parental-controls'), 'child', updated.id], updated)
  queryClient.invalidateQueries({ queryKey: keys.settings('parental-controls'), exact: true })
}

function leave() {
  queryClient.invalidateQueries({ queryKey: keys.settings('parental-controls') })
  router.push({ name: 'settingsParental' })
}

const save = useMutation({
  mutationFn: updateChildPermissions,
  onSuccess: (updated) => {
    remember(updated)
    dialog.value = null
    saved.value = true
  },
})

const cancel = useMutation({
  mutationFn: cancelChildInvite,
  onSuccess: leave,
})

const stop = useMutation({
  mutationFn: stopManagingChild,
  onSuccess: leave,
})

watch(dirty, (value) => {
  if (value) {
    saved.value = false
  }
})

function open(kind: 'save' | 'cancel' | 'stop') {
  save.reset()
  cancel.reset()
  stop.reset()
  dialog.value = kind
}

function passwordError(error: unknown): string {
  return getValidationErrors(error).password?.[0] ?? getErrorMessage(error)
}
</script>

<template>
  <SettingsPage
    page="Parental controls"
    :title="child ? childTitle(child) : t('webui.settings.parental_manage.child_account_fallback')"
    :back="{ to: { name: 'settingsParental' }, label: t('webui.settings.shared.parental_controls') }"
    :status="saved && !dirty ? { label: t('webui.common.saved_status'), tone: 'mute' } : null"
  >
    <SettingsSkeleton v-if="query.isPending.value" :rows="4" />

    <SettingsNotice v-else-if="missing">
      <p>{{ t('webui.settings.parental_manage.not_found') }}</p>
      <RouterLink :to="{ name: 'settingsParental' }" class="font-semibold text-accent">
        {{ t('webui.settings.parental_manage.back_to_parental') }}
      </RouterLink>
    </SettingsNotice>

    <SettingsLoadError v-else-if="query.isError.value" @retry="query.refetch()" />

    <template v-else-if="child && draft">
      <div class="flex items-center gap-4 rounded-tile bg-tile p-5">
        <Avatar v-if="child.account" :src="child.account.avatar" :name="child.account.username" :size="56" />
        <span
          v-else
          class="flex size-14 shrink-0 items-center justify-center rounded-full bg-screen"
          aria-hidden="true"
        >
          <AppIcon name="mail-outline" :size="26" />
        </span>
        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
          <span class="truncate font-display text-title-sm">
            <EmojiText
              v-if="child.account?.display_name"
              :text="child.account.display_name"
              :emojis="child.account.emojis"
            />
            <template v-else>{{ childTitle(child) }}</template>
          </span>
          <span v-if="child.account" class="truncate text-small text-mute">@{{ child.account.acct }}</span>
          <span class="text-caption font-semibold">{{ childStatus(child) }}</span>
        </div>
        <RouterLink
          v-if="child.account"
          :to="`/@${child.account.acct}`"
          class="shrink-0 text-small font-semibold text-accent"
        >
          {{ t('webui.common.view_profile') }}
        </RouterLink>
      </div>

      <ol class="flex flex-col gap-2" :aria-label="t('webui.settings.parental_manage.setup_progress')">
        <li v-for="step in steps" :key="step.label" class="flex items-center gap-3 text-[15px]">
          <AppIcon
            :name="step.done ? 'checkmark-circle' : 'time-outline'"
            :size="20"
            :class="step.done ? 'text-ink' : 'text-dim'"
          />
          <span :class="step.done ? '' : 'text-mute'">{{ step.label }}</span>
          <span class="sr-only">
            {{ step.done ? t('webui.common.done') : t('webui.settings.parental_manage.not_yet') }}
          </span>
        </li>
      </ol>

      <ChildPermissionsEditor v-model="draft" />

      <button type="button" :class="primaryBlockButton" :disabled="!dirty" @click="open('save')">
        {{ t('webui.common.save_changes') }}
      </button>

      <SettingsSection :title="t('webui.settings.parental_manage.details')">
        <div class="flex min-h-14 items-center justify-between gap-4 py-2 text-[15px]">
          <span class="text-mute">{{ t('webui.settings.parental_manage.invite_email') }}</span>
          <span class="min-w-0 truncate font-semibold">{{ child.email }}</span>
        </div>
        <div v-if="child.invited_at" class="flex min-h-14 items-center justify-between gap-4 py-2 text-[15px]">
          <span class="text-mute">{{ t('webui.settings.parental_manage.invited') }}</span>
          <span class="font-semibold">{{ formatDate(child.invited_at) }}</span>
        </div>
      </SettingsSection>

      <SettingsSection v-if="child.status !== 'joined'" :title="t('webui.common.danger_zone')">
        <SettingsLinkRow
          v-if="child.status === 'invited'"
          :label="t('webui.settings.parental_manage.cancel_invite')"
          :hint="t('webui.settings.parental_manage.cancel_invite_hint')"
          tone="danger"
          @click="open('cancel')"
        />
        <SettingsLinkRow
          v-else
          :label="t('webui.settings.parental_manage.stop_managing')"
          :hint="t('webui.settings.parental_manage.stop_managing_hint')"
          tone="danger"
          @click="open('stop')"
        />
      </SettingsSection>
    </template>
  </SettingsPage>

  <ConfirmModal
    v-if="dialog === 'save' && child && draft"
    :title="t('webui.common.save_changes')"
    :body="t('webui.settings.parental_manage.save_body')"
    :confirm-label="t('webui.common.save')"
    :pending-label="t('webui.common.saving')"
    require-password
    :pending="save.isPending.value"
    :error="save.isError.value ? passwordError(save.error.value) : ''"
    @confirm="({ password }) => draft && save.mutate({ id: child!.id, permissions: draft, password })"
    @close="dialog = null"
  />

  <ConfirmModal
    v-if="dialog === 'cancel' && child"
    :title="t('webui.settings.parental_manage.cancel_invite')"
    :body="t('webui.settings.parental_manage.cancel_body', { email: child.email })"
    confirm-label="Cancel invite"
    :pending-label="t('webui.common.cancelling')"
    tone="danger"
    :pending="cancel.isPending.value"
    :error="cancel.isError.value ? getErrorMessage(cancel.error.value) : ''"
    @confirm="cancel.mutate(child!.id)"
    @close="dialog = null"
  />

  <ConfirmModal
    v-if="dialog === 'stop' && child"
    :title="t('webui.settings.parental_manage.stop_managing')"
    :body="t('webui.settings.parental_manage.stop_body', { name: childTitle(child) })"
    confirm-label="Stop managing"
    :pending-label="t('webui.settings.parental_manage.stopping')"
    tone="danger"
    require-password
    :acknowledge="t('webui.settings.parental_manage.acknowledge')"
    :pending="stop.isPending.value"
    :error="stop.isError.value ? passwordError(stop.error.value) : ''"
    @confirm="({ password }) => stop.mutate({ id: child!.id, password })"
    @close="dialog = null"
  />
</template>
