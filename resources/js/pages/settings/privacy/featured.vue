<script setup lang="ts">
import { useMutation } from '@tanstack/vue-query'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { keys } from '@/api/keys'
import { fetchFeaturedCollections, removeFeaturedCollection } from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SettingsList from '@/components/Settings/SettingsList.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import { useSettingsList } from '@/composables/useSettings'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { FeaturedCollection } from '@/types/settings'
import { timeAgo } from '@/utils/format'
import { secondaryButton } from '@/utils/form'

const { t } = useI18n()

const list = useSettingsList(keys.settingsList('privacy', 'featured'), fetchFeaturedCollections)
const pending = ref<FeaturedCollection | null>(null)

const remove = useMutation({
  mutationFn: (item: FeaturedCollection) => removeFeaturedCollection(item.id),
  onSuccess: (_result, item) => {
    list.removeWhere((entry) => entry.id === item.id)
    pending.value = null
  },
})

function openRoute(item: FeaturedCollection) {
  if (item.kit_id) {
    return { name: 'starterKit', params: { id: item.kit_id } }
  }
  return appConfig.remoteKits ? { name: 'openStarterKit', query: { url: item.collection_url } } : null
}

function ask(item: FeaturedCollection) {
  remove.reset()
  pending.value = item
}

function confirmPending() {
  if (pending.value) {
    remove.mutate(pending.value)
  }
}
</script>

<template>
  <SettingsPage
    page="Featured collections"
    :title="t('webui.settings.shared.featured_collections')"
    :description="t('webui.settings.privacy_featured.description')"
  >
    <SettingsList
      :pending="list.query.isPending.value"
      :error="list.query.isError.value"
      :count="list.items.value.length"
      :has-more="list.query.hasNextPage.value"
      :loading-more="list.query.isFetchingNextPage.value"
      :avatars="false"
      :empty="t('webui.settings.privacy_featured.empty')"
      @more="list.query.fetchNextPage()"
      @retry="list.query.refetch()"
    >
      <div v-for="item in list.items.value" :key="item.id" class="flex min-h-[68px] items-center gap-3 py-2">
        <AppIcon name="albums-outline" :size="22" class="shrink-0 text-mute" />
        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
          <RouterLink
            v-if="openRoute(item)"
            :to="openRoute(item)!"
            class="truncate text-[15px] font-semibold"
            data-featured-open
          >
            {{ item.collection_name || t('webui.settings.privacy_featured.untitled') }}
          </RouterLink>
          <a
            v-else
            :href="item.collection_url"
            target="_blank"
            rel="noopener noreferrer nofollow"
            class="truncate text-[15px] font-semibold"
          >
            {{ item.collection_name || 'Untitled collection' }}
          </a>
          <span class="truncate text-caption text-mute">
            <template v-if="item.account">
              {{ t('webui.settings.privacy_featured.by_account', { acct: item.account.acct }) }}
            </template>
            {{ t('webui.settings.privacy_featured.added_time', { time: timeAgo(item.created_at) }) }}
          </span>
        </div>
        <button type="button" :class="secondaryButton" @click="ask(item)">{{ t('webui.common.remove') }}</button>
      </div>
    </SettingsList>
  </SettingsPage>

  <ConfirmModal
    v-if="pending"
    :title="t('webui.settings.privacy_featured.remove_title')"
    :body="t('webui.settings.privacy_featured.remove_body')"
    :confirm-label="t('webui.common.remove')"
    :pending-label="t('webui.common.removing')"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="confirmPending"
    @close="pending = null"
  />
</template>
