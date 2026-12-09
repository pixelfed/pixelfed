<script setup lang="ts">
import GroupJoinButton from '@/components/groups/GroupJoinButton.vue'
import { useGroupSnapshot } from '@/composables/useGroups'
import type { Group } from '@/types/groups'

const props = defineProps<{
  group: Group
}>()

const snapshot = useGroupSnapshot(() => props.group)
</script>

<template>
  <GroupJoinButton :group="snapshot.data.value ?? group" size="sm" :menu="false" />
</template>
