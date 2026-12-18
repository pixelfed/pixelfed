<script setup lang="ts">
import { I18nT } from 'vue-i18n'
import { formatCount } from '@/utils/format'

defineProps<{ keypath: string; count: number }>()
</script>

<template>
  <I18nT :keypath="keypath" :plural="count" tag="span" scope="global">
    <template #count>
      <strong class="font-semibold">{{ formatCount(count) }}</strong>
    </template>
  </I18nT>
</template>
