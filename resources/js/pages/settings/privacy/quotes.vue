<script setup lang="ts">
import { useMutation } from '@tanstack/vue-query'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { keys } from '@/api/keys'
import { fetchQuoteApprovals, revokeQuoteApproval } from '@/api/settings'
import EmojiText from '@/components/EmojiText.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SettingsList from '@/components/Settings/SettingsList.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import { useSettingsList } from '@/composables/useSettings'
import { cropSrc, cropStyle } from '@/lib/focus'
import { getErrorMessage } from '@/lib/http'
import type { QuoteApproval } from '@/types/settings'
import { timeAgo } from '@/utils/format'
import { secondaryButton } from '@/utils/form'

const { t } = useI18n()

const list = useSettingsList(keys.settingsList('privacy', 'quotes'), fetchQuoteApprovals)
const pending = ref<QuoteApproval | null>(null)

const revoke = useMutation({
  mutationFn: (item: QuoteApproval) => revokeQuoteApproval(item.id),
  onSuccess: (_result, item) => {
    list.removeWhere((entry) => entry.id === item.id)
    pending.value = null
  },
})

function ask(item: QuoteApproval) {
  revoke.reset()
  pending.value = item
}

function thumbnail(item: QuoteApproval): string | null {
  const media = item.status?.media_attachments?.[0]
  return media ? cropSrc(media) || null : null
}

function caption(item: QuoteApproval): string {
  return item.status?.content_text?.trim() || t('webui.settings.privacy_quotes.your_post')
}

function confirmPending() {
  if (pending.value) {
    revoke.mutate(pending.value)
  }
}
</script>

<template>
  <SettingsPage
    page="Quotes of your posts"
    :title="t('webui.settings.shared.quotes_of_your_posts')"
    :description="t('webui.settings.privacy_quotes.description')"
  >
    <SettingsList
      :pending="list.query.isPending.value"
      :error="list.query.isError.value"
      :count="list.items.value.length"
      :has-more="list.query.hasNextPage.value"
      :loading-more="list.query.isFetchingNextPage.value"
      :avatars="false"
      :empty="t('webui.settings.privacy_quotes.empty')"
      @more="list.query.fetchNextPage()"
      @retry="list.query.refetch()"
    >
      <div v-for="item in list.items.value" :key="item.id" class="flex min-h-[76px] items-center gap-3 py-2">
        <img
          v-if="thumbnail(item)"
          :src="thumbnail(item) ?? undefined"
          alt=""
          loading="lazy"
          class="size-14 shrink-0 rounded-lg bg-tile object-cover"
          :style="cropStyle(item.status?.media_attachments?.[0])"
        />
        <span v-else class="size-14 shrink-0 rounded-lg bg-tile" aria-hidden="true" />
        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
          <span class="truncate text-[15px] font-semibold">
            <EmojiText :text="caption(item)" :emojis="item.status?.emojis" />
          </span>
          <span class="truncate text-caption text-mute">
            {{
              item.account
                ? t('webui.settings.privacy_quotes.quoted_by', {
                    acct: item.account.acct,
                    time: timeAgo(item.created_at),
                  })
                : t('webui.settings.privacy_quotes.quoted', { time: timeAgo(item.created_at) })
            }}
          </span>
          <a
            :href="item.quote_url"
            target="_blank"
            rel="noopener noreferrer nofollow"
            class="self-start text-caption font-semibold text-accent"
          >
            {{ t('webui.settings.privacy_quotes.view_quote') }}
          </a>
        </div>
        <button type="button" :class="secondaryButton" @click="ask(item)">{{ t('webui.common.revoke') }}</button>
      </div>
    </SettingsList>
  </SettingsPage>

  <ConfirmModal
    v-if="pending"
    :title="t('webui.settings.privacy_quotes.revoke_title')"
    :body="t('webui.settings.privacy_quotes.revoke_body')"
    :confirm-label="t('webui.common.revoke')"
    :pending-label="t('webui.settings.shared.revoking')"
    tone="danger"
    :pending="revoke.isPending.value"
    :error="revoke.isError.value ? getErrorMessage(revoke.error.value) : ''"
    @confirm="confirmPending"
    @close="pending = null"
  />
</template>
