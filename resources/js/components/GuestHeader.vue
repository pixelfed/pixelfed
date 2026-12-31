<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import BrandLogo from '@/components/BrandLogo.vue'
import { useInstance } from '@/composables/useInstance'
import { usePinnedHeader } from '@/composables/useStaticHeader'
import { useWideLogo } from '@/composables/useWideLogo'
import { loginUrl } from '@/lib/auth'
import { brand } from '@/lib/brand'

const props = withDefaults(defineProps<{ tone?: 'default' | 'light' }>(), { tone: 'default' })

const route = useRoute()
const { t } = useI18n()
const instance = useInstance()
const pin = usePinnedHeader(() => props.tone !== 'light', 88)

const wideLogo = useWideLogo('bar')
const wide = computed(() => (props.tone === 'light' ? null : wideLogo.value))
const canRegister = computed(() => instance.data.value?.registrations !== false)

const small = 'inline-flex h-touch items-center justify-center rounded-full px-[18px] text-[15px] font-semibold'
</script>

<template>
  <header
    class="w-full"
    :class="pin.headerClass.value"
    :data-brand-bar="tone === 'light' ? undefined : ''"
    :data-static-header="pin.active.value ? '' : undefined"
  >
    <div
      class="mx-auto flex min-h-[72px] w-full max-w-[75rem] flex-wrap items-center justify-between gap-x-4 gap-y-2 px-6"
    >
      <RouterLink
        to="/"
        class="flex min-h-touch min-w-0 items-center gap-2.5 font-display text-[21px] font-bold tracking-[-0.03em]"
        :class="tone === 'light' ? 'text-white' : ''"
      >
        <img
          v-if="wide"
          :src="wide.src"
          :width="wide.width"
          :height="wide.height"
          :alt="brand.name"
          class="h-8 w-auto max-w-[220px] object-contain object-left"
        />
        <template v-else>
          <BrandLogo :surface="tone === 'light' ? 'dark' : 'bar'" class="size-7" />
          <span class="line-clamp-1" :class="brand.logo === 'none' ? '' : 'max-[420px]:sr-only'">{{ brand.name }}</span>
        </template>
      </RouterLink>
      <nav :aria-label="t('webui.landing.account_links')" class="flex items-center gap-2">
        <a
          :href="loginUrl(route.fullPath)"
          :class="[small, tone === 'light' ? 'border-[1.5px] border-white text-white' : 'border-[1.5px] border-ink']"
        >
          {{ t('webui.landing.log_in') }}
        </a>
        <a
          v-if="canRegister"
          href="/register"
          :class="[small, tone === 'light' ? 'bg-white text-[#111113]' : 'bg-primary text-on-primary']"
        >
          {{ t('web.landing.create_account') }}
        </a>
      </nav>
    </div>
  </header>
</template>
