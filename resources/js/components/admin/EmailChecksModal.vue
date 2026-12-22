<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import Avatar from '@/components/Avatar.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import {
  useEmailChecks,
  useIgnoreEmailCheck,
  useRestoreIgnoredEmailChecks,
  useVerifyEmailCheck,
} from '@/composables/useAdminTools'
import { getErrorMessage } from '@/lib/http'
import type { EmailCheck } from '@/types/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'

const emit = defineEmits<{ close: [] }>()

const { t } = useI18n()
const checks = useEmailChecks(true)
const verify = useVerifyEmailCheck()
const ignore = useIgnoreEmailCheck()
const restore = useRestoreIgnoredEmailChecks()

const busy = ref<string | null>(null)
const notice = ref('')
const error = ref('')

const rows = computed(() => checks.data.value?.data ?? [])
const ignored = computed(() => checks.data.value?.ignored ?? 0)

function act(row: EmailCheck, kind: 'verify' | 'ignore') {
  busy.value = row.profile_id
  error.value = ''
  const mutation = kind === 'verify' ? verify : ignore
  mutation.mutate(row.profile_id, {
    onSuccess: () => {
      notice.value = t(
        kind === 'verify'
          ? 'webui.admin.email_checks_modal.verified_notice'
          : 'webui.admin.email_checks_modal.ignored_notice',
        { username: row.username },
      )
    },
    onError: (failure) => (error.value = getErrorMessage(failure, t('webui.admin.email_checks_modal.error_fallback'))),
    onSettled: () => (busy.value = null),
  })
}

function bringBack() {
  error.value = ''
  restore.mutate(undefined, {
    onSuccess: () => (notice.value = t('webui.admin.email_checks_modal.restored_notice')),
    onError: (failure) => (error.value = getErrorMessage(failure, t('webui.admin.email_checks_modal.error_fallback'))),
  })
}
</script>

<template>
  <ModalShell :label="t('webui.admin.email_checks_modal.title')" panel="w-full max-w-[640px]" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.admin.email_checks_modal.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-3 overflow-y-auto px-7 py-5">
        <p class="m-0 text-small text-mute">
          {{ t('webui.admin.email_checks_modal.intro') }}
        </p>
        <p v-if="notice" role="status" class="m-0 rounded-full bg-tile px-4 py-2 text-small font-semibold">
          {{ notice }}
        </p>
        <div v-if="checks.isPending.value" class="flex flex-col gap-2" aria-busy="true">
          <div v-for="n in 3" :key="n" class="h-[60px] rounded-[16px] bg-tile" />
        </div>
        <p v-else-if="!rows.length" class="m-0 rounded-[20px] bg-tile px-5 py-6 text-body text-mute">
          {{ t('webui.admin.email_checks_modal.empty') }}
        </p>
        <ul v-else class="m-0 flex list-none flex-col p-0" :aria-label="t('webui.admin.email_checks_modal.title')">
          <li v-for="row in rows" :key="row.id" class="flex flex-wrap items-center gap-3 border-b border-line py-3">
            <Avatar :src="row.avatar" :name="row.username" :size="40" />
            <span class="flex min-w-0 flex-[1_1_200px] flex-col leading-tight">
              <RouterLink :to="{ name: 'adminUser', params: { id: row.id } }" class="truncate font-semibold">
                @{{ row.username }}
              </RouterLink>
              <span class="truncate text-small text-ink-soft">
                {{ row.email ?? t('webui.admin.email_checks_modal.no_email') }}
              </span>
              <span class="text-caption text-mute">
                {{
                  t(
                    'webui.admin.email_checks_modal.joined_posts',
                    { time: timeAgo(row.created_at), count: formatCount(row.posts) },
                    row.posts,
                  )
                }}
              </span>
            </span>
            <button
              type="button"
              class="h-9 rounded-full px-3 text-caption font-semibold text-ink-soft disabled:opacity-40"
              :aria-label="t('webui.admin.email_checks_modal.ignore_label', { username: row.username })"
              :disabled="busy !== null"
              @click="act(row, 'ignore')"
            >
              {{ t('webui.admin.email_checks_modal.ignore') }}
            </button>
            <button
              type="button"
              class="h-9 rounded-full bg-ink px-4 text-caption font-semibold text-bg disabled:opacity-40"
              :aria-label="t('webui.admin.email_checks_modal.verify_label', { username: row.username })"
              :disabled="busy !== null"
              @click="act(row, 'verify')"
            >
              {{
                busy === row.profile_id && verify.isPending.value
                  ? t('webui.admin.email_checks_modal.verifying')
                  : t('webui.admin.email_checks_modal.verify')
              }}
            </button>
          </li>
        </ul>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="text-caption text-like" role="alert">{{ error }}</span>
        <button v-if="ignored" type="button" :class="textButton" :disabled="restore.isPending.value" @click="bringBack">
          {{ t('webui.admin.email_checks_modal.show_ignored', { count: formatCount(ignored) }) }}
        </button>
        <button type="button" :class="secondaryButton" class="ml-auto" @click="emit('close')">
          {{ t('webui.common.done') }}
        </button>
      </footer>
    </div>
  </ModalShell>
</template>
