<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import SiteFooter from '@/components/SiteFooter.vue'
import { useDocumentTitle } from '@/composables/useDocumentTitle'
import { useNewsroomPost } from '@/composables/useNewsroom'
import { loginHereUrl } from '@/lib/auth'
import { appConfig } from '@/lib/config'
import { formatDate } from '@/utils/format'

const props = defineProps<{
  year: string
  month: string
  slug: string
}>()

const query = useNewsroomPost(() => ({ year: props.year, month: props.month, slug: props.slug }))

const post = computed(() => query.data.value)
const missing = computed(() => isAxiosError(query.error.value) && query.error.value.response?.status === 404)

useDocumentTitle(() => post.value?.title ?? (missing.value ? 'Not found' : null))

const pill =
  'inline-flex h-touch items-center justify-center rounded-full border-[1.5px] border-ink px-[18px] text-[15px] font-semibold'
</script>

<template>
  <div class="mx-auto flex w-full max-w-[680px] flex-col gap-8 pt-10">
    <RouterLink
      :to="{ name: 'newsroom' }"
      class="inline-flex min-h-touch items-center gap-1.5 self-start text-small font-semibold text-accent"
      data-page-back
    >
      <AppIcon name="chevron-back" :size="16" />
      Newsroom
    </RouterLink>

    <div v-if="query.isPending.value" class="flex flex-col gap-4" aria-busy="true" aria-label="Loading post">
      <span class="h-4 w-32 rounded-full bg-tile" />
      <span class="h-10 w-4/5 rounded-2xl bg-tile" />
      <span class="mt-4 h-4 w-full rounded-full bg-tile" />
      <span class="h-4 w-11/12 rounded-full bg-tile" />
    </div>

    <div v-else-if="!post" class="flex flex-col items-start gap-3 py-6">
      <h1 class="font-display text-display">
        {{ missing ? 'This page is not available.' : 'This post did not load.' }}
      </h1>
      <p v-if="missing && appConfig.guest" class="text-mute">
        Some posts are only for members.
        <a :href="loginHereUrl()" class="font-semibold text-accent">Log in</a>
        to check.
      </p>
      <button v-else-if="!missing" type="button" :class="pill" @click="query.refetch()">Try again</button>
    </div>

    <article v-else class="flex flex-col gap-8">
      <header class="flex flex-col gap-3">
        <p class="flex flex-wrap gap-x-2 text-small text-mute">
          <time v-if="post.published_at" :datetime="post.published_at">{{ formatDate(post.published_at) }}</time>
          <span v-if="post.category" class="capitalize">{{ post.category }}</span>
          <span v-if="post.auth_only">Members only</span>
        </p>
        <h1 class="font-display text-[40px] leading-[1.05] font-bold tracking-[-0.04em] text-balance wrap-anywhere">
          {{ post.title }}
        </h1>
        <p v-if="post.summary" class="text-body-lg text-pretty text-ink-soft">{{ post.summary }}</p>
      </header>

      <img
        v-if="post.header_photo_url"
        :src="post.header_photo_url"
        alt=""
        class="block aspect-[16/9] w-full rounded-tile bg-tile object-cover"
      />

      <div v-if="post.has_body && post.body" class="prose-doc" v-html="post.body" />
    </article>

    <SiteFooter v-if="!query.isPending.value" />
  </div>
</template>
