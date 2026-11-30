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
        <span class="inline-flex h-7 items-center rounded-full bg-tile px-3 text-small text-ink-soft">{{
          domain
        }}</span>
        <h1
          class="max-w-full font-display text-[40px] leading-[1.05] font-bold tracking-[-0.04em] text-balance wrap-anywhere"
        >
          {{ data.title }}
        </h1>
        <p v-if="updated" class="text-body text-mute">Last updated {{ updated }}</p>
      </header>

      <div class="legal-prose" v-html="data.content" />
    </template>

    <SiteFooter v-if="!query.isPending.value" />
  </div>
</template>

<style scoped>
.legal-prose {
  color: var(--color-ink-soft);
  font-size: 16px;
  line-height: 1.65;
  overflow-wrap: anywhere;
}

.legal-prose > :deep(:first-child) {
  margin-top: 0;
}

.legal-prose > :deep(:last-child) {
  margin-bottom: 0;
}

.legal-prose :deep(:where(h1, h2, h3, h4, h5, h6)) {
  margin: 2.25rem 0 0.625rem;
  color: var(--color-ink);
  font-family: var(--font-display);
  font-weight: 700;
  line-height: 1.25;
  letter-spacing: -0.03em;
}

.legal-prose :deep(:where(h1, h2)) {
  font-size: 1.25rem;
}

.legal-prose :deep(h3) {
  font-size: 1.0625rem;
}

.legal-prose :deep(:where(h4, h5, h6)) {
  font-size: 1rem;
  letter-spacing: -0.01em;
}

.legal-prose :deep(:where(p, ul, ol, dl, blockquote, pre, table, address)) {
  margin: 0 0 1rem;
}

.legal-prose :deep(:where(ul, ol)) {
  padding-left: 1.5rem;
}

.legal-prose :deep(ul) {
  list-style-type: disc;
}

.legal-prose :deep(ol) {
  list-style-type: decimal;
}

.legal-prose :deep(ol[type='a']) {
  list-style-type: lower-alpha;
}

.legal-prose :deep(ol[type='A' s]) {
  list-style-type: upper-alpha;
}

.legal-prose :deep(ol[type='i']) {
  list-style-type: lower-roman;
}

.legal-prose :deep(ol[type='I' s]) {
  list-style-type: upper-roman;
}

.legal-prose :deep(li) {
  margin-bottom: 0.5rem;
}

.legal-prose :deep(li > :where(ul, ol)) {
  margin: 0.5rem 0 0;
}

.legal-prose :deep(dt) {
  color: var(--color-ink);
  font-weight: 600;
}

.legal-prose :deep(dd) {
  margin: 0 0 0.75rem;
}

.legal-prose :deep(a) {
  color: var(--color-accent);
}

.legal-prose :deep(a:hover) {
  text-decoration: underline;
}

.legal-prose :deep(:where(strong, b)) {
  color: var(--color-ink);
  font-weight: 600;
}

.legal-prose :deep(blockquote) {
  padding-left: 1rem;
  border-left: 3px solid var(--color-line);
}

.legal-prose :deep(code) {
  padding: 0.1em 0.3em;
  border-radius: 4px;
  background: var(--color-tile);
  font-size: 0.92em;
}

.legal-prose :deep(pre) {
  padding: 1rem;
  overflow-x: auto;
  border-radius: 16px;
  background: var(--color-tile);
}

.legal-prose :deep(pre code) {
  padding: 0;
  background: none;
}

.legal-prose :deep(table) {
  display: block;
  max-width: 100%;
  overflow-x: auto;
  border-collapse: collapse;
}

.legal-prose :deep(:where(th, td)) {
  padding: 0.5rem 0.75rem;
  border-bottom: 1px solid var(--color-line);
  text-align: left;
  vertical-align: top;
}

.legal-prose :deep(th) {
  color: var(--color-ink);
  font-weight: 600;
}

.legal-prose :deep(hr) {
  margin: 2rem 0;
  border: 0;
  border-top: 1px solid var(--color-line);
}
</style>
