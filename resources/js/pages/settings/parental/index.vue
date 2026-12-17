<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsNotice from '@/components/Settings/SettingsNotice.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { childStatus, childTitle, useParentalControls } from '@/composables/useParentalControls'
import { primaryButton } from '@/utils/form'
import { timeAgo } from '@/utils/format'

const { query, unavailable } = useParentalControls()

const overview = computed(() => query.data.value)
const limitText = computed(() => {
  const data = overview.value
  if (!data) {
    return ''
  }
  return `${data.children.length} of ${data.limit} ${data.limit === 1 ? 'child account' : 'child accounts'}`
})
</script>

<template>
  <SettingsPage
    page="Parental controls"
    title="Parental controls"
    description="Set up an account for your child with only the actions and features you allow. They join from an invite we email to them."
  >
    <SettingsSkeleton v-if="query.isPending.value" :rows="2" />

    <SettingsNotice v-else-if="unavailable">
      <p>Parental controls aren't available for your account on this server.</p>
    </SettingsNotice>

    <SettingsLoadError v-else-if="query.isError.value" @retry="query.refetch()" />

    <template v-else-if="overview">
      <p v-if="overview.children.length === 0" class="py-2 text-mute">You aren't managing any child accounts yet.</p>

      <ul v-else class="flex flex-col divide-y divide-line border-y border-line" aria-label="Child accounts">
        <li v-for="child in overview.children" :key="child.id">
          <RouterLink
            :to="{ name: 'settingsParentalManage', params: { id: child.id } }"
            class="-mx-3 flex min-h-[72px] items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-tile"
          >
            <Avatar v-if="child.account" :src="child.account.avatar" :name="child.account.username" :size="44" />
            <span
              v-else
              class="flex size-11 shrink-0 items-center justify-center rounded-full bg-tile"
              aria-hidden="true"
            >
              <AppIcon name="mail-outline" :size="22" />
            </span>
            <span class="flex min-w-0 flex-1 flex-col gap-0.5">
              <span class="truncate text-[15px] font-semibold">{{ childTitle(child) }}</span>
              <span class="truncate text-caption text-mute">
                {{ childStatus(child) }}
                <template v-if="child.updated_at">· Updated {{ timeAgo(child.updated_at) }}</template>
              </span>
            </span>
            <span
              v-if="child.status !== 'active'"
              class="shrink-0 rounded-full border border-line px-2 py-0.5 text-micro font-semibold text-mute"
            >
              {{ child.status === 'invited' ? 'Pending' : 'Joining' }}
            </span>
            <AppIcon name="chevron-forward" :size="18" class="shrink-0 text-dim" />
          </RouterLink>
        </li>
      </ul>

      <div class="flex items-center justify-between gap-4">
        <span class="text-small text-mute">{{ limitText }}</span>
        <RouterLink v-if="overview.can_add" :to="{ name: 'settingsParentalAdd' }" :class="primaryButton">
          Add child
        </RouterLink>
        <span v-else class="text-small text-mute">
          {{ overview.children.length >= overview.limit ? 'Limit reached' : 'Not available right now' }}
        </span>
      </div>
    </template>
  </SettingsPage>
</template>
