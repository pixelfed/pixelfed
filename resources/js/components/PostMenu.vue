<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { keys } from '@/api/keys'
import { blockAccount, muteAccount, unblockAccount, unmuteAccount } from '@/api/relationships'
import { pinStatus, unpinStatus } from '@/api/statuses'
import AddToCollectionModal from '@/components/AddToCollectionModal.vue'
import CameraDetailsModal from '@/components/camera/CameraDetailsModal.vue'
import CollectedByModal from '@/components/CollectedByModal.vue'
import CommentSettingsModal from '@/components/CommentSettingsModal.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import EmbedModal from '@/components/EmbedModal.vue'
import IconButton from '@/components/IconButton.vue'
import PostEditModal from '@/components/PostEditModal.vue'
import PostModerationItems from '@/components/PostModerationItems.vue'
import ReportModal from '@/components/ReportModal.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useArchiveActions } from '@/composables/useArchive'
import { useCameraView } from '@/composables/useCameraView'
import { usePostModal } from '@/composables/usePostModal'
import { isProtected } from '@/composables/useProtectedComments'
import { prefetchModerationPost, useModeratePost, type ModerationAction } from '@/composables/usePostModeration'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { useStoryComposerState } from '@/composables/useStoryComposer'
import { removeAccountFromTimelines, useDeleteStatus } from '@/composables/useStatusActions'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import type { AdminPostDetail } from '@/types/admin'
import type { Relationship, Status } from '@/types/pixelfed'
import { hasCamera } from '@/utils/camera'
import { canCollect } from '@/utils/collections'
import type { EmbedTarget } from '@/utils/embed'
import { posterUrl } from '@/utils/media'
import { remoteOrigin } from '@/utils/origin'
import { canArchive, canEdit, isArchived } from '@/utils/statuses'

const props = withDefaults(
  defineProps<{
    status: Status
    mode?: 'auto' | 'menu' | 'modal'
    size?: number
  }>(),
  {
    mode: 'auto',
    size: 20,
  },
)

const { user } = useSession()
const { config } = useSiteConfig()
const storyComposer = useStoryComposerState()
const queryClient = useQueryClient()
const toast = useToast()
const route = useRoute()
const router = useRouter()
const postModal = usePostModal()
const remove = useDeleteStatus()
const moderate = useModeratePost()
const adminRemove = useModeratePost()
const archiveActions = useArchiveActions()

const dropdown = ref<InstanceType<typeof DropdownMenu> | null>(null)
const copied = ref(false)
const reporting = ref(false)
const collecting = ref(false)
const collectedBy = ref(false)
const editing = ref(false)
const commentSettingsOpen = ref(false)
const confirming = ref(false)
const archiving = ref(false)
const cameraOpen = ref(false)
const embedding = ref(false)
const moderating = ref(false)
const adminRemoving = ref<{ local: boolean; server: string | null } | null>(null)
const confirmBlock = ref(false)
const known = ref<Relationship | null>(null)
const { style: cameraStyle } = useCameraView()

