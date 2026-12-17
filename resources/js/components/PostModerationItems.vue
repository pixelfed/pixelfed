<script setup lang="ts">
import { computed } from 'vue'
import DropdownItem from '@/components/DropdownItem.vue'
import { useDropdown } from '@/composables/useDropdown'
import { useModerationPost, type ModerationAction } from '@/composables/usePostModeration'
import type { AdminPostDetail } from '@/types/admin'
import type { Status } from '@/types/pixelfed'

const PROTECTED = 'Posts by admins cannot be moderated here.'

const props = defineProps<{
  status: Status
}>()

const emit = defineEmits<{
  back: []
  act: [action: ModerationAction]
  remove: [detail: AdminPostDetail | null]
}>()

const dropdown = useDropdown()
const detail = useModerationPost(() => props.status.id)

const info = computed(() => (detail.data.value?.id === props.status.id ? detail.data.value : null))
const inMenu = computed(() => dropdown?.presentation.value === 'menu')
const sensitive = computed(() => info.value?.sensitive ?? !!props.status.sensitive)
const visibility = computed(() => info.value?.visibility ?? props.status.visibility)
const locked = computed(() => info.value?.protected ?? (props.status.account.is_admin ? PROTECTED : null))
const postLink = computed(() => ({ name: 'adminPosts', query: { id: props.status.id } }))
const accountLink = computed(() => {
  const d = info.value
  if (!d) {
    return null
  }
  if (d.local) {
    return d.user_id ? { name: 'adminUser', params: { id: d.user_id } } : null
  }
  return { name: 'adminRemoteAccount', params: { id: d.account?.id ?? props.status.account.id } }
})
</script>

<template>
  <DropdownItem icon="chevron-back" keep-open @select="emit('back')">Back</DropdownItem>
  <p v-if="inMenu" class="truncate px-3 pt-2 pb-1 text-caption font-semibold text-mute" data-moderation-heading>
    Moderate @{{ status.account.acct }}
  </p>
  <div v-else role="separator" class="mx-4 my-1.5 h-px bg-line" />

  <p v-if="locked" class="py-2 text-small text-mute" :class="inMenu ? 'px-3' : 'px-4'" data-moderation-locked>
    {{ locked }}
  </p>
  <template v-else>
    <DropdownItem
      :icon="sensitive ? 'eye-outline' : 'eye-off-outline'"
      @select="emit('act', sensitive ? 'uncw' : 'cw')"
    >
      {{ sensitive ? 'Remove content warning' : 'Add content warning' }}
    </DropdownItem>
    <DropdownItem v-if="visibility === 'public'" icon="remove-circle-outline" @select="emit('act', 'unlist')">
      Remove from public feeds
    </DropdownItem>
  </template>

  <DropdownItem icon="images-outline" :to="postLink">Open post in admin</DropdownItem>
  <DropdownItem v-if="accountLink" icon="person-outline" :to="accountLink">Open account in admin</DropdownItem>
  <DropdownItem v-else-if="detail.isPending.value" icon="person-outline" disabled>Open account in admin</DropdownItem>

  <DropdownItem v-if="!locked" icon="trash-outline" tone="danger" divided @select="emit('remove', info)">
    Delete post
  </DropdownItem>
</template>
