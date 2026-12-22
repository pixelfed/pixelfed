<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { fetchWelcomeKits, markWelcomeSeen } from '@/api/starterKits'
import WelcomeKitCard from '@/components/WelcomeKitCard.vue'
import { useSession } from '@/composables/useSession'
import { appConfig } from '@/lib/config'

const { t } = useI18n()
const router = useRouter()
const { user } = useSession()

const query = useQuery({
  queryKey: ['welcome-kits'],
  queryFn: fetchWelcomeKits,
  staleTime: 0,
  gcTime: 0,
  retry: false,
})

let marked = false

function finish() {
  router.replace({ name: 'home' })
}

watch(
  () => [query.data.value, query.isError.value] as const,
  ([data, error]) => {
    if (error || (data && (!data.show || data.data.length === 0))) {
      finish()
      return
    }
    if (data && !marked) {
      marked = true
      markWelcomeSeen().catch(() => {})
    }
  },
  { immediate: true },
)
</script>

<template>
  <main class="flex min-h-dvh justify-center bg-bg px-4 pt-10 pb-28 sm:pt-14" data-welcome>
    <div class="flex w-full max-w-[560px] flex-col gap-6">
      <header class="flex flex-col gap-2 sm:items-center sm:text-center">
        <span class="text-small font-semibold text-mute">
          {{
            user
              ? t('webui.welcome.title_user', { domain: appConfig.domain, username: user.username })
              : t('webui.welcome.title', { domain: appConfig.domain })
          }}
        </span>
        <h1 class="font-display text-[30px] leading-[1.06] font-bold tracking-[-0.035em] sm:text-[38px]">
          {{ t('webui.welcome.heading') }}
        </h1>
        <p class="text-[15px] text-ink-soft">{{ t('webui.welcome.subheading', { domain: appConfig.domain }) }}</p>
      </header>

      <div
        v-if="query.isPending.value"
        class="flex flex-col gap-3"
        aria-busy="true"
        :aria-label="t('webui.welcome.loading_kits')"
      >
        <div v-for="index in 2" :key="index" class="flex flex-col gap-3 rounded-[22px] bg-tile p-3.5">
          <span class="aspect-[3.2/1] rounded-[14px] bg-screen" />
          <span class="h-4 w-1/2 rounded-full bg-screen" />
        </div>
      </div>

      <div v-else-if="query.data.value?.show" class="flex flex-col gap-3">
        <WelcomeKitCard v-for="kit in query.data.value.data" :key="kit.id" :kit="kit" />
      </div>
    </div>

    <div
      class="fixed inset-x-0 bottom-0 flex justify-center bg-gradient-to-t from-bg from-60% to-transparent px-4 pt-8 pb-[calc(1.5rem+env(safe-area-inset-bottom))]"
    >
      <div class="flex w-full max-w-[560px] flex-col items-center gap-2.5">
        <button
          type="button"
          class="h-12 w-full rounded-full bg-ink text-[15px] font-semibold text-bg"
          data-welcome-continue
          @click="finish"
        >
          {{ t('webui.welcome.continue') }}
        </button>
        <button type="button" class="min-h-touch px-3 text-small font-semibold text-mute" @click="finish">
          {{ t('webui.welcome.skip') }}
        </button>
      </div>
    </div>
  </main>
</template>
