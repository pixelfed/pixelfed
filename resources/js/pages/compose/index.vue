<script setup lang="ts">
import { onMounted, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import ComposeForm from '@/components/ComposeForm.vue'
import { useLayout } from '@/composables/useLayout'
import { useToast } from '@/composables/useToast'
import { sharedText, takeShared, type SharedPayload } from '@/lib/shareTarget'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const toast = useToast()
const { active } = useLayout()
const incoming = shallowRef<SharedPayload | null>(null)

onMounted(async () => {
  const shared = typeof route.query.shared === 'string' ? route.query.shared : null
  const text = typeof route.query.text === 'string' ? route.query.text : ''
  if (!shared && !text) {
    return
  }
  const payload = shared ? await takeShared(shared) : null
  if (shared && !payload) {
    toast.show({ message: t('webui.compose.shared_files_gone') })
  }
  const caption = sharedText([payload?.text, text])
  if (payload?.files.length || caption) {
    incoming.value = { files: payload?.files ?? [], text: caption }
  }
  router.replace({ query: {} })
})

function onDone() {
  router.push({ name: 'home' })
}
</script>

<template>
  <div class="flex flex-col">
    <header v-if="active !== 'dock'" class="flex h-16 items-center">
      <h1 class="font-display text-title">{{ t('webui.compose.title') }}</h1>
    </header>
    <ComposeForm variant="page" :incoming="incoming" @done="onDone" />
  </div>
</template>
