<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import AvatarPair from '@/components/AvatarPair.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import {
  useMuteGroupPost,
  useUpdateGroupNotificationSettings,
  useUpdateGroupNotify,
} from '@/composables/useGroupNotifications'
import { useToast } from '@/composables/useToast'
import type { GroupNotification, GroupNotifyLevel } from '@/types/groups'
import { timeAgo } from '@/utils/format'
import { notificationExcerpt, notificationLabel, notificationParts } from '@/utils/groupNotifications'
import { notificationRoute } from '@/utils/groups'

const props = defineProps<{
  item: GroupNotification
  level: GroupNotifyLevel | null
}>()

const toast = useToast()
const mute = useMuteGroupPost()
const settings = useUpdateGroupNotificationSettings()
const notify = useUpdateGroupNotify()
const open = ref(false)

const parts = computed(() => notificationParts(props.item))
const excerpt = computed(() => notificationExcerpt(props.item))
const summary = computed(() => props.item.type === 'group:like:summary')
const accounts = computed(() => (props.item.accounts?.length ? props.item.accounts : [props.item.account]))
const isLike = computed(() => props.item.type === 'group:like' || summary.value)
const canMute = computed(() => !!props.item.post_id && props.item.type !== 'group:like:summary')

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
          message: 'Muted this post',
          icon: 'volume-mute-outline',
          action: { label: 'Undo', run: () => mute.mutate({ id, postId, muted: false }) },
        }),
    },
  )
}

function likesOff() {
  settings.mutate(
    { types: { likes: false } },
    {
      onSuccess: () =>
        toast.show({
          message: 'Likes turned off',
          icon: 'heart-outline',
          action: { label: 'Undo', run: () => settings.mutate({ types: { likes: true } }) },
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
          message: `${props.item.group.name} turned off`,
          icon: 'notifications-off-outline',
          action:
            previous === 'custom' ? undefined : { label: 'Undo', run: () => notify.mutate({ id, level: previous }) },
        }),
    },
  )
}
</script>

<template>
  <li class="group relative" :data-group-notification="item.type">
    <RouterLink
      :to="notificationRoute(item)"
      :aria-label="notificationLabel(item)"
      class="-mx-3 flex items-start gap-3 rounded-2xl px-3 py-3 hover:bg-tile"
    >
      <span class="relative shrink-0">
        <span
          v-if="summary"
          class="flex size-11 items-center justify-center rounded-full bg-tile text-like group-hover:bg-surface"
        >
          <AppIcon name="heart" :size="20" />
        </span>
        <AvatarPair v-else :accounts="accounts" :size="44" />
        <GroupAvatar
          :src="item.group.avatar"
          :name="item.group.name"
          :size="22"
          class="absolute -right-1 -bottom-1 ring-2 ring-bg"
        />
      </span>
      <span class="flex min-w-0 flex-1 flex-col gap-0.5 pt-0.5 pr-10 leading-[1.35]">
        <span class="text-[15px] text-pretty">
          <template v-for="(part, index) in parts" :key="index">
            <strong v-if="part.strong" class="font-semibold">{{ part.text }}</strong>
            <template v-else>{{ part.text }}</template>
          </template>
        </span>
        <span v-if="excerpt" class="line-clamp-2 text-small text-ink-soft">{{ excerpt }}</span>
        <time :datetime="item.created_at" class="text-caption text-mute">{{ timeAgo(item.created_at) }}</time>
      </span>
      <span v-if="!item.read" class="mt-2 size-2.5 shrink-0 rounded-full bg-accent">
        <span class="sr-only">New</span>
      </span>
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
        label="Notification options"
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
            aria-label="Notification options"
            aria-haspopup="menu"
            :aria-expanded="expanded"
            @click="toggle"
          >
            <AppIcon name="ellipsis-horizontal" :size="18" />
          </button>
        </template>
        <DropdownItem v-if="canMute" icon="volume-mute-outline" @select="mutePost">Mute this post</DropdownItem>
        <DropdownItem v-if="isLike" icon="heart-outline" @select="likesOff">Turn off likes everywhere</DropdownItem>
        <DropdownItem v-if="level !== 'off'" icon="notifications-off-outline" @select="groupOff">
          Turn off {{ item.group.name }}
        </DropdownItem>
        <DropdownItem icon="settings-outline" :to="{ name: 'settingsGroupNotifications' }">
          Notification settings
        </DropdownItem>
      </DropdownMenu>
    </div>
  </li>
</template>
