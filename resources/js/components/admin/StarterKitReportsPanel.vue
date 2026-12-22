<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useCloseStarterKitReports, useStarterKitReports } from '@/composables/useAdminContent'
import { getErrorMessage } from '@/lib/http'
import type { AdminStarterKit, StarterKitAction } from '@/types/admin'
import { primaryButton, secondaryButton, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'

const props = defineProps<{
  kit: AdminStarterKit
  pending?: boolean
}>()

const emit = defineEmits<{
  close: []
  act: [action: StarterKitAction]
  remove: []
  block: []
}>()

const { t } = useI18n()
const { can } = useAdminSession()
const details = useStarterKitReports(() => props.kit.id)
const dismiss = useCloseStarterKitReports()

const data = computed(() => details.data.value ?? null)
const open = computed(() => data.value?.reports.length ?? props.kit.reports)
const busy = computed(() => props.pending || dismiss.isPending.value)

function closeReports() {
  dismiss.mutate(props.kit.id, { onSuccess: () => emit('close') })
}

const danger =
  'inline-flex h-10 items-center rounded-full border-[1.5px] border-like px-[18px] text-[14px] font-semibold text-like disabled:opacity-40'
</script>

<template>
  <ModalShell
    :label="t('webui.admin.starter_kit_reports_panel.label', { name: kit.name })"
    panel="w-full max-w-[520px]"
    @close="emit('close')"
  >
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" data-kit-reports>
      <header class="flex shrink-0 items-center gap-3 border-b border-line py-3 pr-3 pl-6">
        <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
          <h2 class="truncate font-display text-title-sm">{{ kit.name }}</h2>
          <span class="truncate text-small text-mute">
            {{
              t('webui.admin.starter_kit_reports_panel.summary', {
                owner: kit.owner?.acct ?? t('webui.admin.starter_kit_reports_panel.unknown_owner'),
                people: t(
                  'webui.admin.starter_kit_reports_panel.people_count',
                  { count: formatCount(kit.people) },
                  kit.people,
                ),
                follows: t(
                  'webui.admin.starter_kit_reports_panel.follow_count',
                  { count: formatCount(kit.follows) },
                  kit.follows,
                ),
              })
            }}
          </span>
        </span>
        <RouterLink
          :to="{ name: 'starterKit', params: { id: kit.id } }"
          class="shrink-0 px-2 text-small font-semibold text-accent"
        >
          {{ t('webui.admin.starter_kit_reports_panel.open_kit') }}
        </RouterLink>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-col gap-3 overflow-y-auto px-6 py-4">
        <span class="text-small font-semibold text-mute">
          {{ t('webui.admin.starter_kit_reports_panel.open_reports', { count: formatCount(open) }, open) }}
        </span>

        <div v-if="details.isPending.value" class="flex flex-col gap-2" aria-busy="true">
          <span class="h-8 w-2/3 rounded-full bg-tile" />
          <span v-for="index in 2" :key="index" class="h-12 rounded-xl bg-tile" />
        </div>

        <p v-else-if="details.isError.value" class="text-small text-like" role="alert">
          {{ getErrorMessage(details.error.value, t('webui.admin.starter_kit_reports_panel.load_failed')) }}
        </p>

        <template v-else-if="data">
          <div class="flex flex-wrap gap-1.5" data-kit-report-reasons>
            <span
              v-for="reason in data.reasons"
              :key="reason.type"
              class="inline-flex h-[30px] items-center gap-1.5 rounded-full px-3 text-[13px] ring-1 ring-line ring-inset"
            >
              {{ reason.label }}
              <b>{{ formatCount(reason.count) }}</b>
            </span>
          </div>

          <ul class="flex flex-col">
            <li
              v-for="report in data.reports"
              :key="report.id"
              class="flex gap-2.5 border-t border-line py-2.5"
              data-kit-report-entry
            >
              <Avatar :src="report.reporter?.avatar ?? null" :name="report.reporter?.acct ?? ''" :size="28" />
              <span class="flex min-w-0 flex-1 flex-col gap-0.5 leading-[1.35]">
                <span class="text-[13px]">
                  <RouterLink
                    v-if="report.reporter?.user_id && can('users.view')"
                    :to="{ name: 'adminUser', params: { id: report.reporter.user_id } }"
                    class="font-semibold"
                  >
                    {{ report.reporter.acct }}
                  </RouterLink>
                  <b v-else class="font-semibold">
                    {{ report.reporter?.acct ?? t('webui.admin.starter_kit_reports_panel.someone') }}
                  </b>
                  <span class="text-mute">
                    {{
                      t('webui.admin.starter_kit_reports_panel.report_meta', {
                        label: report.label,
                        time: timeAgo(report.created_at, 'short'),
                      })
                    }}
                  </span>
                </span>
                <span v-if="report.note" class="text-[14px] break-words whitespace-pre-line">{{ report.note }}</span>
              </span>
            </li>
          </ul>

          <p v-if="!data.reports.length" class="flex items-center gap-2 text-small text-mute">
            <AppIcon name="checkmark-circle" :size="16" />
            {{ t('webui.admin.starter_kit_reports_panel.none_left') }}
          </p>
        </template>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center gap-2 border-t border-line px-6 py-3.5">
        <button v-if="!kit.hidden" type="button" :class="primaryButton" :disabled="busy" @click="emit('act', 'hide')">
          {{
            kit.remote
              ? t('webui.admin.starter_kit_reports_panel.hide_here')
              : t('webui.admin.starter_kit_reports_panel.hide')
          }}
        </button>
        <button
          v-if="!kit.sensitive_by_staff"
          type="button"
          :class="secondaryButton"
          :disabled="busy"
          @click="emit('act', 'sensitive')"
        >
          {{
            kit.remote
              ? t('webui.admin.starter_kit_reports_panel.sensitive_here')
              : t('webui.admin.starter_kit_reports_panel.sensitive')
          }}
        </button>
        <button
          v-if="kit.remote && !kit.server_blocked"
          type="button"
          :class="danger"
          :disabled="busy"
          @click="emit('block')"
        >
          {{ t('webui.admin.starter_kit_reports_panel.block_domain', { domain: kit.domain }) }}
        </button>
        <button v-else-if="!kit.remote" type="button" :class="danger" :disabled="busy" @click="emit('remove')">
          {{ t('webui.admin.starter_kit_reports_panel.remove_kit') }}
        </button>
        <button
          v-if="open"
          type="button"
          :class="textButton"
          class="ml-auto"
          :disabled="busy"
          data-kit-reports-dismiss
          @click="closeReports"
        >
          {{ t('webui.admin.starter_kit_reports_panel.close_without_action') }}
        </button>
        <p v-if="dismiss.isError.value" class="w-full text-small text-like" role="alert">
          {{ getErrorMessage(dismiss.error.value, t('webui.admin.starter_kit_reports_panel.close_failed')) }}
        </p>
      </footer>
    </div>
  </ModalShell>
</template>
