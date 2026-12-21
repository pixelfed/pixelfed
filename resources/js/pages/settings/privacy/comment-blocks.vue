<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import Avatar from '@/components/Avatar.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import { useCommentBlocks, useUnblockComments } from '@/composables/useProtectedComments'
import { useSession } from '@/composables/useSession'
import { getErrorMessage } from '@/lib/http'

const { t } = useI18n()
const { user } = useSession()
const blocks = useCommentBlocks(null)
const unblock = useUnblockComments()
const failure = computed(() => (unblock.isError.value ? getErrorMessage(unblock.error.value) : ''))
const items = computed(() => blocks.data.value ?? [])
</script>

<template>
  <SettingsPage
    page="Blocked from commenting"
    :title="t('webui.settings.shared.blocked_from_commenting')"
    :description="t('webui.settings.comment_blocks.description')"
  >
    <p v-if="blocks.isPending.value" class="text-small text-mute">{{ t('webui.common.loading') }}</p>
    <p v-else-if="items.length === 0" class="text-small text-mute">{{ t('webui.settings.comment_blocks.empty') }}</p>
    <ul v-else class="flex flex-col divide-y divide-line" data-comment-block-list>
      <li v-for="block in items" :key="block.id" class="flex min-h-16 items-center gap-3 py-2">
        <Avatar v-if="block.account" :src="block.account.avatar" :name="block.account.username" :size="40" />
        <span
          v-else
          class="flex size-10 shrink-0 items-center justify-center rounded-full bg-tile text-small font-bold"
        >
          {{ (block.domain ?? '?').slice(0, 1).toUpperCase() }}
        </span>
        <span class="flex min-w-0 flex-1 flex-col">
          <span class="truncate text-[15px] font-semibold">
            {{ block.account ? block.account.acct : block.domain }}
          </span>
          <span class="text-caption text-mute">
            <template v-if="!block.account">{{ t('webui.settings.comment_blocks.whole_server') }}</template>
            <RouterLink
              v-if="block.status_id && user"
              :to="{ name: 'post', params: { username: user.username, id: block.status_id } }"
              class="underline-offset-2 hover:underline"
            >
              {{ t('webui.settings.comment_blocks.one_post') }}
            </RouterLink>
            <template v-else>{{ t('webui.settings.comment_blocks.all_posts') }}</template>
          </span>
        </span>
        <button
          type="button"
          class="min-h-touch shrink-0 text-small font-semibold text-accent disabled:opacity-40"
          :disabled="unblock.isPending.value"
          @click="unblock.mutate(block.id)"
        >
          {{ t('webui.common.unblock') }}
        </button>
      </li>
    </ul>
    <p v-if="failure" class="text-small text-like" role="alert">{{ failure }}</p>
  </SettingsPage>
</template>
