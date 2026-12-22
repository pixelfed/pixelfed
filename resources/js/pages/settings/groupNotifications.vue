<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import EmojiText from '@/components/EmojiText.vue'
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
import { NOTIFY_SECTIONS } from '@/utils/groupNotifications'

const { t } = useI18n()

const LIKE_MODES = computed<{ value: GroupLikeMode; label: string; hint: string }[]>(() => [
  {
    value: 'bundled',
    label: t('webui.settings.group_notifications.like_bundled'),
    hint: t('webui.settings.group_notifications.like_bundled_hint'),
  },
  {
    value: 'daily',
    label: t('webui.settings.group_notifications.like_daily'),
    hint: t('webui.settings.group_notifications.like_daily_hint'),
  },
])

const TYPE_TEXT = computed<Record<GroupNotifyType, { label: string; hint: string }>>(() => ({
  likes: {
    label: t('webui.settings.group_notifications.type_likes'),
    hint: t('webui.settings.group_notifications.type_likes_hint'),
  },
  comment_likes: {
    label: t('webui.settings.group_notifications.type_comment_likes'),
    hint: t('webui.settings.group_notifications.type_comment_likes_hint'),
  },
  comments: {
    label: t('webui.settings.group_notifications.type_comments'),
    hint: t('webui.settings.group_notifications.type_comments_hint'),
  },
  replies: {
    label: t('webui.settings.group_notifications.type_replies'),
    hint: t('webui.settings.group_notifications.type_replies_hint'),
  },
  mentions: {
    label: t('webui.settings.shared.mentions'),
    hint: t('webui.settings.group_notifications.type_mentions_hint'),
  },
  stories: {
    label: t('webui.settings.group_notifications.type_stories'),
    hint: t('webui.settings.group_notifications.type_stories_hint'),
  },
  busy: {
    label: t('webui.settings.group_notifications.type_busy'),
    hint: t('webui.settings.group_notifications.type_busy_hint'),
  },
  threads: {
    label: t('webui.settings.group_notifications.type_threads'),
    hint: t('webui.settings.group_notifications.type_threads_hint'),
  },
  pins: {
    label: t('webui.settings.group_notifications.type_pins'),
    hint: t('webui.settings.group_notifications.type_pins_hint'),
  },
  invites: {
    label: t('webui.settings.group_notifications.type_invites'),
    hint: t('webui.settings.group_notifications.type_invites_hint'),
  },
  approvals: {
    label: t('webui.settings.group_notifications.type_approvals'),
    hint: t('webui.settings.group_notifications.type_approvals_hint'),
  },
  accepted: {
    label: t('webui.settings.group_notifications.type_accepted'),
    hint: t('webui.settings.group_notifications.type_accepted_hint'),
  },
  removals: {
    label: t('webui.settings.group_notifications.type_removals'),
    hint: t('webui.settings.group_notifications.type_removals_hint'),
  },
  requests: {
    label: t('webui.settings.group_notifications.type_requests'),
    hint: t('webui.settings.group_notifications.type_requests_hint'),
  },
  reports: {
    label: t('webui.settings.group_notifications.type_reports'),
    hint: t('webui.settings.group_notifications.type_reports_hint'),
  },
  milestones: {
    label: t('webui.settings.group_notifications.type_milestones'),
    hint: t('webui.settings.group_notifications.type_milestones_hint'),
  },
}))
const SECTION_TITLES = computed<Record<string, string>>(() => ({
  'Your posts and comments': t('webui.settings.group_notifications.section_posts'),
  'Conversations and activity': t('webui.settings.group_notifications.section_activity'),
  Membership: t('webui.settings.group_notifications.section_membership'),
  'Running a group': t('webui.settings.group_notifications.section_running'),
}))
const settings = useGroupNotificationSettings()
const update = useUpdateGroupNotificationSettings()
const status = useSaveStatus(update)
const hasMutes = computed(() => (settings.data.value?.muted_posts ?? 0) > 0)
const mutes = useGroupNotificationMutes(hasMutes)
const unmute = useMuteGroupPost()

const data = computed(() => settings.data.value)
const sections = computed(() =>
  NOTIFY_SECTIONS.filter((section) => !section.staff || data.value?.staff).map((section) => ({
    ...section,
    title: SECTION_TITLES.value[section.title] ?? section.title,
  })),
)
const muted = computed(() => mutes.data.value?.pages.flatMap((page) => page.data) ?? [])

function type(key: GroupNotifyType) {
  return TYPE_TEXT.value[key]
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
    :title="t('webui.settings.shared.groups')"
    :description="t('webui.settings.group_notifications.description')"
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
          <h3 class="text-small font-semibold text-mute">
            {{ t('webui.settings.group_notifications.when_likes_arrive') }}
          </h3>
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
        :title="t('webui.settings.group_notifications.each_group')"
        :footer="t('webui.settings.group_notifications.each_group_footer')"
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

      <SettingsSection
        v-if="hasMutes"
        :title="t('webui.settings.group_notifications.muted_posts')"
        :footer="t('webui.settings.group_notifications.muted_posts_footer')"
      >
        <div v-for="mute in muted" :key="mute.id" class="flex min-h-14 items-center gap-3 py-2">
          <GroupAvatar :src="mute.group.avatar" :name="mute.group.name" :size="36" />
          <RouterLink
            :to="groupPostRoute(mute.group.id, mute.post_id)"
            class="flex min-w-0 flex-1 flex-col gap-0.5 hover:underline"
          >
            <span class="truncate text-[15px]">
              <EmojiText v-if="mute.excerpt" :text="mute.excerpt" :emojis="mute.emojis" />
              <template v-else>{{ t('webui.settings.group_notifications.post_fallback') }}</template>
            </span>
            <span class="truncate text-caption text-mute">{{ mute.group.name }}</span>
          </RouterLink>
          <button
            type="button"
            class="min-h-touch shrink-0 px-2 text-small font-semibold text-accent disabled:opacity-40"
            :disabled="unmute.isPending.value"
            @click="unmute.mutate({ id: mute.group.id, postId: mute.post_id, muted: false })"
          >
            {{ t('webui.common.unmute') }}
          </button>
        </div>
        <button
          v-if="mutes.hasNextPage.value"
          type="button"
          class="min-h-touch text-left text-small font-semibold text-accent"
          @click="mutes.fetchNextPage()"
        >
          {{ t('webui.common.show_more') }}
        </button>
      </SettingsSection>
    </template>
  </SettingsPage>
</template>
