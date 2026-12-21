<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import AvatarPair from '@/components/AvatarPair.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import EmojiText from '@/components/EmojiText.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import {
  useMuteGroupPost,
  useUpdateGroupNotificationSettings,
  useUpdateGroupNotify,
} from '@/composables/useGroupNotifications'
import { useToast } from '@/composables/useToast'
import type { GroupNotification, GroupNotifyLevel } from '@/types/groups'
import { timeAgo } from '@/utils/format'
import {
  groupNotificationRoute,
  notificationExcerpt,
  notificationLabel,
  notificationParts,
  NOTIFY_ICONS,
  notifyRowType,
} from '@/utils/groupNotifications'

const props = defineProps<{
  item: GroupNotification
  level: GroupNotifyLevel | null
}>()

const { t } = useI18n()
const toast = useToast()
const mute = useMuteGroupPost()
const settings = useUpdateGroupNotificationSettings()
const notify = useUpdateGroupNotify()
const open = ref(false)

const parts = computed(() => notificationParts(props.item, t))
const excerpt = computed(() => notificationExcerpt(props.item, t))
const lead = computed(() => NOTIFY_ICONS[props.item.type] ?? null)
const accounts = computed(() =>
  props.item.accounts?.length ? props.item.accounts : props.item.account ? [props.item.account] : [],
)
const rowType = computed(() => notifyRowType(props.item.type, t))
const story = computed(() => (props.item.type === 'group:story' && props.item.story?.live ? props.item.story : null))
const canMute = computed(
  () =>
    !!props.item.post_id &&
    !['group:like:summary', 'group:report', 'group:removed', 'group:milestone'].includes(props.item.type),
)

function mutePost() {
  const postId = props.item.post_id
  if (!postId) {
    return
  }
  const id = props.item.group.id
  mute.mutate(
    { id, postId, muted: true },
    {
      onSuccess: () =>
        toast.show({
          message: t('webui.groups.group_notification_row.muted_post'),
          icon: 'volume-mute-outline',
          action: { label: t('webui.common.undo'), run: () => mute.mutate({ id, postId, muted: false }) },
        }),
    },
  )
}

function typeOff() {
  const type = rowType.value
  if (!type) {
    return
  }
  settings.mutate(
    { types: { [type.key]: false } },
    {
      onSuccess: () =>
        toast.show({
          message: t('webui.groups.group_notification_row.type_turned_off', { type: type.label }),
          icon: 'notifications-off-outline',
          action: { label: t('webui.common.undo'), run: () => settings.mutate({ types: { [type.key]: true } }) },
        }),
    },
  )
}

function groupOff() {
  const id = props.item.group.id
  const previous = props.level ?? 'default'
  notify.mutate(
    { id, level: 'off' },
    {
      onSuccess: () =>
        toast.show({
          message: t('webui.groups.group_notification_row.group_turned_off', { name: props.item.group.name }),
          icon: 'notifications-off-outline',
          action:
            previous === 'custom'
              ? undefined
              : { label: t('webui.common.undo'), run: () => notify.mutate({ id, level: previous }) },
        }),
    },
  )
}
</script>

<template>
  <li class="group relative" :data-group-notification="item.type">
    <RouterLink
      :to="groupNotificationRoute(item)"
      :aria-label="notificationLabel(item, t)"
      class="-mx-3 flex items-start gap-3 rounded-2xl px-3 py-3 hover:bg-tile"
    >
      <span class="relative shrink-0">
        <span
          v-if="lead"
          class="flex size-11 items-center justify-center rounded-full bg-tile group-hover:bg-surface"
          :class="lead.tone"
        >
          <AppIcon :name="lead.icon" :size="20" />
        </span>
        <AvatarPair v-else :accounts="accounts" :size="44" />
        <GroupAvatar
          :src="item.group.avatar"
          :name="item.group.name"
          :size="22"
          class="absolute -right-1 -bottom-1 ring-2 ring-bg"
        />
      </span>
      <span class="flex min-w-0 flex-1 flex-col gap-0.5 pt-0.5 leading-[1.35]" :class="story ? 'pr-[116px]' : 'pr-10'">
        <span class="text-[15px] text-pretty">
          <template v-for="(part, index) in parts" :key="index">
            <strong v-if="part.strong" class="font-semibold">{{ part.text }}</strong>
            <template v-else>{{ part.text }}</template>
          </template>
        </span>
        <span v-if="excerpt" class="line-clamp-2 text-small text-ink-soft">
          <EmojiText :text="excerpt" :emojis="item.emojis" />
        </span>
        <time :datetime="item.created_at" class="text-caption text-mute">{{ timeAgo(item.created_at) }}</time>
      </span>
      <span v-if="!item.read" class="mt-2 size-2.5 shrink-0 rounded-full bg-accent">
        <span class="sr-only">{{ t('webui.groups.group_notification_row.unread') }}</span>
      </span>
    </RouterLink>

    <RouterLink
      v-if="story"
      :to="{ name: 'remoteStories', params: { id: story.story_profile_id }, query: { share: story.id } }"
      class="absolute top-1/2 right-16 -translate-y-1/2 rounded-[10px] p-[2px] [background:linear-gradient(45deg,#e3a27c,#b07b62,#7a6a8f)]"
      :aria-label="t('webui.groups.group_notification_row.open_story')"
      data-group-story-ring
    >
      <img
        v-if="story.thumb"
        :src="story.thumb"
        alt=""
        loading="lazy"
        class="block size-10 rounded-[7px] border-2 border-bg bg-tile object-cover"
      />
      <span v-else class="block size-10 rounded-[7px] border-2 border-bg bg-tile" />
    </RouterLink>

    <div
      class="absolute top-2.5 right-7"
      :class="
        open
          ? ''
          : '[@media(hover:hover)]:opacity-0 [@media(hover:hover)]:group-focus-within:opacity-100 [@media(hover:hover)]:group-hover:opacity-100'
      "
    >
      <DropdownMenu
        :label="t('webui.groups.group_notification_row.options')"
        :title="item.group.name"
        :width="280"
        @open="open = true"
        @close="open = false"
      >
        <template #trigger="{ toggle, expanded }">
          <button
            type="button"
            data-group-notification-menu
            class="flex size-9 items-center justify-center rounded-full bg-screen text-ink"
            :aria-label="t('webui.groups.group_notification_row.options')"
            aria-haspopup="menu"
            :aria-expanded="expanded"
            @click="toggle"
          >
            <AppIcon name="ellipsis-horizontal" :size="18" />
          </button>
        </template>
        <DropdownItem v-if="canMute" icon="volume-mute-outline" @select="mutePost">
          {{ t('webui.groups.group_notification_row.mute_post') }}
        </DropdownItem>
        <DropdownItem v-if="rowType" icon="eye-off-outline" @select="typeOff">
          {{ t('webui.groups.group_notification_row.type_off', { type: rowType.label }) }}
        </DropdownItem>
        <DropdownItem v-if="level !== 'off'" icon="notifications-off-outline" @select="groupOff">
          {{ t('webui.groups.group_notification_row.group_off', { name: item.group.name }) }}
        </DropdownItem>
        <DropdownItem icon="settings-outline" :to="{ name: 'settingsGroupNotifications' }">
          {{ t('webui.groups.group_notification_row.settings_link') }}
        </DropdownItem>
      </DropdownMenu>
    </div>
  </li>
</template>
