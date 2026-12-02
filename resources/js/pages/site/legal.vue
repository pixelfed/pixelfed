<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed } from 'vue'
import SiteFooter from '@/components/SiteFooter.vue'
import { useInstance } from '@/composables/useInstance'
import { useSitePage } from '@/composables/useSitePage'
import { appConfig } from '@/lib/config'
import type { SitePageKey } from '@/types/pixelfed'
import { formatDate } from '@/utils/format'

const props = defineProps<{
  page: SitePageKey
}>()

const instance = useInstance()
const query = useSitePage(() => props.page)

const data = computed(() => query.data.value)
const domain = computed(() => instance.data.value?.uri || appConfig.domain)
const updated = computed(() => (data.value?.custom ? formatDate(data.value.updated_at) : ''))
const missing = computed(() => isAxiosError(query.error.value) && query.error.value.response?.status === 404)

const pill =
  'inline-flex h-touch items-center justify-center rounded-full border-[1.5px] border-ink px-[18px] text-[15px] font-semibold'
</script>

<template>
  <div class="mx-auto flex w-full max-w-[680px] flex-col gap-10 pt-12">
    <div v-if="query.isPending.value" class="flex flex-col items-center gap-4" aria-busy="true">
      <div class="h-7 w-32 rounded-full bg-tile" />
      <div class="h-11 w-64 max-w-full rounded-2xl bg-tile" />
      <div class="mt-6 flex w-full flex-col gap-3">
        <div class="h-4 w-full rounded-full bg-tile" />
        <div class="h-4 w-11/12 rounded-full bg-tile" />
        <div class="h-4 w-4/5 rounded-full bg-tile" />
      </div>
    </div>

    <div v-else-if="!data" class="flex flex-col items-center gap-4 py-16 text-center">
      <h1 class="font-display text-title">{{ missing ? 'Page not found' : 'This page could not be loaded' }}</h1>
      <p class="text-mute">
        {{ missing ? 'This server has not published this page.' : 'Check your connection and try again.' }}
      </p>
      <RouterLink v-if="missing" :to="{ name: 'about' }" :class="pill">About this server</RouterLink>
      <button v-else type="button" :class="pill" @click="query.refetch()">Try again</button>
    </div>

    <template v-else>
      <header class="flex flex-col items-center gap-3 text-center">
        <span class="inline-flex h-7 items-center rounded-full bg-tile px-3 text-small text-ink-soft">
          {{ domain }}
        </span>
        <h1
          class="max-w-full font-display text-[40px] leading-[1.05] font-bold tracking-[-0.04em] text-balance wrap-anywhere"
        >
          {{ data.title }}
        </h1>
        <p v-if="updated" class="text-body text-mute">Last updated {{ updated }}</p>
      </header>

      <div class="prose-doc" v-html="data.content" />
    </template>

    <SiteFooter v-if="!query.isPending.value" />
  </div>
</template>
