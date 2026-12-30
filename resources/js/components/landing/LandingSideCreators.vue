<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import EmojiText from '@/components/EmojiText.vue'
import type { LandingPerson } from '@/composables/useLandingContent'

defineProps<{ title: string; creators: LandingPerson[] }>()

const { t } = useI18n()
</script>

<template>
  <section aria-labelledby="landing-side-creators" class="flex flex-col gap-2 rounded-[28px] bg-tile p-6">
    <h2 id="landing-side-creators" class="text-[19px] leading-tight font-semibold">{{ title }}</h2>
    <ul class="flex flex-col">
      <li v-for="creator in creators" :key="creator.key">
        <RouterLink
          :to="{ name: 'profile', params: { username: creator.acct } }"
          class="group flex items-center gap-3 py-2"
        >
          <img :src="creator.avatar" alt="" loading="lazy" class="size-11 shrink-0 rounded-full bg-bg object-cover" />
          <span class="flex min-w-0 flex-1 flex-col">
            <span class="truncate text-[15px] font-semibold">
              <EmojiText :text="creator.name" :emojis="creator.emojis" />
            </span>
            <span class="truncate text-small text-mute">@{{ creator.acct }}</span>
          </span>
          <span aria-hidden="true" class="text-[15px] font-semibold text-accent group-hover:underline">
            {{ t('webui.landing.view') }}
          </span>
        </RouterLink>
      </li>
    </ul>
  </section>
</template>
