<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { keys } from '@/api/keys'
import { pinStatus, unpinStatus } from '@/api/statuses'
import AddToCollectionModal from '@/components/AddToCollectionModal.vue'
import CameraDetailsModal from '@/components/camera/CameraDetailsModal.vue'
import CollectedByModal from '@/components/CollectedByModal.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import IconButton from '@/components/IconButton.vue'
import PostEditModal from '@/components/PostEditModal.vue'
import ReportModal from '@/components/ReportModal.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useCameraView } from '@/composables/useCameraView'
import { usePostModal } from '@/composables/usePostModal'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { useStoryComposerState } from '@/composables/useStoryComposer'
import { useDeleteStatus } from '@/composables/useStatusActions'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import type { Status } from '@/types/pixelfed'
import { hasCamera } from '@/utils/camera'
import { canCollect } from '@/utils/collections'
import { posterUrl } from '@/utils/media'
import { remoteOrigin } from '@/utils/origin'
import { canEdit } from '@/utils/statuses'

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

const dropdown = ref<InstanceType<typeof DropdownMenu> | null>(null)
const copied = ref(false)
const reporting = ref(false)
const collecting = ref(false)
const collectedBy = ref(false)
const editing = ref(false)
const confirming = ref(false)
const cameraOpen = ref(false)
const { style: cameraStyle } = useCameraView()

const post = computed(() => props.status.reblog ?? props.status)
const isSelf = computed(() => user.value?.id === post.value.account.id)
const collectable = computed(() => canCollect(post.value, user.value?.id))
const editable = computed(() => canEdit(post.value, user.value?.id))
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

function onDelete() {
  const target = post.value
  remove.mutate(target, {
    onSuccess: () => {
      confirming.value = false
      if (route.name === 'post' && route.params.id === target.id) {
        if (postModal.backgroundPath.value) {
          postModal.close()
        } else {
          router.replace(profileRoute.value)
        }
      }
    },
  })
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
  <DropdownMenu ref="dropdown" label="Post options" :mode="mode" :title="`Post by ${post.account.acct}`">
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

    <DropdownItem v-if="!onPost" icon="open-outline" :to="postRoute">Go to post</DropdownItem>
    <DropdownItem icon="person-outline" :to="profileRoute">View profile</DropdownItem>
    <DropdownItem v-if="origin" icon="earth-outline" :href="origin.url" :sub="origin.host" external>
      View original post
    </DropdownItem>
    <DropdownItem icon="link-outline" keep-open @select="copyLink">
      {{ copied ? 'Link copied' : 'Copy link' }}
    </DropdownItem>
    <DropdownItem v-if="storyShareable" icon="add-circle-outline" @select="storyComposer.openWithPost(post.id)">
      Add to your story
    </DropdownItem>
    <DropdownItem v-if="cameraMenu" icon="camera-outline" @select="cameraOpen = true">Camera details</DropdownItem>
    <DropdownItem v-if="editable" icon="create-outline" @select="editing = true">Edit</DropdownItem>
    <DropdownItem v-if="pinnable" icon="pin-outline" :disabled="pin.isPending.value" @select="pin.mutate()">
      {{ isPinned ? 'Unpin from profile' : 'Pin to profile' }}
    </DropdownItem>
    <DropdownItem v-if="collectable" icon="albums-outline" @select="collecting = true">Add to collection</DropdownItem>
    <DropdownItem v-if="isSelf && collectable" icon="people-outline" @select="collectedBy = true">
      Collected by others
    </DropdownItem>
    <DropdownItem v-if="user && !isSelf" icon="flag-outline" tone="danger" divided @select="reporting = true">
      Report
    </DropdownItem>
    <DropdownItem v-if="isSelf" icon="trash-outline" tone="danger" divided @select="confirming = true">
      Delete post
    </DropdownItem>
  </DropdownMenu>

  <PostEditModal v-if="editing" :status="post" @close="editing = false" />
  <CameraDetailsModal v-if="cameraOpen" :status="post" @close="cameraOpen = false" />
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
