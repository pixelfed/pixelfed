<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useDirectoryPosts } from '@/composables/useAdminFederation'
import { getErrorMessage } from '@/lib/http'
import type { DirectoryPost } from '@/types/admin'
import { primaryButton, secondaryButton, textButton } from '@/utils/form'
import { formatCount } from '@/utils/format'

const props = defineProps<{
  selected: DirectoryPost[]
  max: number
  min: number
}>()

const emit = defineEmits<{
  close: []
  done: [posts: DirectoryPost[]]
}>()

const { t } = useI18n()
const search = ref('')
const q = ref('')
const picked = ref<DirectoryPost[]>([...props.selected])
let timer: ReturnType<typeof setTimeout> | undefined

const posts = useDirectoryPosts(q)
const results = computed(() => posts.data.value?.data ?? [])
const full = computed(() => picked.value.length >= props.max)

function isPicked(post: DirectoryPost): boolean {
  return picked.value.some((item) => item.id === post.id)
}

function toggle(post: DirectoryPost) {
  if (isPicked(post)) {
    picked.value = picked.value.filter((item) => item.id !== post.id)
  } else if (!full.value) {
    picked.value = [...picked.value, post]
  }
}

watch(search, (value) => {
  clearTimeout(timer)
  timer = setTimeout(() => (q.value = value.trim()), 350)
})

onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <ModalShell :label="t('webui.admin.directory_posts_modal.title')" panel="w-full max-w-[720px]" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.admin.directory_posts_modal.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="m-0 text-body text-ink-soft">
          {{ t('webui.admin.directory_posts_modal.intro', { min, max }) }}
        </p>
        <label
          class="flex h-11 items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink"
        >
          <AppIcon name="search-outline" :size="18" />
          <span class="sr-only">{{ t('webui.admin.directory_posts_modal.search_label') }}</span>
          <input
            v-model="search"
            type="text"
            autocomplete="off"
            spellcheck="false"
            :placeholder="t('webui.admin.directory_posts_modal.search_placeholder')"
            class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
          />
        </label>
        <p v-if="posts.isError.value" class="m-0 text-small text-like" role="alert">
          {{ getErrorMessage(posts.error.value, t('webui.admin.directory_posts_modal.load_error')) }}
        </p>
        <div v-else-if="posts.isPending.value" class="grid grid-cols-3 gap-2 sm:grid-cols-4" aria-busy="true">
          <div v-for="n in 8" :key="n" class="aspect-square rounded-[14px] bg-tile" />
        </div>
        <p v-else-if="!results.length" class="m-0 rounded-[18px] bg-tile px-4 py-6 text-center text-body text-mute">
          {{ q ? t('webui.admin.directory_posts_modal.no_match') : t('webui.admin.directory_posts_modal.empty') }}
        </p>
        <ul
          v-else
          class="m-0 grid list-none grid-cols-3 gap-2 p-0 sm:grid-cols-4"
          :aria-label="t('webui.admin.directory_posts_modal.list_label')"
        >
          <li v-for="post in results" :key="post.id">
            <button
              type="button"
              role="checkbox"
              :aria-checked="isPicked(post)"
              :aria-label="
                t('webui.admin.directory_posts_modal.post_label', { acct: post.acct, count: formatCount(post.likes) })
              "
              :disabled="!isPicked(post) && full"
              class="relative block aspect-square w-full overflow-hidden rounded-[14px] bg-tile disabled:opacity-40"
              :class="isPicked(post) ? 'ring-[3px] ring-ink ring-offset-2 ring-offset-surface' : ''"
              @click="toggle(post)"
            >
              <img v-if="post.preview" :src="post.preview" alt="" class="size-full object-cover" loading="lazy" />
              <span
                v-if="isPicked(post)"
                class="absolute top-1.5 right-1.5 flex size-6 items-center justify-center rounded-full bg-ink text-bg"
                aria-hidden="true"
              >
                <AppIcon name="checkmark-outline" :size="14" />
              </span>
              <span
                class="absolute inset-x-0 bottom-0 truncate bg-gradient-to-t from-black/60 px-2 pt-4 pb-1.5 text-left text-caption font-semibold text-white"
              >
                @{{ post.acct }}
              </span>
            </button>
          </li>
        </ul>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span class="mr-auto text-caption text-mute">
          {{ t('webui.admin.directory_posts_modal.picked_count', { picked: picked.length, max }) }}
        </span>
        <button v-if="picked.length" type="button" :class="textButton" @click="picked = []">
          {{ t('webui.common.clear') }}
        </button>
        <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.cancel') }}</button>
        <button type="button" :class="primaryButton" @click="emit('done', picked)">{{ t('webui.common.done') }}</button>
      </footer>
    </div>
  </ModalShell>
</template>