const post = computed(() => props.status.reblog ?? props.status)
const isSelf = computed(() => user.value?.id === post.value.account.id)
const collectable = computed(() => canCollect(post.value, user.value?.id))
const editable = computed(() => canEdit(post.value, user.value?.id))
const archivable = computed(() => canArchive(post.value, user.value?.id))
const archived = computed(() => isSelf.value && isArchived(post.value))
const canModerate = computed(() => !!user.value?.is_admin && !isSelf.value)
const canRelate = computed(() => !!user.value && !isSelf.value)
const author = computed(() => post.value.account)
const muting = computed(() => known.value?.id === author.value.id && !!known.value.muting)
const blocking = computed(() => known.value?.id === author.value.id && !!known.value.blocking)
const menuTitle = computed(() =>
  moderating.value ? `Moderate @${post.value.account.acct}` : `Post by ${post.value.account.acct}`,
)
const adminRemoveCopy = computed(() => {
  const target = adminRemoving.value
  if (!target) {
    return ''
  }
  return target.local
    ? 'The post and its media are deleted for everyone, and other servers are told to delete their copies. Open reports about it are closed.'
    : `Our copy and its media are removed from this server. The post stays on ${target.server ?? 'its own server'}.`
})
const postRoute = computed(() => ({
  name: 'post',
  params: { username: post.value.account.acct, id: post.value.id },
}))
const onPost = computed(() => route.name === 'post' && route.params.id === post.value.id)
const profileRoute = computed(() => ({ name: 'profile', params: { username: post.value.account.acct } }))
const origin = computed(() => remoteOrigin(post.value.url))
const cameraMenu = computed(
  () => cameraStyle.value === 'menu' && (post.value.media_attachments ?? []).some((item) => hasCamera(item.camera)),
)
const storyShareable = computed(
  () =>
    !!user.value &&
    config.value?.features?.stories === true &&
    post.value.visibility === 'public' &&
    !post.value.sensitive &&
    (post.value.media_attachments ?? []).some(
      (item) => item.type === 'image' || (item.type === 'video' && !!posterUrl(item)),
    ),
)
const pinnable = computed(() => isSelf.value && post.value.visibility === 'public' && !props.status.reblog)
const embeddable = computed(
  () =>
    config.value?.features?.embeds?.post !== false &&
    !origin.value &&
    !archived.value &&
    typeof post.value.url === 'string' &&
    post.value.visibility === 'public' &&
    !post.value.sensitive &&
    !post.value.local_only &&
    ['photo', 'photo:album', 'photo:video:album', 'video'].includes(post.value.pf_type ?? ''),
)
const embedTarget = computed<EmbedTarget>(() => ({
  kind: 'post',
  url: post.value.url,
  acct: post.value.account.acct,
  video: post.value.pf_type === 'video',
}))
const pinnedNow = ref<boolean | null>(null)
const isPinned = computed(() => pinnedNow.value ?? !!post.value.pinned)

const pin = useMutation({
  mutationFn: () => (isPinned.value ? unpinStatus(post.value.id) : pinStatus(post.value.id)),
  onSuccess: () => {
    pinnedNow.value = !isPinned.value
    queryClient.invalidateQueries({ queryKey: keys.profiles() })
    toast.show({ message: pinnedNow.value ? 'Pinned to your profile' : 'Unpinned from your profile', icon: 'pin' })
  },
  onError: (error) => toast.show({ message: getErrorMessage(error, 'That did not work. Try again.') }),
})

function leavePost(target: { id: string }, fallback: typeof profileRoute.value) {
  if (route.name === 'post' && route.params.id === target.id) {
    if (postModal.backgroundPath.value) {
      postModal.close()
    } else {
      router.replace(fallback)
    }
  }
}

function onDelete() {
  const target = post.value
  const fallback = profileRoute.value
  remove.mutate(target, {
    onSuccess: () => {
      confirming.value = false
      leavePost(target, fallback)
    },
  })
}

function onArchive() {
  archiveActions.archive.mutate(post.value, {
    onSuccess: () => {
      archiving.value = false
    },
  })
}

function onMenuOpen() {
  known.value = canRelate.value
    ? (queryClient.getQueryData<Relationship>(keys.relationship(author.value.id)) ?? null)
    : null
  if (canModerate.value) {
    prefetchModerationPost(queryClient, post.value.id)
  }
}

function saveRelationship(next: Relationship, accountId: string) {
  known.value = next
  queryClient.setQueryData(keys.relationship(accountId), next)
  if (next.muting || next.blocking) {
    removeAccountFromTimelines(queryClient, accountId)
  }
  queryClient.invalidateQueries({ queryKey: keys.profiles() })
  queryClient.invalidateQueries({ queryKey: keys.suggestions() })
}

