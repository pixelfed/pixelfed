<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { fetchAuthorizedApps, revokeAuthorizedApp, type AppFilter } from '@/api/apps'
import { keys } from '@/api/keys'
import AppIcon from '@/components/AppIcon.vue'
import SegmentedTabs from '@/components/SegmentedTabs.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SettingsList from '@/components/Settings/SettingsList.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import { useLayout } from '@/composables/useLayout'
import { useSettingsList } from '@/composables/useSettings'
import { getErrorMessage } from '@/lib/http'
import type { AuthorizedApp } from '@/types/settings'
import { formatDate } from '@/utils/format'
import { secondaryButton } from '@/utils/form'

const { t } = useI18n()

const TABS = computed<{ key: AppFilter; label: string }[]>(() => [
  { key: 'active', label: t('webui.common.active') },
  { key: 'revoked', label: t('webui.settings.applications.tab_revoked') },
])

const { active } = useLayout()
const queryClient = useQueryClient()

const filter = ref<AppFilter>('active')
const pending = ref<AuthorizedApp | null>(null)

const list = useSettingsList(
  () => keys.settingsList('applications', filter.value),
  (pageUrl) => fetchAuthorizedApps(filter.value, pageUrl),
)

const revoke = useMutation({
  mutationFn: ({ app, password }: { app: AuthorizedApp; password: string }) => revokeAuthorizedApp(app.id, password),
  onSuccess: (_result, { app }) => {
    list.removeWhere((entry) => entry.id === app.id)
    queryClient.invalidateQueries({ queryKey: keys.settingsList('applications', 'revoked') })
    pending.value = null
  },
})

function details(app: AuthorizedApp): string {
  const parts = [
    app.created_at ? t('webui.settings.applications.authorized', { date: formatDate(app.created_at) }) : '',
  ]
  if (app.status === 'expired') {
    parts.push(t('webui.settings.applications.expired'))
  } else if (app.status === 'revoked') {
    parts.push(t('webui.settings.applications.tab_revoked'))
  } else if (app.expires_at) {
    parts.push(t('webui.settings.shared.expires', { date: formatDate(app.expires_at) }))
  }
  return parts.filter(Boolean).join(' · ')
}

function ask(app: AuthorizedApp) {
  revoke.reset()
  pending.value = app
}

function confirmRevoke({ password }: { password: string }) {
  if (pending.value) {
    revoke.mutate({ app: pending.value, password })
  }
}
</script>

<template>
  <SettingsPage
    page="Applications"
    :title="t('webui.settings.shared.applications')"
    :description="t('webui.settings.applications.description')"
  >
    <SegmentedTabs
      v-model="filter"
      :options="TABS"
      :label="t('webui.settings.applications.status_label')"
      :variant="active === 'dock' ? 'pill' : 'underline'"
    />

    <SettingsList
      :pending="list.query.isPending.value"
      :error="list.query.isError.value"
      :count="list.items.value.length"
      :has-more="list.query.hasNextPage.value"
      :loading-more="list.query.isFetchingNextPage.value"
      :avatars="false"
      :empty="
        filter === 'active'
          ? t('webui.settings.applications.empty_active')
          : t('webui.settings.applications.empty_revoked')
      "
      @more="list.query.fetchNextPage()"
      @retry="list.query.refetch()"
    >
      <div v-for="app in list.items.value" :key="app.id" class="flex min-h-[72px] items-center gap-3 py-2.5">
        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-tile" aria-hidden="true">
          <AppIcon name="grid-outline" :size="22" />
        </span>
        <div class="flex min-w-0 flex-1 flex-col gap-1">
          <span class="flex items-center gap-2">
            <span class="truncate text-[15px] font-semibold">{{ app.name }}</span>
            <span v-if="app.current_session" class="shrink-0 rounded-full bg-tile px-2 py-0.5 text-micro font-semibold">
              {{ t('webui.settings.applications.this_session') }}
            </span>
          </span>
          <span class="truncate text-caption text-mute">{{ details(app) }}</span>
          <span v-if="app.scopes.length" class="flex flex-wrap gap-1">
            <span
              v-for="scope in app.scopes"
              :key="scope"
              class="rounded-full border border-line px-2 py-px text-micro text-mute"
            >
              {{ scope }}
            </span>
          </span>
        </div>
        <button
          v-if="app.status === 'active' && !app.current_session"
          type="button"
          :class="secondaryButton"
          @click="ask(app)"
        >
          {{ t('webui.common.revoke') }}
        </button>
      </div>
    </SettingsList>
  </SettingsPage>

  <ConfirmModal
    v-if="pending"
    :title="t('webui.settings.shared.revoke_title', { name: pending.name })"
    :body="t('webui.settings.applications.revoke_body')"
    :confirm-label="t('webui.common.revoke')"
    :pending-label="t('webui.settings.shared.revoking')"
    tone="danger"
    require-password
    :pending="revoke.isPending.value"
    :error="revoke.isError.value ? getErrorMessage(revoke.error.value) : ''"
    @confirm="confirmRevoke"
    @close="pending = null"
  />
</template>
