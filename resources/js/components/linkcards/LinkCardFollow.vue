<script setup lang="ts">
import { computed, watch } from 'vue'
import FollowButton from '@/components/FollowButton.vue'
import { seedFollowState } from '@/composables/useFollow'
import { useSession } from '@/composables/useSession'
import type { LinkAccount } from '@/types/direct'
import type { Relationship } from '@/types/pixelfed'

const props = defineProps<{
  account: LinkAccount
}>()

const { user } = useSession()
const self = computed(() => user.value?.id === props.account.id)

watch(
  () => props.account,
  (account) => {
    if (account.relationship) {
      seedFollowState(account.id, account.relationship as Relationship)
    }
  },
  { immediate: true },
)
</script>

<template>
  <FollowButton v-if="!self" :account="account" variant="small" />
</template>