const mute = useMutation({
  mutationFn: (target: { id: string; acct: string; undo: boolean }) =>
    target.undo ? unmuteAccount(target.id) : muteAccount(target.id),
  onSuccess: (next, target) => {
    saveRelationship(next, target.id)
    toast.show({ message: next.muting ? `Muted ${target.acct}` : `Unmuted ${target.acct}` })
  },
  onError: () => toast.show({ message: 'That did not work. Try again.' }),
})

const block = useMutation({
  mutationFn: (target: { id: string; acct: string; undo: boolean }) =>
    target.undo ? unblockAccount(target.id) : blockAccount(target.id),
  onSuccess: (next, target) => {
    saveRelationship(next, target.id)
    confirmBlock.value = false
    toast.show({ message: next.blocking ? `Blocked ${target.acct}` : `Unblocked ${target.acct}` })
  },
})

function relationTarget(undo: boolean) {
  return { id: author.value.id, acct: author.value.acct, undo }
}

function onMute() {
  mute.mutate(relationTarget(muting.value))
}

function onBlock() {
  if (blocking.value) {
    block.mutate(relationTarget(true))
    return
  }
  block.reset()
  confirmBlock.value = true
}

async function showModeration(next: boolean) {
  moderating.value = next
  await dropdown.value?.refresh()
}

function onModerate(action: ModerationAction) {
  moderate.mutate({ status: post.value, action })
}

function askAdminRemove(detail: AdminPostDetail | null) {
  adminRemove.reset()
  adminRemoving.value = {
    local: detail?.local ?? !origin.value,
    server: detail?.server ?? origin.value?.host ?? null,
  }
}

function onAdminDelete() {
  const target = post.value
  const fallback = profileRoute.value
  adminRemove.mutate(
    { status: target, action: 'delete' },
    {
      onSuccess: () => {
        adminRemoving.value = null
        leavePost(target, fallback)
      },
    },
  )
}

