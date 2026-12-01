<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import markUrl from '@/assets/pixelfed-mark.png'
import AppIcon from '@/components/AppIcon.vue'
import FeedSwitcher from '@/components/FeedSwitcher.vue'
import { useSiteConfig } from '@/composables/useSiteConfig'

const route = useRoute()
const { config } = useSiteConfig()

const isHome = computed(() => route.name === 'home')
const onMessages = computed(() => route.name === 'messages')
const onGroups = computed(() => route.path.startsWith('/groups'))
const groupsEnabled = computed(() => !!config.value?.features?.groups)
const title = computed(() => (typeof route.meta.title === 'string' ? route.meta.title : ''))
</script>

<template>
  <RouterLink to="/" aria-label="Pixelfed home" class="-ml-[7px] flex size-touch items-center justify-center">
    <img :src="markUrl" alt="" class="size-[30px] dark:invert" />
  </RouterLink>

  <FeedSwitcher v-if="isHome" size="sm" align="center" />
  <span v-else class="font-display text-title-sm">{{ title }}</span>

  <div class="-mr-2.5 flex items-center gap-1">
    <RouterLink
      v-if="groupsEnabled"
      to="/groups"
      aria-label="Groups"
      :aria-current="onGroups ? 'page' : undefined"
      class="flex size-touch items-center justify-center rounded-full hover:bg-tile aria-[current=page]:bg-screen"
    >
      <AppIcon :name="onGroups ? 'people' : 'people-outline'" :size="26" />
    </RouterLink>
    <RouterLink
      to="/messages"
      aria-label="Messages"
      :aria-current="onMessages ? 'page' : undefined"
      class="flex size-touch items-center justify-center rounded-full hover:bg-tile aria-[current=page]:bg-screen"
    >
      <AppIcon :name="onMessages ? 'paper-plane' : 'paper-plane-outline'" :size="26" />
    </RouterLink>
  </div>
</template>
