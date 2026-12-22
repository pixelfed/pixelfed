<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import GroupPostEditModal from '@/components/groups/GroupPostEditModal.vue'
import GroupReportModal from '@/components/groups/GroupReportModal.vue'
import IconButton from '@/components/IconButton.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useBlockAccount } from '@/composables/useGroupAdmin'
import { useDeleteGroupPost, useEndGroupPoll, useLockGroupPost, usePinGroupPost } from '@/composables/useGroups'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { useStoryComposerState } from '@/composables/useStoryComposer'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import type { GroupPost } from '@/types/groups'
import { groupPostRoute, groupPostUrl, groupRoute } from '@/utils/groups'

const props = withDefaults(
  defineProps<{
    post: GroupPost
    canModerate?: boolean
    canReport?: boolean
    detail?: boolean
  }>(),
  {
    canModerate: false,
    canReport: false,
    detail: false,
  },
)

const { t } = useI18n()
const { user } = useSession()
const { config } = useSiteConfig()
const storyComposer = useStoryComposerState()
const router = useRouter()
const remove = useDeleteGroupPost()
const pin = usePinGroupPost()
const lock = useLockGroupPost()
const endPoll = useEndGroupPoll()
const block = useBlockAccount(() => props.post.group_id)
const toast = useToast()

const dropdown = ref<InstanceType<typeof DropdownMenu> | null>(null)
const copied = ref(false)
const confirming = ref(false)
const reporting = ref(false)
const editing = ref(false)
const ending = ref(false)
const blocking = ref(false)
const removeContent = ref(true)

const isAuthor = computed(() => user.value?.id === props.post.account.id)
const canDelete = computed(
  () => user.value?.id === props.post.account.id || props.canModerate || !!user.value?.is_admin,
)
const profileRoute = computed(() => ({ name: 'profile', params: { username: props.post.account.acct } }))
const canEndPoll = computed(
  () =>
    !!props.post.poll && !props.post.poll.expired && !props.post.poll.remote && (isAuthor.value || props.canModerate),
)
const storyShareable = computed(
  () => !!user.value && config.value?.features?.stories === true && !!props.post.story_shareable,
)

async function copyLink() {
  try {
    await navigator.clipboard.writeText(groupPostUrl(props.post.group_id, props.post.id))
    copied.value = true
    setTimeout(() => {
      copied.value = false
      dropdown.value?.close()
    }, 900)
  } catch {
    dropdown.value?.close()
  }
}

function togglePin() {
  const pinned = !props.post.pinned
  pin.mutate(
    { post: props.post, pinned },
    {
      onSuccess: () =>
        toast.show({
          message: pinned
            ? t('webui.groups.group_post_menu.pinned_toast')
            : t('webui.groups.group_post_menu.unpinned_toast'),
          icon: 'pin-outline',
        }),
      onError: (error) => toast.show({ message: getErrorMessage(error, t('webui.groups.group_post_menu.pin_failed')) }),
    },
  )
}

function toggleLock() {
  const locked = !props.post.comments_disabled
  lock.mutate(
    { post: props.post, locked },
    {
      onSuccess: () =>
        toast.show({
          message: locked
            ? t('webui.groups.group_post_menu.comments_off_toast')
            : t('webui.groups.group_post_menu.comments_on_toast'),
          icon: 'lock-closed-outline',
        }),
      onError: (error) =>
        toast.show({ message: getErrorMessage(error, t('webui.groups.group_post_menu.action_failed')) }),
    },
  )
}

function openBlock() {
  removeContent.value = true
  block.reset()
  blocking.value = true
}

function onBlock() {
  block.mutate(
    { profile_id: props.post.account.id, remove_content: removeContent.value },
    {
      onSuccess: () => {
        blocking.value = false
        toast.show({
          message: t('webui.groups.group_post_menu.blocked_toast', { name: props.post.account.username }),
          icon: 'ban-outline',
        })
        if (removeContent.value && props.detail) {
          router.replace(groupRoute(props.post.group_id))
        }
      },
    },
  )
}

function onEndPoll() {
  endPoll.mutate(props.post, {
    onSuccess: () => {
      ending.value = false
    },
  })
}

function onDelete() {
  remove.mutate(props.post, {
    onSuccess: () => {
      confirming.value = false
      if (props.detail) {
        router.replace(groupRoute(props.post.group_id))
      }
    },
  })
}
</script>

