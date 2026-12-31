<script setup lang="ts">
import { computed, ref } from 'vue'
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
import { formatCount, pluralize, timeAgo } from '@/utils/format'

const emit = defineEmits<{ close: [] }>()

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
      notice.value = kind === 'verify' ? `@${row.username}'s email is verified.` : `@${row.username} is ignored.`
    },
    onError: (failure) => (error.value = getErrorMessage(failure, 'That did not work.')),
    onSettled: () => (busy.value = null),
  })
}

function bringBack() {
  error.value = ''
  restore.mutate(undefined, {
    onSuccess: () => (notice.value = 'Ignored requests are back in the list.'),
    onError: (failure) => (error.value = getErrorMessage(failure, 'That did not work.')),
  })
}
</script>

<template>
  <ModalShell label="Email checks" panel="w-full max-w-[640px]" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Email checks</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-3 overflow-y-auto px-7 py-5">
        <p class="m-0 text-small text-mute">
          These people never got their verification email and asked for a hand. Verify the ones that look real.
        </p>
        <p v-if="notice" role="status" class="m-0 rounded-full bg-tile px-4 py-2 text-small font-semibold">
          {{ notice }}
        </p>
        <div v-if="checks.isPending.value" class="flex flex-col gap-2" aria-busy="true">
          <div v-for="n in 3" :key="n" class="h-[60px] rounded-[16px] bg-tile" />
        </div>
        <p v-else-if="!rows.length" class="m-0 rounded-[20px] bg-tile px-5 py-6 text-body text-mute">
          Nobody is waiting for an email check.
        </p>
        <ul v-else class="m-0 flex list-none flex-col p-0" aria-label="Email checks">
          <li v-for="row in rows" :key="row.id" class="flex flex-wrap items-center gap-3 border-b border-line py-3">
            <Avatar :src="row.avatar" :name="row.username" :size="40" />
            <span class="flex min-w-0 flex-[1_1_200px] flex-col leading-tight">
              <RouterLink :to="{ name: 'adminUser', params: { id: row.id } }" class="truncate font-semibold">
                @{{ row.username }}
              </RouterLink>
              <span class="truncate text-small text-ink-soft">{{ row.email ?? 'No email' }}</span>
              <span class="text-caption text-mute">
                Joined {{ timeAgo(row.created_at) }} · {{ pluralize(row.posts, 'post', 'posts') }}
              </span>
            </span>
            <button
              type="button"
              class="h-9 rounded-full px-3 text-caption font-semibold text-ink-soft disabled:opacity-40"
              :aria-label="`Ignore @${row.username}`"
              :disabled="busy !== null"
              @click="act(row, 'ignore')"
            >
              Ignore
            </button>
            <button
              type="button"
              class="h-9 rounded-full bg-primary px-4 text-caption font-semibold text-on-primary disabled:opacity-40"
              :aria-label="`Verify @${row.username}`"
              :disabled="busy !== null"
              @click="act(row, 'verify')"
            >
              {{ busy === row.profile_id && verify.isPending.value ? 'Verifying' : 'Verify' }}
            </button>
          </li>
        </ul>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="text-caption text-like" role="alert">{{ error }}</span>
        <button v-if="ignored" type="button" :class="textButton" :disabled="restore.isPending.value" @click="bringBack">
          Show {{ formatCount(ignored) }} ignored
        </button>
        <button type="button" :class="secondaryButton" class="ml-auto" @click="emit('close')">Done</button>
      </footer>
    </div>
  </ModalShell>
</template>
