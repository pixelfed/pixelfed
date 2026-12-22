<script setup lang="ts">
import { computed, ref, toRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import EmojiText from '@/components/EmojiText.vue'
import { useDebounced } from '@/composables/useDebounced'
import { useGroupSimilarPosts } from '@/composables/useGroups'
import type { GroupPost } from '@/types/groups'
import { formatCount, timeAgo } from '@/utils/format'
import { SIMILAR_MIN_WORDS, highlight, searchTerms, searchWords } from '@/utils/groupSearch'
import { groupPostPreview } from '@/utils/groups'
const { t } = useI18n()

const props = defineProps<{
  groupId: string
  source: string
}>()

const emit = defineEmits<{
  peek: [post: GroupPost]
}>()

const settled = useDebounced(toRef(props, 'source'), 600)
const ready = computed(() => searchWords(settled.value).length >= SIMILAR_MIN_WORDS)
const similar = useGroupSimilarPosts(() => props.groupId, settled, ready)
const hidden = ref(false)
const terms = computed(() => searchTerms(settled.value))
const posts = computed(() =>
  ready.value && searchWords(props.source).length >= SIMILAR_MIN_WORDS ? (similar.data.value ?? []) : [],
)
const rows = computed(() =>
  posts.value.map((post) => ({
    post,
    headline: highlight(groupPostPreview(post).headline, terms.value),
  })),
)

watch(
  () => props.source.trim() === '',
  (blank) => {
    if (blank) {
      hidden.value = false
    }
  },
)

const mark = 'rounded-[4px] bg-accent/20 px-0.5 text-inherit dark:bg-accent/35'
</script>

<template>
  <div aria-live="polite">
    <section
      v-if="rows.length && !hidden"
      class="flex flex-col rounded-[18px] bg-surface px-3.5 pt-3 pb-1 ring-1 ring-line ring-inset dark:bg-screen"
      aria-labelledby="group-similar-heading"
      data-group-similar
    >
      <div class="flex items-center gap-2 pb-2">
        <AppIcon name="search-outline" :size="16" class="shrink-0 text-accent" />
        <h3 id="group-similar-heading" class="min-w-0 flex-1 text-[13.5px] font-semibold">
          {{ t('webui.groups.group_similar_posts.heading', { count: formatCount(rows.length) }, rows.length) }}
        </h3>
        <button
          type="button"
          class="h-8 shrink-0 px-1 text-caption font-semibold text-mute hover:text-ink"
          data-group-similar-hide
          @click="hidden = true"
        >
          {{ t('webui.common.hide') }}
        </button>
      </div>
      <button
        v-for="row in rows"
        :key="row.post.id"
        type="button"
        class="flex items-center gap-2.5 border-t border-line py-2.5 text-left"
        aria-haspopup="dialog"
        data-group-similar-row
        @click="emit('peek', row.post)"
      >
        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
          <span class="line-clamp-2 text-[14px] leading-[1.3] font-semibold wrap-anywhere">
            <template v-for="(part, index) in row.headline" :key="index">
              <mark v-if="part.hit" :class="mark"><EmojiText :text="part.text" :emojis="row.post.emojis" /></mark>
              <EmojiText v-else :text="part.text" :emojis="row.post.emojis" />
            </template>
          </span>
          <span class="flex items-center gap-1.5 text-caption text-mute">
            <span class="max-w-[12rem] truncate">{{ row.post.account.acct }}</span>
            <span aria-hidden="true">·</span>
            <time :datetime="row.post.created_at">{{ timeAgo(row.post.created_at, 'short') }}</time>
            <span aria-hidden="true">·</span>
            <span class="inline-flex items-center gap-1">
              <AppIcon name="chatbubble-outline" :size="11" />
              <span class="sr-only">{{ t('webui.groups.group_similar_posts.comments_label') }}</span>
              {{ formatCount(row.post.reply_count) }}
            </span>
          </span>
        </span>
        <AppIcon name="chevron-forward" :size="16" class="shrink-0 text-mute" />
      </button>
    </section>
  </div>
</template>