<template>
  <DropdownMenu
    ref="dropdown"
    :label="t('webui.groups.group_post_menu.options')"
    :title="t('webui.groups.group_post_menu.menu_title', { name: post.account.acct })"
  >
    <template #trigger="{ toggle, expanded }">
      <IconButton
        icon="ellipsis-horizontal"
        :label="t('webui.groups.group_post_menu.options')"
        :size="20"
        aria-haspopup="menu"
        :aria-expanded="expanded"
        @click="toggle"
      />
    </template>

    <DropdownItem v-if="!detail" icon="open-outline" :to="groupPostRoute(post.group_id, post.id)">
      {{ t('webui.groups.group_post_menu.go_to_post') }}
    </DropdownItem>
    <DropdownItem icon="person-outline" :to="profileRoute">{{ t('webui.common.view_profile') }}</DropdownItem>
    <DropdownItem icon="link-outline" keep-open @select="copyLink">
      {{ copied ? t('webui.common.link_copied') : t('webui.common.copy_link') }}
    </DropdownItem>
    <DropdownItem
      v-if="storyShareable"
      icon="add-circle-outline"
      data-group-story-share
      @select="storyComposer.openWithGroupPost(post.id)"
    >
      {{ t('webui.groups.group_post_menu.add_to_story') }}
    </DropdownItem>
    <DropdownItem v-if="isAuthor" icon="create-outline" @select="editing = true">
      {{ t('webui.common.edit') }}
    </DropdownItem>
    <DropdownItem v-if="canEndPoll" icon="hourglass-outline" data-group-end-poll @select="ending = true">
      {{ t('webui.groups.group_post_menu.end_poll') }}
    </DropdownItem>
    <DropdownItem v-if="canModerate" icon="pin-outline" divided data-group-pin-toggle @select="togglePin">
      {{ post.pinned ? t('webui.groups.group_post_menu.unpin') : t('webui.groups.group_post_menu.pin_to_top') }}
    </DropdownItem>
    <DropdownItem v-if="canModerate" icon="lock-closed-outline" data-group-lock-toggle @select="toggleLock">
      {{
        post.comments_disabled
          ? t('webui.groups.group_post_menu.turn_on_comments')
          : t('webui.groups.group_post_menu.turn_off_comments')
      }}
    </DropdownItem>
    <DropdownItem v-if="canReport && !isAuthor" icon="flag-outline" divided @select="reporting = true">
      {{ t('webui.groups.group_post_menu.report_post') }}
    </DropdownItem>
    <DropdownItem v-if="canModerate && !isAuthor" icon="ban-outline" tone="danger" divided @select="openBlock">
      {{ t('webui.groups.group_post_menu.block_from_group', { name: post.account.username }) }}
    </DropdownItem>
    <DropdownItem v-if="canDelete" icon="trash-outline" tone="danger" divided @select="confirming = true">
      {{ t('webui.common.delete') }}
    </DropdownItem>
  </DropdownMenu>

  <GroupPostEditModal v-if="editing" :post="post" @close="editing = false" />

  <GroupReportModal
    v-if="reporting"
    :group-id="post.group_id"
    item-type="post"
    :item-id="post.id"
    @close="reporting = false"
  />

  <ConfirmModal
    v-if="blocking"
    :title="t('webui.groups.group_post_menu.block_title')"
    :body="t('webui.groups.group_post_menu.block_body', { name: post.account.acct })"
    :confirm-label="t('webui.common.block')"
    :pending-label="t('webui.common.blocking')"
    tone="danger"
    :pending="block.isPending.value"
    :error="block.isError.value ? getErrorMessage(block.error.value) : ''"
    @confirm="onBlock"
    @close="blocking = false"
  >
    <label class="flex cursor-pointer items-start gap-3 rounded-2xl bg-tile px-4 py-3" data-group-block-remove>
      <input v-model="removeContent" type="checkbox" class="mt-0.5 size-5 shrink-0 accent-[var(--color-ink)]" />
      <span class="flex flex-col gap-0.5">
        <span class="text-[15px] font-semibold">{{ t('webui.groups.group_post_menu.remove_content') }}</span>
        <span class="text-small text-mute">{{ t('webui.groups.group_post_menu.remove_content_hint') }}</span>
      </span>
    </label>
  </ConfirmModal>

  <ConfirmModal
    v-if="ending"
    :title="t('webui.groups.group_post_menu.end_poll')"
    :body="t('webui.groups.group_post_menu.end_poll_body')"
    :confirm-label="t('webui.groups.group_post_menu.end_poll')"
    :pending-label="t('webui.groups.group_post_menu.ending')"
    :pending="endPoll.isPending.value"
    :error="endPoll.isError.value ? getErrorMessage(endPoll.error.value) : ''"
    @confirm="onEndPoll"
    @close="ending = false"
  />

  <ConfirmModal
    v-if="confirming"
    :title="t('webui.groups.group_post_menu.delete_title')"
    :body="t('webui.groups.group_post_menu.delete_body')"
    :confirm-label="t('webui.common.delete')"
    :pending-label="t('webui.common.deleting')"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="onDelete"
    @close="confirming = false"
  />
</template>
