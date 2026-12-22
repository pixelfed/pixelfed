<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { keys } from '@/api/keys'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupCover from '@/components/groups/GroupCover.vue'
import GroupInviteModal from '@/components/groups/GroupInviteModal.vue'
import GroupJoinButton from '@/components/groups/GroupJoinButton.vue'
import GroupNotifyMenu from '@/components/groups/GroupNotifyMenu.vue'
import GroupPills from '@/components/groups/GroupPills.vue'
import IconButton from '@/components/IconButton.vue'
import { useLayout } from '@/composables/useLayout'
import { useSession } from '@/composables/useSession'
import type { Group } from '@/types/groups'
import { formatCount } from '@/utils/format'
import { groupSearchRoute, searchLock } from '@/utils/groupSearch'
import { GROUP_TABS, groupRoute, groupSettingsRoute, membershipLabel, type GroupTab } from '@/utils/groups'

const props = defineProps<{
  group: Group
  tab: GroupTab
}>()

const { t } = useI18n()
const { active } = useLayout()
const { user } = useSession()
const dropdown = ref<InstanceType<typeof DropdownMenu> | null>(null)
const copied = ref(false)
const copiedHandle = ref(false)
const inviting = ref(false)

const queryClient = useQueryClient()
const remote = computed(() => props.group.remote ?? null)
const lock = computed(() => searchLock(props.group, user.value))
const handle = computed(() => (props.group.acct ? `!${props.group.acct}` : null))
const meta = computed(() => {
  const members = t(
    'webui.groups.group_header.member_count',
    { count: formatCount(props.group.member_count) },
    props.group.member_count,
  )
  return (
    remote.value
      ? [remote.value.software, members]
      : [
          t('webui.groups.group_header.membership_group', { membership: membershipLabel(props.group.membership) }),
          members,
        ]
  )
    .filter(Boolean)
    .join(' · ')
})
const tabs = computed(() =>
  GROUP_TABS.filter((item) => !remote.value || (item.key !== 'topics' && item.key !== 'members')).map((item) => ({
    key: item.key,
    label: t(item.label),
    to: groupRoute(props.group.id, item.key),
    active: item.key === props.tab,
  })),
)

let polls = 0
let timer: ReturnType<typeof setTimeout> | undefined
const confirming = computed(
  () => !!remote.value && props.group.membership !== 'private' && !!props.group.self?.requested,
)

function poll() {
  clearTimeout(timer)
  if (!confirming.value || polls >= 12) {
    return
  }
  timer = setTimeout(() => {
    polls += 1
    queryClient.invalidateQueries({ queryKey: keys.group(props.group.id) })
    poll()
  }, 4000)
}

