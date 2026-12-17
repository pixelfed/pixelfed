<script setup lang="ts">
import { computed } from 'vue'
import SiteFooter from '@/components/SiteFooter.vue'
import { useInstance } from '@/composables/useInstance'
import { useNewsroom } from '@/composables/useNewsroom'
import { appConfig } from '@/lib/config'
import { formatDate } from '@/utils/format'

const instance = useInstance()
const newsroom = useNewsroom()

const domain = computed(() => instance.data.value?.uri || appConfig.domain)
const posts = computed(() => newsroom.data.value?.pages.flatMap((page) => page.data) ?? [])

const pill =
  'inline-flex h-touch items-center justify-center rounded-full border-[1.5px] border-ink px-[18px] text-[15px] font-semibold disabled:opacity-40'
</script>

<template>
  <div class="mx-auto flex w-full max-w-[760px] flex-col gap-10 pt-12">
    <header class="flex flex-col items-center gap-3 text-center">
      <span class="inline-flex h-7 items-center rounded-full bg-tile px-3 text-small text-ink-soft">{{ domain }}</span>
      <h1 class="font-display text-[40px] leading-[1.05] font-bold tracking-[-0.04em] text-balance">Newsroom</h1>
      <p class="text-body-lg text-pretty text-mute">News and updates from the people who run {{ domain }}.</p>
    </header>

    <div v-if="newsroom.isPending.value" class="flex flex-col" aria-busy="true" aria-label="Loading news">
      <div v-for="n in 3" :key="n" class="flex flex-col gap-3 border-b border-line py-6">
        <span class="h-3.5 w-28 rounded-full bg-tile" />
        <span class="h-6 w-3/4 rounded-full bg-tile" />
        <span class="h-4 w-full rounded-full bg-tile" />
      </div>
    </div>

    <div v-else-if="newsroom.isError.value" class="flex flex-col items-center gap-4 py-10 text-center">
      <p class="text-mute">News did not load.</p>
      <button type="button" :class="pill" @click="newsroom.refetch()">Try again</button>
    </div>

    <p v-else-if="posts.length === 0" class="py-10 text-center text-mute">No news yet.</p>

    <template v-else>
      <ol aria-label="News" class="flex flex-col border-t border-line">
        <li v-for="post in posts" :key="post.id" class="border-b border-line">
          <RouterLink :to="post.path" class="group flex items-start gap-5 py-6">
            <div class="flex min-w-0 flex-1 flex-col gap-2">
              <p class="flex flex-wrap gap-x-2 text-small text-mute">
                <time v-if="post.published_at" :datetime="post.published_at">{{ formatDate(post.published_at) }}</time>
                <span v-if="post.category" class="capitalize">{{ post.category }}</span>
                <span v-if="post.auth_only">Members only</span>
              </p>
              <h2 class="font-display text-title text-balance wrap-anywhere group-hover:underline">{{ post.title }}</h2>
              <p v-if="post.summary" class="line-clamp-3 text-[15px] leading-[1.5] text-ink-soft">{{ post.summary }}</p>
            </div>
            <img
              v-if="post.header_photo_url"
              :src="post.header_photo_url"
              alt=""
              loading="lazy"
              class="size-24 shrink-0 rounded-2xl bg-tile object-cover sm:size-28"
            />
          </RouterLink>
        </li>
      </ol>

      <div v-if="newsroom.hasNextPage.value" class="flex justify-center">
        <button
          type="button"
          :class="pill"
          :disabled="newsroom.isFetchingNextPage.value"
          @click="newsroom.fetchNextPage()"
        >
          {{ newsroom.isFetchingNextPage.value ? 'Loading' : 'Show older news' }}
        </button>
      </div>
    </template>

    <SiteFooter v-if="!newsroom.isPending.value" />
  </div>
</template>
