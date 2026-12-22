<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter, type LocationQueryRaw } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupNotificationRow from '@/components/groups/GroupNotificationRow.vue'
import GroupNotificationsSidebar from '@/components/groups/GroupNotificationsSidebar.vue'
import GroupNotifyMenu from '@/components/groups/GroupNotifyMenu.vue'
import { useMarkGroupNotificationsRead } from '@/composables/useGroupAdmin'
import { useGroupNotificationList, useGroupNotificationSummary } from '@/composables/useGroupNotifications'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import type { GroupNotificationKind } from '@/types/groups'
import { notifyKinds } from '@/utils/groupNotifications'

const KIND_KEYS: GroupNotificationKind[] = ['replies', 'likes', 'busy', 'requests']

const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const kind = computed<GroupNotificationKind | null>(() => {
  const value = route.query.kind
  return typeof value === 'string' && (KIND_KEYS as string[]).includes(value) ? (value as GroupNotificationKind) : null
})
const group = computed<string | null>(() => {
  const value = route.query.group
  return typeof value === 'string' && /^\d+$/.test(value) ? value : null
})

const summary = useGroupNotificationSummary()
const notifications = useGroupNotificationList(kind, group)
const markRead = useMarkGroupNotificationsRead()
const sentinel = ref<HTMLElement | null>(null)
const marked = ref(false)

const list = computed(() => notifications.data.value?.pages.flatMap((page) => page.data) ?? [])
const groups = computed(() => summary.data.value?.groups ?? [])
const picked = computed(() => groups.value.find((item) => item.group.id === group.value) ?? null)
const kinds = computed(() =>
  notifyKinds(t).filter((item) => item.key !== 'requests' || summary.data.value?.staff || kind.value === 'requests'),
)
const levels = computed(() => new Map(groups.value.map((item) => [item.group.id, item.level])))
const filtered = computed(() => kind.value !== null || group.value !== null)

function setFilter(next: { kind?: GroupNotificationKind | null; group?: string | null }) {
  const query: LocationQueryRaw = { ...route.query }
  const nextKind = next.kind === undefined ? kind.value : next.kind
  const nextGroup = next.group === undefined ? group.value : next.group
  delete query.kind
  delete query.group
  if (nextKind) {
    query.kind = nextKind
  }
  if (nextGroup) {
    query.group = nextGroup
  }
  router.replace({ query })
}

function markOnce() {
  if (marked.value || !summary.isFetched.value || !notifications.isFetched.value) {
    return
  }
  if (list.value.some((item) => !item.read) || (summary.data.value?.kinds.all ?? 0) > 0) {
    marked.value = true
    markRead.mutate()
  }
}

watch([list, () => summary.isFetched.value], markOnce, { immediate: true })

useInfiniteScroll(sentinel, () => {
  if (notifications.hasNextPage.value && !notifications.isFetchingNextPage.value) {
    notifications.fetchNextPage()
  }
})

const chip =
  'inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full px-3.5 text-[14px] font-semibold whitespace-nowrap'
</script>

