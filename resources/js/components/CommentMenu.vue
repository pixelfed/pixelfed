<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import ReportModal from '@/components/ReportModal.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useCommentPostOwner, useCommentProtection } from '@/composables/useCommentPostOwner'
import { usePostModal } from '@/composables/usePostModal'
import { useBlockFromComments, useRemoveComment } from '@/composables/useProtectedComments'
import { useSession } from '@/composables/useSession'
import { useDeleteStatus } from '@/composables/useStatusActions'
import { getErrorMessage } from '@/lib/http'
import type { Status } from '@/types/pixelfed'
import { remoteOrigin } from '@/utils/origin'
import { canEdit } from '@/utils/statuses'

const props = defineProps<{
  comment: Status
}>()

const emit = defineEmits<{
  edit: []
}>()

const { user } = useSession()
const { open } = usePostModal()
const postOwner = useCommentPostOwner()
const protection = useCommentProtection()
const remove = useDeleteStatus()
const removeProtected = useRemoveComment(() => protection.value?.rootId ?? '')
const block = useBlockFromComments()

const dropdown = ref<InstanceType<typeof DropdownMenu> | null>(null)
const copied = ref(false)
const reporting = ref(false)
const confirming = ref(false)

const isOwn = computed(() => !!user.value && user.value.id === props.comment.account.id)
const canReport = computed(() => !!user.value && !isOwn.value)
const editable = computed(() => canEdit(props.comment, user.value?.id))
const isPostOwner = computed(() => !!user.value && user.value.id === postOwner.value)
const moderates = computed(() => !!protection.value && isPostOwner.value && !isOwn.value)
const canDelete = computed(() => isOwn.value || isPostOwner.value)
const remoteHost = computed(() => {
  const acct = props.comment.account.acct
  return acct.includes('@') ? acct.slice(acct.lastIndexOf('@') + 1) : ''
})
const removing = computed(() => (moderates.value ? removeProtected : remove))

function onDelete() {
  const done = {
    onSuccess: () => {
      confirming.value = false
    },
  }
  if (moderates.value) {
    removeProtected.mutate(props.comment, done)
  } else {
    remove.mutate(props.comment, done)
  }
}

function blockFrom(scope: 'post' | 'all' | 'server') {
  const rootId = protection.value?.rootId
  if (!rootId) {
    return
  }
  block.mutate(
    scope === 'server'
      ? { domain: remoteHost.value }
      : { account_id: props.comment.account.id, ...(scope === 'post' ? { status_id: rootId } : {}) },
  )
}
const origin = computed(() => remoteOrigin(props.comment.url))

async function copyLink() {
  try {
    await navigator.clipboard.writeText(props.comment.url)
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
  <DropdownMenu ref="dropdown" label="Comment options" align="start" :title="`Comment by ${comment.account.acct}`">
    <template #trigger="{ toggle, expanded }">
      <button
        type="button"
        aria-label="Comment options"
        aria-haspopup="menu"
        :aria-expanded="expanded"
        class="relative -my-1.5 flex size-7 items-center justify-center rounded-full text-mute transition-opacity group-hover/comment:opacity-100 before:absolute before:-inset-2 before:content-[''] hover:bg-hover hover:text-ink focus-visible:opacity-100 [@media(hover:none)]:opacity-100"
        :class="expanded ? 'bg-hover text-ink opacity-100' : 'opacity-0'"
        @click="toggle"
      >
        <AppIcon name="ellipsis-horizontal" :size="16" />
      </button>
    </template>

    <DropdownItem icon="link-outline" keep-open @select="copyLink">
      {{ copied ? 'Link copied' : 'Copy link' }}
    </DropdownItem>
    <DropdownItem icon="open-outline" @select="open(comment)">Open comment</DropdownItem>
    <DropdownItem v-if="origin" icon="earth-outline" :href="origin.url" :sub="origin.host" external>
      View original comment
    </DropdownItem>
    <DropdownItem v-if="editable" icon="create-outline" @select="emit('edit')">Edit comment</DropdownItem>
    <DropdownItem v-if="canReport" icon="flag-outline" tone="danger" divided @select="reporting = true">
      Report
    </DropdownItem>
    <template v-if="moderates">
      <DropdownItem icon="person-remove-outline" divided @select="blockFrom('post')">
        Block {{ comment.account.acct }} from this post
      </DropdownItem>
      <DropdownItem icon="ban-outline" @select="blockFrom('all')">
        Block {{ comment.account.acct }} from all your posts
      </DropdownItem>
      <DropdownItem v-if="remoteHost" icon="server-outline" @select="blockFrom('server')">
        Block {{ remoteHost }} from your posts
      </DropdownItem>
    </template>
    <DropdownItem v-if="canDelete" icon="trash-outline" tone="danger" :divided="!canReport" @select="confirming = true">
      {{ moderates ? 'Remove comment' : 'Delete comment' }}
    </DropdownItem>
  </DropdownMenu>

  <ConfirmModal
    v-if="confirming"
    :title="moderates ? 'Remove comment' : 'Delete comment'"
    :body="
      isOwn
        ? 'Your comment will be deleted. This cannot be undone.'
        : moderates
          ? `${comment.account.acct}'s comment will be removed from your post. Only they will still see it.`
          : `${comment.account.acct}'s comment will be removed from your post.`
    "
    :confirm-label="moderates ? 'Remove' : 'Delete'"
    :pending-label="moderates ? 'Removing' : 'Deleting'"
    tone="danger"
    :pending="removing.isPending.value"
    :error="removing.isError.value ? getErrorMessage(removing.error.value) : ''"
    @confirm="onDelete"
    @close="confirming = false"
  />

  <ReportModal
    v-if="reporting"
    object-type="post"
    :object-id="comment.id"
    :name="comment.account.acct"
    noun="comment"
    :preview="comment"
    @close="reporting = false"
  />
</template>
