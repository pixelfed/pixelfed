<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref, watch } from 'vue'
import { dismissAnnouncement, fetchAnnouncements } from '@/api/instance'
import { keys } from '@/api/keys'
import AnnouncementCard from '@/components/AnnouncementCard.vue'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { appConfig } from '@/lib/config'
import type { Announcement } from '@/types/pixelfed'

const props = withDefaults(defineProps<{ variant?: 'rail' | 'dock' }>(), { variant: 'rail' })

const queryClient = useQueryClient()
const { config } = useSiteConfig()

const announcements = useQuery({
  queryKey: keys.announcements(),
  queryFn: fetchAnnouncements,
  staleTime: 5 * 60_000,
  retry: false,
})

const unread = computed(() => (announcements.data.value ?? []).filter((item) => !item.read && item.title))
const index = ref(0)
const current = computed(() => unread.value[index.value] ?? null)
const look = computed(() => config.value?.announcements?.style ?? 'strip')

watch(
  () => unread.value.length,
  (count) => {
    if (index.value >= count) {
      index.value = Math.max(0, count - 1)
    }
  },
)

function step(by: number) {
  const count = unread.value.length
  if (count > 1) {
    index.value = (index.value + by + count) % count
  }
}

const dismiss = useMutation({
  mutationFn: (id: string) => dismissAnnouncement(id),
  onMutate: (id) => {
    queryClient.setQueryData<Announcement[]>(keys.announcements(), (items) =>
      items?.map((item) => (item.id === id ? { ...item, read: true } : item)),
    )
  },
})
</script>

<template>
  <AnnouncementCard
    v-if="current"
    :look="look"
    :title="current.title ?? ''"
    :summary="current.summary || null"
    :url="current.url ?? null"
    :domain="appConfig.domain"
    :compact="props.variant === 'dock'"
    :index="index"
    :count="unread.length"
    :class="props.variant === 'dock' ? '' : 'mb-4'"
    @prev="step(-1)"
    @next="step(1)"
    @close="dismiss.mutate(current.id)"
  />
</template>
