<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import LandingView from '@/components/landing/LandingView.vue'
import { useLandingPreview } from '@/composables/useAdminServer'
import { getErrorMessage } from '@/lib/http'
import { LANDING_DRAFT_KEY, layoutDef, readLandingDraft } from '@/lib/landingLayouts'
const { t } = useI18n()

const router = useRouter()
const draft = ref(readLandingDraft())
const preview = useLandingPreview(draft)

const label = computed(() => layoutDef(preview.data.value?.layout ?? draft.value?.layout ?? 'gallery').label)
const settingsHref = computed(() => router.resolve({ name: 'adminSettings', query: { section: 'landing' } }).href)

function onStorage(event: StorageEvent) {
  if (event.key === LANDING_DRAFT_KEY) {
    draft.value = readLandingDraft()
  }
}

function close(event: MouseEvent) {
  if (window.opener) {
    event.preventDefault()
    window.close()
  }
}

onMounted(() => window.addEventListener('storage', onStorage))
onBeforeUnmount(() => window.removeEventListener('storage', onStorage))
</script>

<template>
  <div class="min-h-dvh bg-bg text-ink">
    <div
      role="status"
      data-landing-preview-bar
      class="sticky top-0 z-40 flex min-h-12 flex-wrap items-center justify-between gap-x-4 gap-y-1 bg-ink px-4 py-2 text-[14px] text-bg"
    >
      <span>
        <strong class="font-semibold">{{ t('webui.admin.landing_preview.bar_title', { layout: label }) }}</strong>
        <span class="opacity-75 max-sm:hidden">
          · {{ draft ? t('webui.admin.landing_preview.bar_draft') : t('webui.admin.landing_preview.bar_saved') }}
        </span>
        <span v-if="preview.isFetching.value" class="opacity-75">
          · {{ t('webui.admin.landing_preview.updating') }}
        </span>
      </span>
      <a :href="settingsHref" class="inline-flex min-h-touch items-center font-semibold underline" @click="close">
        {{ t('webui.admin.landing_preview.close') }}
      </a>
    </div>
    <LandingView v-if="preview.data.value" :landing="preview.data.value" :ready="true" />
    <p v-else-if="preview.isError.value" class="p-6 text-small text-like" role="alert">
      {{ getErrorMessage(preview.error.value, t('webui.admin.landing_preview.load_failed')) }}
    </p>
  </div>
</template>
