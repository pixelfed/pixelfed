<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import ReportModal from '@/components/ReportModal.vue'
import { usePostModal } from '@/composables/usePostModal'
import { useSession } from '@/composables/useSession'
import type { Status } from '@/types/pixelfed'
import { remoteOrigin } from '@/utils/origin'

const props = defineProps<{
  comment: Status
}>()

const { user } = useSession()
const { open } = usePostModal()

const dropdown = ref<InstanceType<typeof DropdownMenu> | null>(null)
const copied = ref(false)
const reporting = ref(false)

const canReport = computed(() => !!user.value && user.value.id !== props.comment.account.id)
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
    <DropdownItem v-if="canReport" icon="flag-outline" tone="danger" divided @select="reporting = true">
      Report
    </DropdownItem>
  </DropdownMenu>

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