watch(
  confirming,
  (waiting) => {
    polls = 0
    if (waiting) {
      poll()
    } else {
      clearTimeout(timer)
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => clearTimeout(timer))

async function copyHandle() {
  if (!handle.value) {
    return
  }
  try {
    await navigator.clipboard.writeText(handle.value)
    copiedHandle.value = true
    setTimeout(() => {
      copiedHandle.value = false
      dropdown.value?.close()
    }, 900)
  } catch {
    dropdown.value?.close()
  }
}

async function copyLink() {
  try {
    await navigator.clipboard.writeText(new URL(props.group.url, window.location.origin).toString())
    copied.value = true
    setTimeout(() => {
      copied.value = false
      dropdown.value?.close()
    }, 900)
  } catch {
    dropdown.value?.close()
  }
}
</script>

<template>
  <div class="flex flex-col" :class="active === 'dock' ? 'gap-3.5' : 'gap-[18px]'" data-hero-detail>
    <GroupCover
      :id="group.id"
      :src="group.header"
      :class="active === 'dock' ? 'h-28 rounded-[20px]' : 'h-40 rounded-tile'"
    />

    <header class="flex flex-wrap items-center gap-x-4 gap-y-3">
      <div class="flex min-w-0 flex-1 items-center" :class="active === 'dock' ? 'gap-3' : 'gap-4'">
        <GroupAvatar :src="group.avatar" :name="group.name" :size="active === 'dock' ? 52 : 64" />
        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
          <h1
            class="font-display leading-[1.1] font-bold tracking-[-0.035em] wrap-anywhere"
            :class="active === 'dock' ? 'text-[22px]' : 'text-[28px]'"
          >
            {{ group.name }}
          </h1>
          <span
            v-if="handle"
            class="truncate text-ink-soft"
            :class="active === 'dock' ? 'text-small' : 'text-[14px]'"
            :title="handle"
            data-group-acct
          >
            {{ handle }}
          </span>
          <span class="text-mute" :class="active === 'dock' ? 'text-small' : 'text-[14px]'">{{ meta }}</span>
          <a
            v-if="remote"
            :href="remote.url ?? undefined"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex items-center gap-1 self-start text-mute hover:underline"
            :class="active === 'dock' ? 'text-small' : 'text-[14px]'"
            data-group-host
          >
            <AppIcon name="globe-outline" :size="13" />
            {{ t('webui.groups.group_header.hosted_on', { host: remote.host }) }}
          </a>
        </div>
      </div>

      <div class="flex items-center gap-2" :class="active === 'dock' ? 'w-full' : ''">
        <div :class="active === 'dock' ? 'flex flex-1 [&>*]:flex-1' : 'flex'">
          <GroupJoinButton
            :group="group"
            :block="active === 'dock'"
            :tone="group.self?.is_member ? 'outline' : 'solid'"
          />
        </div>
        <button
          v-if="group.self?.is_member && !remote"
          type="button"
          class="inline-flex h-touch shrink-0 items-center justify-center gap-1.5 rounded-full bg-ink px-[18px] text-[15px] font-semibold text-bg"
          :class="active === 'dock' ? 'flex-1' : ''"
          @click="inviting = true"
        >
          <AppIcon name="person-add-outline" :size="18" />
          {{ t('webui.groups.group_header.invite') }}
        </button>
        <GroupNotifyMenu v-if="group.self?.is_member" :group="group" :level="group.self.notify_level ?? 'default'" />
        <DropdownMenu ref="dropdown" :label="t('webui.groups.group_header.options')" :title="group.name">
          <template #trigger="{ toggle, expanded }">
            <IconButton
              icon="ellipsis-horizontal"
              :label="t('webui.groups.group_header.options')"
              :size="20"
              class="bg-tile"
              aria-haspopup="menu"
              :aria-expanded="expanded"
              @click="toggle"
            />
          </template>
          <DropdownItem
            v-if="group.self?.can_moderate"
            icon="settings-outline"
            :to="groupSettingsRoute(group.id, group.self.can_manage ? 'general' : 'reports')"
          >
            {{ t('webui.groups.group_header.manage') }}
          </DropdownItem>
          <DropdownItem icon="link-outline" keep-open @select="copyLink">
            {{ copied ? t('webui.common.link_copied') : t('webui.common.copy_link') }}
          </DropdownItem>
          <DropdownItem v-if="handle" icon="at-outline" keep-open @select="copyHandle">
            {{ copiedHandle ? t('webui.groups.group_header.handle_copied') : t('webui.common.copy_handle') }}
          </DropdownItem>
          <DropdownItem v-if="remote?.url" icon="open-outline" :href="remote.url" external>
            {{ t('webui.groups.group_header.open_on', { host: remote.host }) }}
          </DropdownItem>
          <DropdownItem v-if="group.founder" icon="person-outline" :to="`/@${group.founder.acct}`">
            {{ t('webui.groups.group_header.view_founder') }}
          </DropdownItem>
        </DropdownMenu>
      </div>
    </header>

    <GroupPills :label="t('webui.groups.group_header.sections')" :items="tabs" />

    <RouterLink
      v-if="!lock"
      :to="groupSearchRoute(group.id)"
      class="flex h-11 items-center gap-2.5 rounded-full bg-tile px-4 text-mute hover:text-ink rail:max-w-[560px]"
      data-group-search-entry
    >
      <AppIcon name="search-outline" :size="18" class="shrink-0" />
      <span class="truncate text-[15px]">{{ t('webui.groups.group_header.search') }}</span>
    </RouterLink>
    <span
      v-else
      class="flex h-11 items-center gap-2.5 rounded-full bg-tile px-4 text-mute opacity-60 rail:max-w-[560px]"
      data-group-search-locked
    >
      <AppIcon name="lock-closed-outline" :size="16" class="shrink-0" />
      <span class="truncate text-[15px]">
        {{
          lock === 'private'
            ? t('webui.groups.group_header.search_members')
            : t('webui.groups.group_header.search_log_in')
        }}
      </span>
    </span>

    <GroupInviteModal v-if="inviting" :group="group" @close="inviting = false" />
  </div>
</template>
