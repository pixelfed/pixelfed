<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { resolveStarterKit } from '@/api/starterKits'
import AppIcon from '@/components/AppIcon.vue'

const route = useRoute()
const router = useRouter()

const url = computed(() => (typeof route.query.url === 'string' ? route.query.url : ''))
const host = computed(() => {
  try {
    return new URL(url.value).host
  } catch {
    return ''
  }
})
const failed = ref(false)

async function open() {
  failed.value = false
  if (!host.value) {
    failed.value = true
    return
  }
  try {
    const kit = await resolveStarterKit(url.value)
    router.replace({ name: 'starterKit', params: { id: kit.id } })
  } catch {
    failed.value = true
  }
}

onMounted(open)
</script>

<template>
  <section class="mx-auto flex w-full max-w-[560px] flex-col items-start gap-3 py-16" data-kit-open>
    <template v-if="!failed">
      <p class="flex items-center gap-2.5 text-body-lg font-semibold" role="status">
        <AppIcon name="refresh-outline" :size="20" class="animate-spin motion-reduce:animate-none" />
        Opening the starter kit from {{ host }}
      </p>
    </template>
    <template v-else>
      <h1 class="font-display text-display">This starter kit can't be opened here.</h1>
      <p class="text-body text-mute">
        {{ host ? `${host} may be down, or kits from it can't be opened on this server.` : 'The link is not valid.' }}
      </p>
      <div class="flex flex-wrap items-center gap-4 pt-1">
        <a
          v-if="host"
          :href="url"
          target="_blank"
          rel="noopener noreferrer nofollow"
          class="inline-flex items-center gap-1.5 text-small font-semibold text-accent"
        >
          <AppIcon name="open-outline" :size="16" />
          Open on {{ host }}
        </a>
        <button v-if="host" type="button" class="text-small font-semibold text-accent" @click="open">Try again</button>
      </div>
    </template>
  </section>
</template>
