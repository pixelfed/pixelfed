<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = withDefaults(
  defineProps<{
    canRegister: boolean
    size?: 'md' | 'lg'
    stack?: boolean
    tone?: 'default' | 'dark'
  }>(),
  {
    size: 'md',
    stack: false,
    tone: 'default',
  },
)

const { t } = useI18n()

const base = computed(() => [
  'flex items-center justify-center rounded-full font-semibold transition-transform hover:scale-[1.02] active:scale-[0.98] motion-reduce:transition-none',
  props.size === 'lg' ? 'h-[52px] px-7 text-[17px]' : 'h-12 px-6 text-[16px]',
  props.stack ? 'w-full' : '',
])
const primary = computed(() => (props.tone === 'dark' ? 'bg-white text-[#111113]' : 'bg-primary text-on-primary'))
const secondary = computed(() =>
  props.tone === 'dark' ? 'border-[1.5px] border-white text-white' : 'border-[1.5px] border-ink',
)
</script>

<template>
  <div class="flex gap-2.5" :class="stack ? 'w-full flex-col' : 'flex-wrap items-center'">
    <a v-if="canRegister" href="/register" :class="[base, primary]">{{ t('web.landing.create_account') }}</a>
    <a href="/login" :class="[base, canRegister ? secondary : primary]">{{ t('webui.landing.log_in') }}</a>
  </div>
</template>