async function copyLink() {
  try {
    await navigator.clipboard.writeText(post.value.url)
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
  <DropdownMenu
    ref="dropdown"
    :label="moderating ? 'Moderation options' : 'Post options'"
    :mode="mode"
    :title="menuTitle"
    :width="moderating ? 272 : 248"
    @open="onMenuOpen"
    @close="moderating = false"
  >
    <template #trigger="{ toggle, expanded }">
      <IconButton
        icon="ellipsis-horizontal"
        label="More options"
        :size="size"
        aria-haspopup="menu"
        :aria-expanded="expanded"
        @click="toggle"
      />
    </template>

    <PostModerationItems
      v-if="moderating"
      :status="post"
      @back="showModeration(false)"
      @act="onModerate"
      @remove="askAdminRemove"
    />
    <template v-else>
      <DropdownItem v-if="!onPost" icon="open-outline" :to="postRoute">Go to post</DropdownItem>
      <DropdownItem icon="person-outline" :to="profileRoute">View profile</DropdownItem>
      <DropdownItem v-if="origin" icon="earth-outline" :href="origin.url" :sub="origin.host" external>
        View original post
      </DropdownItem>
      <DropdownItem icon="link-outline" keep-open @select="copyLink">
        {{ copied ? 'Link copied' : 'Copy link' }}
      </DropdownItem>
      <DropdownItem v-if="embeddable" icon="code-slash-outline" @select="embedding = true">Embed</DropdownItem>
      <DropdownItem v-if="storyShareable" icon="add-circle-outline" @select="storyComposer.openWithPost(post.id)">
        Add to your story
      </DropdownItem>
      <DropdownItem v-if="cameraMenu" icon="camera-outline" @select="cameraOpen = true">Camera details</DropdownItem>
      <DropdownItem v-if="editable" icon="create-outline" @select="editing = true">Edit</DropdownItem>
      <DropdownItem v-if="isSelf && isProtected(post)" icon="chatbubbles-outline" @select="commentSettingsOpen = true">
        Comment settings
      </DropdownItem>
      <DropdownItem v-if="pinnable" icon="pin-outline" :disabled="pin.isPending.value" @select="pin.mutate()">
        {{ isPinned ? 'Unpin from profile' : 'Pin to profile' }}
      </DropdownItem>
      <DropdownItem v-if="archivable" icon="archive-outline" sub="Only you will see it" @select="archiving = true">
        Archive
      </DropdownItem>
      <DropdownItem
        v-if="archived"
        icon="unarchive-outline"
        :disabled="archiveActions.unarchive.isPending.value"
        @select="archiveActions.unarchive.mutate(post)"
      >
        Unarchive
      </DropdownItem>
      <DropdownItem v-if="collectable" icon="albums-outline" @select="collecting = true">
        Add to collection
      </DropdownItem>
      <DropdownItem v-if="isSelf && collectable" icon="people-outline" @select="collectedBy = true">
        Collected by others
      </DropdownItem>
      <DropdownItem
        v-if="canModerate"
        icon="shield-checkmark-outline"
        divided
        keep-open
        submenu
        @select="showModeration(true)"
      >
        Moderate
      </DropdownItem>
      <template v-if="canRelate">
        <DropdownItem icon="volume-mute-outline" divided :disabled="mute.isPending.value" @select="onMute">
          {{ muting ? 'Unmute' : 'Mute' }} {{ author.acct }}
        </DropdownItem>
        <DropdownItem icon="ban-outline" tone="danger" :disabled="block.isPending.value" @select="onBlock">
          {{ blocking ? 'Unblock' : 'Block' }} {{ author.acct }}
        </DropdownItem>
        <DropdownItem icon="flag-outline" tone="danger" @select="reporting = true">Report</DropdownItem>
      </template>
      <DropdownItem v-if="isSelf" icon="trash-outline" tone="danger" divided @select="confirming = true">
        Delete post
      </DropdownItem>
    </template>
  </DropdownMenu>

  <PostEditModal v-if="editing" :status="post" @close="editing = false" />
  <CommentSettingsModal v-if="commentSettingsOpen" :status="post" @close="commentSettingsOpen = false" />
  <CameraDetailsModal v-if="cameraOpen" :status="post" @close="cameraOpen = false" />
  <EmbedModal v-if="embedding" :target="embedTarget" :own="isSelf" @close="embedding = false" />
  <ConfirmModal
    v-if="confirming"
    title="Delete post"
    body="This post will be deleted from your profile and from everyone's feeds. This cannot be undone."
    confirm-label="Delete"
    pending-label="Deleting"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="onDelete"
    @close="confirming = false"
  />
  <ConfirmModal
    v-if="archiving"
    title="Archive post"
    body="Only you will see this post. It leaves your profile and feeds, and keeps its likes and comments. You can unarchive it any time from your archive."
    confirm-label="Archive"
    pending-label="Archiving"
    :pending="archiveActions.archive.isPending.value"
    @confirm="onArchive"
    @close="archiving = false"
  />
  <ConfirmModal
    v-if="adminRemoving"
    title="Delete post"
    :body="adminRemoveCopy"
    confirm-label="Delete"
    pending-label="Deleting"
    tone="danger"
    :pending="adminRemove.isPending.value"
    :error="adminRemove.isError.value ? getErrorMessage(adminRemove.error.value) : ''"
    @confirm="onAdminDelete"
    @close="adminRemoving = null"
  />
  <ConfirmModal
    v-if="confirmBlock"
    :title="`Block ${author.acct}?`"
    body="They will not be able to follow you or see your posts, and you will not see theirs. They will not be told."
    confirm-label="Block"
    pending-label="Blocking"
    tone="danger"
    :pending="block.isPending.value"
    :error="block.isError.value ? getErrorMessage(block.error.value) : ''"
    @confirm="block.mutate(relationTarget(false))"
    @close="confirmBlock = false"
  />
  <AddToCollectionModal v-if="collecting" :status="post" @close="collecting = false" />
  <CollectedByModal v-if="collectedBy" :status="post" @close="collectedBy = false" />

  <ReportModal
    v-if="reporting"
    object-type="post"
    :object-id="post.id"
    :name="post.account.acct"
    @close="reporting = false"
  />
</template>
