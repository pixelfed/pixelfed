<script setup lang="ts">
import { computed, ref } from 'vue'
import { checkBrandCloud, copyBrandImage } from '@/api/admin'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import { useBrandCloud } from '@/composables/useAdminServer'
import { useSettingsForm } from '@/composables/useSettingsForm'
import { getErrorMessage } from '@/lib/http'

const { data } = useSettingsForm()
const toggle = useBrandCloud()
const progress = ref<number | null>(null)
const problem = ref('')

const cloud = computed(() => data.value.brand.cloud)
const busy = computed(() => progress.value !== null || toggle.isPending.value)
const line = computed(() => {
  if (problem.value) {
    return `Nothing changed. ${problem.value}`
  }
  if (progress.value !== null) {
    return 'Checking your bucket, then copying your files'
  }
  return cloud.value.on
    ? `Loading from ${cloud.value.host ?? 'cloud storage'}. A copy stays on this server as a backup.`
    : 'Logos, icons and images load from this server'
})

async function change() {
  if (busy.value) {
    return
  }
  problem.value = ''
  try {
    if (cloud.value.on) {
      await toggle.mutateAsync(false)
      return
    }
    progress.value = 0
    await checkBrandCloud()
    const slots = [...cloud.value.slots]
    for (const [index, slot] of slots.entries()) {
      progress.value = Math.round(((index + 0.5) / (slots.length + 1)) * 100)
      await copyBrandImage(slot)
    }
    progress.value = 100
    await toggle.mutateAsync(true)
  } catch (err) {
    problem.value = getErrorMessage(err, 'Your bucket could not be reached.')
  } finally {
    progress.value = null
  }
}
</script>

<template>
  <section
    aria-labelledby="brand-cloud"
    data-brand-cloud
    class="flex flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
  >
    <div class="flex items-center gap-5">
      <div class="flex min-w-0 flex-1 flex-col gap-1">
        <h2 id="brand-cloud" class="font-display text-title">Keep these in cloud storage</h2>
        <p class="text-body wrap-anywhere" :class="problem ? 'text-like' : 'text-mute'" role="status">{{ line }}</p>
      </div>
      <AdminSwitch
        :checked="cloud.on || progress !== null"
        label="Keep these in cloud storage"
        :disabled="toggle.isPending.value"
        @toggle="change"
      />
    </div>
    <div v-if="progress !== null" class="h-1.5 overflow-hidden rounded-full bg-hover-strong">
      <span
        class="block h-full rounded-full bg-primary transition-[width] duration-300 motion-reduce:transition-none"
        :style="{ width: `${progress}%` }"
      />
    </div>
  </section>
</template>
