<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import markUrl from '@/assets/pixelfed-mark.png'
import { useInstance } from '@/composables/useInstance'
import { usePinnedHeader } from '@/composables/useStaticHeader'
import { useI18n } from '@/i18n'
import { loginUrl } from '@/lib/auth'

const props = withDefaults(defineProps<{ tone?: 'default' | 'light' }>(), { tone: 'default' })

const { t } = useI18n()
const route = useRoute()
const instance = useInstance()
const pin = usePinnedHeader(() => props.tone !== 'light', 88)

const canRegister = computed(() => instance.data.value?.registrations !== false)

const small = 'inline-flex h-touch items-center justify-center rounded-full px-[18px] text-[15px] font-semibold'
</script>

<template>
  <header class="w-full" :class="pin.headerClass.value" :data-static-header="pin.active.value ? '' : undefined">
    <div
      class="mx-auto flex min-h-[72px] w-full max-w-[75rem] flex-wrap items-center justify-between gap-x-4 gap-y-2 px-6"
    >
      <RouterLink
        to="/"
        class="flex min-h-touch items-center gap-2.5 font-display text-[21px] font-bold tracking-[-0.03em]"
        :class="tone === 'light' ? 'text-white' : ''"
      >
        <img :src="markUrl" alt="" class="size-7" :class="tone === 'light' ? 'invert' : 'dark:invert'" />
        <span class="max-[420px]:sr-only">Pixelfed</span>
      </RouterLink>
      <nav :aria-label="t('landing.header.account')" class="flex items-center gap-2">
        <a
          :href="loginUrl(route.fullPath)"
          :class="[small, tone === 'light' ? 'border-[1.5px] border-white text-white' : 'border-[1.5px] border-ink']"
        >
          {{ t('landing.actions.logIn') }}
        </a>
        <a
          v-if="canRegister"
          href="/register"
          :class="[small, tone === 'light' ? 'bg-white text-[#111113]' : 'bg-ink text-bg']"
        >
          {{ t('landing.actions.createAccount') }}
        </a>
      </nav>
    </div>
  </header>
</template>
