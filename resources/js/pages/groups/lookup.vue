<script setup lang="ts">
import { useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { lookupGroup } from '@/api/groups'
import { keys } from '@/api/keys'
import GroupUnavailable from '@/components/groups/GroupUnavailable.vue'
const { t } = useI18n()

const route = useRoute()
const router = useRouter()
const queryClient = useQueryClient()

const acct = computed(() => (typeof route.query.acct === 'string' ? route.query.acct.replace(/^[!@]/, '') : ''))
const query = useQuery({
  queryKey: computed(() => [...keys.groupLookup(acct.value), 'resolve']),
  queryFn: () => lookupGroup(acct.value, true),
  enabled: computed(() => !!acct.value),
  retry: false,
})

watch(
  () => query.data.value,
  (group) => {
    if (group) {
      queryClient.setQueryData(keys.group(group.id), group)
      router.replace({ name: 'group', params: { id: group.id } })
    }
  },
  { immediate: true },
)
</script>

<template>
  <GroupUnavailable v-if="!acct || query.isError.value" :error="query.error.value" />
  <div v-else class="flex flex-col items-center gap-3 py-20 text-center" aria-busy="true">
    <span class="size-16 animate-pulse rounded-[18px] bg-tile" />
    <p class="text-[15px] text-mute">{{ t('webui.groups.lookup_page.finding', { acct }) }}</p>
  </div>
</template>
