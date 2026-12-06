<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref, watch } from 'vue'
import { keys } from '@/api/keys'
import { fetchPortfolioItems, updatePortfolioItems } from '@/api/portfolio'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useAccountStatuses } from '@/composables/useAccount'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useSession } from '@/composables/useSession'
import { cropSrc, cropStyle } from '@/lib/focus'
import { getErrorMessage } from '@/lib/http'
import type { PortfolioPost } from '@/portfolio/types'
import type { Status } from '@/types/pixelfed'
import { canCollect } from '@/utils/collections'
import { formatCount } from '@/utils/format'
import { primaryButton, secondaryButton, textButton } from '@/utils/form'
import { isVideo } from '@/utils/media'

interface Pick {
  id: string
  thumb: string
  label: string
  video: boolean
}

const props = defineProps<{
  limit: number
}>()

const emit = defineEmits<{
  close: []
  saved: [count: number]
}>()

const queryClient = useQueryClient()
const { user } = useSession()
const statuses = useAccountStatuses(() => user.value?.id, 'posts')
const items = useQuery({
  queryKey: keys.settingsList('portfolio', 'items'),
  queryFn: fetchPortfolioItems,
})

const selected = ref<Pick[]>([])
const ready = ref(false)
const sentinel = ref<HTMLElement | null>(null)
const dragFrom = ref<number | null>(null)

const save = useMutation({
  mutationFn: (ids: string[]) => updatePortfolioItems(ids),
  onSuccess: (data) => {
    queryClient.setQueryData(keys.settingsList('portfolio', 'items'), data)
    queryClient.invalidateQueries({ queryKey: keys.settings('portfolio') })
    emit('saved', data.data.length)
  },
})

function fromPortfolio(post: PortfolioPost): Pick {
  const media = post.media[0]
  return {
    id: post.id,
    thumb: media?.preview_url ?? '',
    label: post.caption?.split('\n')[0] || (media?.type === 'video' ? 'Video' : 'Photo'),
    video: media?.type === 'video',
  }
}

function fromStatus(status: Status): Pick {
  const media = status.media_attachments?.[0]
  return {
    id: status.id,
    thumb: media?.preview_url || media?.url || '',
    label: status.content_text?.trim().split('\n')[0] || (isVideo(media) ? 'Video' : 'Photo'),
    video: isVideo(media),
  }
}

watch(
  () => items.data.value,
  (data) => {
    if (data && !ready.value) {
      selected.value = data.data.map(fromPortfolio)
      ready.value = true
    }
  },
  { immediate: true },
)

const posts = computed<Status[]>(() =>
  (statuses.data.value?.pages.flatMap((page) => page.data) ?? []).filter(
    (status) => status.visibility === 'public' && !status.in_reply_to_id && canCollect(status, user.value?.id),
  ),
)
const order = computed(() => new Map(selected.value.map((item, index) => [item.id, index + 1])))
const full = computed(() => selected.value.length >= props.limit)
const failure = computed(() => (save.isError.value ? getErrorMessage(save.error.value) : ''))

function toggle(status: Status) {
  if (order.value.has(status.id)) {
    selected.value = selected.value.filter((item) => item.id !== status.id)
  } else if (!full.value) {
    selected.value = [...selected.value, fromStatus(status)]
  }
}

function remove(id: string) {
  selected.value = selected.value.filter((item) => item.id !== id)
}

function move(from: number, to: number) {
  if (to < 0 || to >= selected.value.length || from === to) {
    return
  }
  const list = [...selected.value]
  const [item] = list.splice(from, 1)
  list.splice(to, 0, item)
  selected.value = list
}

function onDragStart(event: DragEvent, index: number) {
  dragFrom.value = index
  event.dataTransfer?.setData('text/plain', selected.value[index]?.id ?? '')
  if (event.dataTransfer) {
    event.dataTransfer.effectAllowed = 'move'
  }
}

function onDrop(index: number) {
  if (dragFrom.value !== null) {
    move(dragFrom.value, index)
  }
  dragFrom.value = null
}

function submit() {
  if (!ready.value || save.isPending.value) {
    return
  }
  save.mutate(selected.value.map((item) => item.id))
}

useInfiniteScroll(
  sentinel,
  () => {
    if (statuses.hasNextPage.value && !statuses.isFetchingNextPage.value) {
      statuses.fetchNextPage()
    }
  },
  '400px',
)
</script>

