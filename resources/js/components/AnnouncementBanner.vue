<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed } from 'vue'
import { dismissAnnouncement, fetchAnnouncements } from '@/api/instance'
import { keys } from '@/api/keys'
import IconButton from '@/components/IconButton.vue'
import { appConfig } from '@/lib/config'
import type { Announcement } from '@/types/pixelfed'

withDefaults(defineProps<{ variant?: 'rail' | 'dock' }>(), { variant: 'rail' })

const queryClient = useQueryClient()

const announcements = useQuery({
  queryKey: keys.announcements(),
  queryFn: fetchAnnouncements,
  staleTime: 5 * 60_000,
  retry: false,
})

const current = computed(() => (announcements.data.value ?? []).find((item) => !item.read && item.title) ?? null)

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
  <section
    v-if="current"
    :aria-label="`Announcement from ${appConfig.domain}`"
    class="relative flex flex-col gap-1 rounded-[20px] bg-ink py-4 pr-14 pl-[18px] text-bg"
    :class="variant === 'dock' ? '' : 'mb-4'"
  >
    <span class="text-caption font-semibold opacity-60">From {{ appConfig.domain }}</span>
    <h2 class="font-display text-[20px] leading-tight font-extrabold tracking-[-0.03em] wrap-anywhere">
      {{ current.title }}
    </h2>
    <p v-if="current.summary" class="text-small wrap-anywhere whitespace-pre-line opacity-80">{{ current.summary }}</p>
    <a v-if="current.url" :href="current.url" class="mt-1 self-start text-small font-semibold underline">Read more</a>
    <div class="absolute top-1.5 right-1.5">
      <IconButton
        icon="close"
        label="Close announcement"
        :size="20"
        class="hover:bg-bg/15"
        @click="dismiss.mutate(current.id)"
      />
    </div>
  </section>
</template>