<template>
  <div class="@container flex flex-col" data-group-notifications>
    <div class="flex items-start gap-7">
      <div class="flex min-w-0 flex-1 flex-col gap-3">
        <div class="-mx-1 flex items-center gap-2 overflow-x-auto px-1 pb-1 @4xl:hidden" data-group-notify-chips>
          <DropdownMenu
            :label="t('webui.groups.group_notifications_list.picker_label')"
            :title="t('webui.groups.group_notifications_list.picker_label')"
            :width="300"
          >
            <template #trigger="{ toggle, expanded }">
              <button
                type="button"
                :class="[chip, 'bg-tile pr-2.5 pl-2']"
                aria-haspopup="menu"
                :aria-expanded="expanded"
                data-group-notify-picker
                @click="toggle"
              >
                <GroupAvatar v-if="picked" :src="picked.group.avatar" :name="picked.group.name" :size="22" />
                <AppIcon v-else name="people-outline" :size="18" />
                <span class="max-w-[140px] truncate">
                  {{ picked ? picked.group.name : t('webui.groups.group_notifications_list.all_groups') }}
                </span>
                <AppIcon name="chevron-down" :size="14" />
              </button>
            </template>
            <DropdownItem icon="people-outline" :checked="group === null" @select="setFilter({ group: null })">
              {{ t('webui.groups.group_notifications_list.all_groups') }}
            </DropdownItem>
            <DropdownItem
              v-for="entry in groups"
              :key="entry.group.id"
              :checked="group === entry.group.id"
              :sub="
                entry.unread
                  ? t('webui.groups.group_notifications_list.unread_count', { count: entry.unread })
                  : entry.level === 'off'
                    ? t('webui.common.turned_off')
                    : ''
              "
              @select="setFilter({ group: entry.group.id })"
            >
              {{ entry.group.name }}
            </DropdownItem>
            <DropdownItem icon="settings-outline" divided :to="{ name: 'settingsGroupNotifications' }">
              {{ t('webui.groups.group_notifications_list.settings_link') }}
            </DropdownItem>
          </DropdownMenu>
          <button
            v-for="entry in kinds"
            :key="entry.key ?? 'all'"
            type="button"
            :class="[chip, kind === entry.key ? 'bg-ink text-bg' : 'bg-tile']"
            :aria-pressed="kind === entry.key"
            @click="setFilter({ kind: entry.key })"
          >
            {{ entry.short }}
          </button>
        </div>

        <div v-if="picked" class="flex items-center gap-3 pb-1" data-group-notify-picked>
          <GroupAvatar :src="picked.group.avatar" :name="picked.group.name" :size="40" />
          <div class="flex min-w-0 flex-1 flex-col leading-tight">
            <RouterLink :to="`/groups/${picked.group.id}`" class="truncate text-[17px] font-semibold hover:underline">
              {{ picked.group.name }}
            </RouterLink>
            <span class="text-small text-mute">
              {{
                picked.unread
                  ? t('webui.groups.group_notifications_list.unread_count', { count: picked.unread })
                  : t('webui.groups.group_notifications_list.nothing_new')
              }}
            </span>
          </div>
          <GroupNotifyMenu :group="picked.group" :level="picked.level" variant="pill" />
        </div>

        <div v-if="notifications.isPending.value" class="flex flex-col gap-4 py-2" aria-busy="true">
          <div v-for="index in 5" :key="index" class="flex items-center gap-3">
            <span class="size-11 rounded-full bg-tile" />
            <span class="h-3.5 w-3/5 rounded-full bg-tile" />
          </div>
        </div>

        <p v-else-if="notifications.isError.value" class="py-10 text-center text-mute">
          {{ t('webui.groups.group_notifications_list.load_failed') }}
        </p>

        <div
          v-else-if="list.length === 0"
          class="flex flex-col items-center gap-2 rounded-tile bg-tile px-6 py-12 text-center"
        >
          <AppIcon name="notifications-outline" :size="32" class="text-mute" />
          <p class="font-semibold">
            {{
              filtered
                ? t('webui.groups.group_notifications_list.empty_filtered_title')
                : t('webui.groups.group_notifications_list.nothing_new')
            }}
          </p>
          <p class="max-w-[320px] text-small text-pretty text-mute">
            {{
              filtered
                ? t('webui.groups.group_notifications_list.empty_filtered')
                : t('webui.groups.group_notifications_list.empty_hint')
            }}
          </p>
        </div>

        <ul v-else class="flex flex-col" data-group-notification-list>
          <GroupNotificationRow
            v-for="item in list"
            :key="item.id"
            :item="item"
            :level="levels.get(item.group.id) ?? null"
          />
        </ul>

        <p v-if="notifications.isFetchingNextPage.value" class="py-6 text-center text-small text-mute">
          {{ t('webui.common.loading_more') }}
        </p>
        <div ref="sentinel" class="h-px" />
      </div>

      <div class="hidden @4xl:block">
        <GroupNotificationsSidebar
          :summary="summary.data.value"
          :kind="kind"
          :group="group"
          @kind="(value) => setFilter({ kind: value })"
          @group="(value) => setFilter({ group: value })"
        />
      </div>
    </div>
  </div>
</template>
