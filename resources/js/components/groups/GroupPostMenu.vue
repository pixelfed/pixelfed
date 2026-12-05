<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import GroupPostEditModal from '@/components/groups/GroupPostEditModal.vue'
import GroupReportModal from '@/components/groups/GroupReportModal.vue'
import IconButton from '@/components/IconButton.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useDeleteGroupPost } from '@/composables/useGroups'
import { useSession } from '@/composables/useSession'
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

const { user } = useSession()
const router = useRouter()
const remove = useDeleteGroupPost()

const dropdown = ref<InstanceType<typeof DropdownMenu> | null>(null)
const copied = ref(false)
const confirming = ref(false)
const reporting = ref(false)
const editing = ref(false)

const isAuthor = computed(() => user.value?.id === props.post.account.id)
const canDelete = computed(
  () => user.value?.id === props.post.account.id || props.canModerate || !!user.value?.is_admin,
)
const profileRoute = computed(() => ({ name: 'profile', params: { username: props.post.account.acct } }))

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
  <DropdownMenu ref="dropdown" label="Post options" :title="`Post by ${post.account.acct}`">
    <template #trigger="{ toggle, expanded }">
      <IconButton
        icon="ellipsis-horizontal"
        label="Post options"
        :size="20"
        aria-haspopup="menu"
        :aria-expanded="expanded"
        @click="toggle"
      />
    </template>

    <DropdownItem v-if="!detail" icon="open-outline" :to="groupPostRoute(post.group_id, post.id)">
      Go to post
    </DropdownItem>
    <DropdownItem icon="person-outline" :to="profileRoute">View profile</DropdownItem>
    <DropdownItem icon="link-outline" keep-open @select="copyLink">
      {{ copied ? 'Link copied' : 'Copy link' }}
    </DropdownItem>
    <DropdownItem v-if="isAuthor" icon="create-outline" @select="editing = true">Edit</DropdownItem>
    <DropdownItem v-if="canReport && !isAuthor" icon="flag-outline" divided @select="reporting = true">
      Report post
    </DropdownItem>
    <DropdownItem v-if="canDelete" icon="trash-outline" tone="danger" divided @select="confirming = true">
      Delete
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
    v-if="confirming"
    title="Delete post"
    body="This post and its comments will be removed from the group."
    confirm-label="Delete"
    pending-label="Deleting"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="onDelete"
    @close="confirming = false"
  />
</template>