<template>
  <ModalShell label="Curate posts" panel="w-full max-w-[1040px]" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Curate posts</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-wrap overflow-y-auto">
        <section class="flex min-w-0 flex-[999_1_460px] flex-col gap-3.5 px-6 py-5">
          <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
            <h3 class="text-small font-semibold text-mute">Your public posts</h3>
            <p class="text-caption text-mute">
              {{ full ? `You can pick up to ${formatCount(limit)} posts.` : 'Select to add, select again to remove.' }}
            </p>
          </div>

          <div
            v-if="statuses.isPending.value"
            class="grid animate-pulse grid-cols-4 gap-1.5 motion-reduce:animate-none sm:grid-cols-5"
            aria-hidden="true"
          >
            <span v-for="n in 10" :key="n" class="aspect-square rounded-md bg-tile" />
          </div>
          <p v-else-if="statuses.isError.value" class="py-6 text-center text-mute">Your posts did not load.</p>
          <p v-else-if="!posts.length && !statuses.hasNextPage.value" class="py-6 text-center text-mute">
            You don't have any public photo or video posts yet.
          </p>

          <ul v-else class="grid grid-cols-4 gap-1.5 sm:grid-cols-5">
            <li v-for="status in posts" :key="status.id">
              <button
                type="button"
                :aria-pressed="order.has(status.id)"
                :aria-label="`${status.content_text?.trim() || 'Post'}${order.has(status.id) ? `, selected ${order.get(status.id)}` : ''}`"
                :disabled="!order.has(status.id) && full"
                class="relative block aspect-square w-full overflow-hidden rounded-md bg-tile disabled:opacity-40"
                :class="order.has(status.id) ? 'ring-[3px] ring-accent ring-inset' : ''"
                @click="toggle(status)"
              >
                <img
                  :src="cropSrc(status.media_attachments?.[0])"
                  alt=""
                  loading="lazy"
                  class="absolute inset-0 size-full object-cover"
                  :style="cropStyle(status.media_attachments?.[0])"
                />
                <AppIcon
                  v-if="isVideo(status.media_attachments?.[0])"
                  name="play"
                  :size="16"
                  class="absolute bottom-1.5 left-1.5 text-white drop-shadow"
                />
                <span
                  v-if="order.has(status.id)"
                  class="absolute top-1.5 right-1.5 flex h-6 min-w-6 items-center justify-center rounded-full bg-accent px-1.5 text-caption font-bold text-on-accent"
                >
                  {{ order.get(status.id) }}
                </span>
              </button>
            </li>
          </ul>
          <div ref="sentinel" class="h-px" />
          <p v-if="statuses.isFetchingNextPage.value" class="text-center text-caption text-mute" role="status">
            Loading
          </p>
        </section>

        <aside class="flex min-w-0 flex-[1_1_300px] flex-col gap-2 border-line px-5 py-5 md:max-w-[360px] md:border-l">
          <div class="flex items-center justify-between gap-3">
            <h3 class="text-small font-semibold text-mute">Selected, in order</h3>
            <button v-if="selected.length" type="button" :class="textButton" @click="selected = []">Clear</button>
          </div>
          <p v-if="items.isPending.value" class="py-4 text-small text-mute" role="status">Loading</p>
          <p v-else-if="!selected.length" class="py-4 text-small text-mute">Nothing selected yet.</p>
          <ol v-else aria-label="Selected posts" class="flex flex-col">
            <li
              v-for="(item, index) in selected"
              :key="item.id"
              draggable="true"
              class="flex min-h-15 items-center gap-2 border-t border-line"
              :class="dragFrom === index ? 'opacity-40' : ''"
              @dragstart="onDragStart($event, index)"
              @dragover.prevent
              @drop.prevent="onDrop(index)"
              @dragend="dragFrom = null"
            >
              <span class="w-6 shrink-0 text-center text-caption font-semibold text-mute">{{ index + 1 }}</span>
              <img
                :src="item.thumb"
                alt=""
                draggable="false"
                class="size-11 shrink-0 rounded-md bg-tile object-cover"
              />
              <span class="min-w-0 flex-1 truncate text-small">{{ item.label }}</span>
              <span class="flex shrink-0">
                <button
                  type="button"
                  :aria-label="`Move ${item.label} up`"
                  class="flex size-9 items-center justify-center rounded-full hover:bg-tile disabled:opacity-30"
                  :disabled="index === 0"
                  @click="move(index, index - 1)"
                >
                  <AppIcon name="chevron-down" :size="16" class="rotate-180" />
                </button>
                <button
                  type="button"
                  :aria-label="`Move ${item.label} down`"
                  class="flex size-9 items-center justify-center rounded-full hover:bg-tile disabled:opacity-30"
                  :disabled="index === selected.length - 1"
                  @click="move(index, index + 1)"
                >
                  <AppIcon name="chevron-down" :size="16" />
                </button>
                <button
                  type="button"
                  :aria-label="`Remove ${item.label}`"
                  class="flex size-9 items-center justify-center rounded-full text-mute hover:bg-tile"
                  @click="remove(item.id)"
                >
                  <AppIcon name="close" :size="16" />
                </button>
              </span>
            </li>
          </ol>
          <p v-if="selected.length > 1" class="pt-1 text-caption text-mute">Drag a row or use the arrows to reorder.</p>
        </aside>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span
          class="mr-auto text-caption"
          :class="failure ? 'text-like' : 'text-mute'"
          :role="failure ? 'alert' : 'status'"
        >
          {{ failure || `${formatCount(selected.length)} selected` }}
        </span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="button" :class="primaryButton" :disabled="!ready || save.isPending.value" @click="submit">
          {{ save.isPending.value ? 'Saving' : 'Save' }}
        </button>
      </footer>
    </div>
  </ModalShell>
</template>
