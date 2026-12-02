<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed } from 'vue'
import PostDetail from '@/components/PostDetail.vue'
import { postTitle, useDocumentTitle } from '@/composables/useDocumentTitle'
import { useLayout } from '@/composables/useLayout'
import { useStatus } from '@/composables/useStatus'
import { loginHereUrl } from '@/lib/auth'
import { appConfig } from '@/lib/config'

const props = defineProps<{
  username: string
  id: string
}>()

const { isCompact } = useLayout()
const status = useStatus(() => props.id)

const notFound = computed(
  () => isAxiosError(status.error.value) && [403, 404, 410].includes(status.error.value.response?.status ?? 0),
)

useDocumentTitle(() => (status.data.value ? postTitle(status.data.value) : notFound.value ? 'Not found' : null))
</script>

<template>
  <section v-if="!status.data.value" class="flex flex-col items-start gap-3 py-16">
    <p v-if="status.isPending.value" class="text-mute">Loading.</p>
    <template v-else>
      <h1 class="font-display text-display">
        {{ notFound ? 'This page is not available.' : 'This post did not load.' }}
      </h1>
      <p v-if="notFound && appConfig.guest" class="text-mute">
        The post may have been removed, or only some people can see it.
        <a :href="loginHereUrl()" class="font-semibold text-accent">Log in</a>
        to check.
      </p>
      <RouterLink :to="{ name: 'home' }" class="text-small font-semibold text-accent">Go home</RouterLink>
    </template>
  </section>

  <PostDetail v-else-if="isCompact" :status="status.data.value" variant="stack" />

  <div v-else class="py-7">
    <div class="h-[min(820px,calc(100dvh-140px))] overflow-hidden rounded-2xl border border-line">
      <PostDetail :status="status.data.value" variant="split" />
    </div>
  </div>
</template>
