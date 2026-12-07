<script setup lang="ts">
import { computed } from 'vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupNotifyMenu from '@/components/groups/GroupNotifyMenu.vue'
import RadioList from '@/components/Settings/RadioList.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import {
  useGroupNotificationMutes,
  useGroupNotificationSettings,
  useMuteGroupPost,
  useUpdateGroupNotificationSettings,
} from '@/composables/useGroupNotifications'
import { useSaveStatus } from '@/composables/useSettings'
import type { GroupLikeMode, GroupNotifyType } from '@/types/groups'
import { groupPostRoute } from '@/utils/groups'
import { NOTIFY_TYPES } from '@/utils/groupNotifications'

const SECTIONS: { title: string; keys: GroupNotifyType[]; staff?: boolean }[] = [
  { title: 'Your posts and comments', keys: ['likes', 'comments', 'replies'] },
  { title: 'Membership', keys: ['invites', 'approvals'] },
  { title: 'Running a group', keys: ['requests'], staff: true },
]

const LIKE_MODES: { value: GroupLikeMode; label: string; hint: string }[] = [
  { value: 'bundled', label: 'As they come', hint: 'One row per post that keeps updating' },
  { value: 'daily', label: 'Once a day', hint: 'One summary a day across all your groups' },
]

const settings = useGroupNotificationSettings()
const update = useUpdateGroupNotificationSettings()
const status = useSaveStatus(update)
const hasMutes = computed(() => (settings.data.value?.muted_posts ?? 0) > 0)
const mutes = useGroupNotificationMutes(hasMutes)
const unmute = useMuteGroupPost()

const data = computed(() => settings.data.value)
const sections = computed(() => SECTIONS.filter((section) => !section.staff || data.value?.staff))
const muted = computed(() => mutes.data.value?.pages.flatMap((page) => page.data) ?? [])

function type(key: GroupNotifyType) {
  return NOTIFY_TYPES.find((item) => item.key === key)!
}

function setType(key: GroupNotifyType, value: boolean) {
  update.mutate({ types: { [key]: value } })
}

function setLikeMode(mode: GroupLikeMode | null) {
  if (mode) {
    update.mutate({ like_mode: mode })
  }
}
</script>

<template>
  <SettingsPage
    page="Group notifications"
    title="Groups"
    description="These apply to every group unless a group has its own setting."
    :status="status"
  >
    <SettingsSkeleton v-if="settings.isPending.value" :rows="6" />
    <SettingsLoadError v-else-if="settings.isError.value" @retry="settings.refetch()" />

    <template v-else-if="data">
      <template v-for="(section, index) in sections" :key="section.title">
        <SettingsSection :title="section.title">
          <SwitchRow
            v-for="key in section.keys"
            :key="key"
            :model-value="data.types[key]"
            :label="type(key).label"
            :hint="type(key).hint"
            @update:model-value="(value) => setType(key, value)"
          />
        </SettingsSection>

        <section v-if="index === 0 && data.types.likes" class="flex flex-col gap-1.5" data-setting="When likes arrive">
          <h3 class="text-small font-semibold text-mute">When likes arrive</h3>
          <RadioList
            :model-value="data.like_mode"
            name="group-like-mode"
            :options="LIKE_MODES"
            @update:model-value="setLikeMode"
          />
        </section>
      </template>

      <SettingsSection
        v-if="data.groups.length"
        title="Each group"
        footer="Every post adds a notification for each new post. Off keeps requests and approvals coming."
      >
        <div
          v-for="entry in data.groups"
          :key="entry.group.id"
          class="flex min-h-14 items-center gap-3 py-2"
          :data-group-notify-row="entry.group.id"
        >
          <GroupAvatar :src="entry.group.avatar" :name="entry.group.name" :size="36" />
          <RouterLink :to="`/groups/${entry.group.id}`" class="min-w-0 flex-1 truncate text-[15px] hover:underline">
            {{ entry.group.name }}
          </RouterLink>
          <GroupNotifyMenu :group="entry.group" :level="entry.level" variant="pill" />
        </div>
      </SettingsSection>

      <SettingsSection v-if="hasMutes" title="Muted posts" footer="You won't hear about these posts.">
        <div v-for="mute in muted" :key="mute.id" class="flex min-h-14 items-center gap-3 py-2">
          <GroupAvatar :src="mute.group.avatar" :name="mute.group.name" :size="36" />
          <RouterLink
            :to="groupPostRoute(mute.group.id, mute.post_id)"
            class="flex min-w-0 flex-1 flex-col gap-0.5 hover:underline"
          >
            <span class="truncate text-[15px]">{{ mute.excerpt ?? 'Post' }}</span>
            <span class="truncate text-caption text-mute">{{ mute.group.name }}</span>
          </RouterLink>
          <button
            type="button"
            class="min-h-touch shrink-0 px-2 text-small font-semibold text-accent disabled:opacity-40"
            :disabled="unmute.isPending.value"
            @click="unmute.mutate({ id: mute.group.id, postId: mute.post_id, muted: false })"
          >
            Unmute
          </button>
        </div>
        <button
          v-if="mutes.hasNextPage.value"
          type="button"
          class="min-h-touch text-left text-small font-semibold text-accent"
          @click="mutes.fetchNextPage()"
        >
          Show more
        </button>
      </SettingsSection>
    </template>
  </SettingsPage>
</template>
