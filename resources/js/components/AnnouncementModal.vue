<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { fetchNextAnnouncement, respondToAnnouncement } from '@/api/announcements'
import { keys } from '@/api/keys'
import ModalShell from '@/components/ModalShell.vue'
import { useLayout } from '@/composables/useLayout'
import { setDiscoverInNav } from '@/composables/useNavItems'
import { useTheme } from '@/composables/useTheme'
import { getErrorMessage } from '@/lib/http'
import type { SiteAnnouncementResult } from '@/types/pixelfed'

const queryClient = useQueryClient()
const router = useRouter()
const { isCompact } = useLayout()
const { scheme } = useTheme()
const picked = ref<number | null>(null)

const query = useQuery({
  queryKey: keys.siteAnnouncement(),
  queryFn: fetchNextAnnouncement,
  staleTime: Infinity,
  refetchOnWindowFocus: false,
  retry: false,
})

const announcement = computed(() => query.data.value ?? null)
const image = computed(() => {
  const media = announcement.value?.image
  if (!media) {
    return null
  }
  return { src: scheme.value === 'dark' && media.dark_url ? media.dark_url : media.url, alt: media.alt }
})

function follow(result: SiteAnnouncementResult) {
  if (result.action !== 'link' || !result.url) {
    return
  }
  if (result.url.startsWith('/')) {
    const target = router.resolve(result.url)
    if (target.name && target.name !== 'not-found') {
      router.push(target)
    } else {
      window.location.assign(result.url)
    }
    return
  }
  window.open(result.url, '_blank', 'noopener')
}

const respond = useMutation({
  mutationFn: ({ id, button }: { id: string; button: number }) => respondToAnnouncement(id, button),
  onSuccess: (result) => {
    setDiscoverInNav(queryClient, result.discover_in_nav)
    if (result.action === 'discover.show' || result.action === 'discover.hide') {
      queryClient.invalidateQueries({ queryKey: keys.settings('discover') })
    }
    queryClient.setQueryData(keys.siteAnnouncement(), null)
    follow(result)
  },
})

function choose(index: number) {
  if (!announcement.value || respond.isPending.value) {
    return
  }
  picked.value = index
  respond.mutate({ id: announcement.value.id, button: index })
}
</script>

<template>
  <ModalShell
    v-if="announcement"
    :label="announcement.title"
    :padding="isCompact ? 'p-0' : 'p-6'"
    :panel="isCompact ? 'w-full self-end' : 'w-full max-w-[440px]'"
  >
    <div
      class="flex max-h-full w-full flex-col overflow-y-auto bg-surface"
      :class="isCompact ? 'max-h-[92dvh] rounded-t-[28px] pb-[max(16px,env(safe-area-inset-bottom))]' : 'rounded-tile'"
      data-announcement
    >
      <span v-if="isCompact" aria-hidden="true" class="mx-auto mt-2 h-[5px] w-9 shrink-0 rounded-full bg-faint" />
      <div class="flex flex-col gap-2" :class="isCompact ? 'px-6 pt-4' : 'px-7 pt-7'">
        <p class="text-[11px] leading-[1.4] font-semibold tracking-[0.06em] text-mute uppercase">What's new</p>
        <h2 class="font-display text-[26px] leading-[1.12] font-bold tracking-[-0.03em] text-balance">
          {{ announcement.title }}
        </h2>
      </div>
      <img
        v-if="image"
        :src="image.src"
        :alt="image.alt"
        class="mt-5 aspect-video shrink-0 rounded-2xl bg-screen object-cover"
        :class="isCompact ? 'mx-6 w-[calc(100%-48px)]' : 'mx-7 w-[calc(100%-56px)]'"
        data-announcement-image
      />
      <div
        class="mt-[18px] text-[15px] leading-normal text-pretty text-ink-soft [&_a]:font-semibold [&_a]:text-ink [&_a]:underline [&_code]:rounded [&_code]:bg-tile [&_code]:px-1 [&_li]:ml-5 [&_ol]:list-decimal [&_p+p]:mt-3 [&_strong]:font-semibold [&_strong]:text-ink [&_ul]:list-disc [&>*+ol]:mt-3 [&>*+ul]:mt-3"
        :class="isCompact ? 'px-6' : 'px-7'"
        data-announcement-body
        v-html="announcement.body"
      />
      <div class="mt-[22px] flex flex-col gap-1" :class="isCompact ? 'px-4' : 'px-5 pb-4'">
        <button
          v-for="(button, index) in announcement.buttons"
          :key="index"
          type="button"
          :disabled="respond.isPending.value"
          :aria-busy="respond.isPending.value && picked === index ? 'true' : undefined"
          class="inline-flex shrink-0 items-center justify-center rounded-full text-[15px] font-semibold transition-transform disabled:opacity-60 motion-reduce:transition-none"
          :class="
            button.style === 'primary'
              ? 'h-12 bg-primary text-on-primary hover:scale-[1.01] active:scale-[0.98]'
              : 'h-touch text-mute hover:text-ink'
          "
          :data-announcement-button="button.style"
          @click="choose(index)"
        >
          {{ button.label }}
        </button>
        <p v-if="respond.isError.value" role="alert" class="px-2 pt-1 text-center text-caption text-mute">
          {{ getErrorMessage(respond.error.value) }}
        </p>
      </div>
    </div>
  </ModalShell>
</template>
