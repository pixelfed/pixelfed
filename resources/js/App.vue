<script setup lang="ts">
import { defineAsyncComponent } from 'vue'
import { RouterView } from 'vue-router'
import AppUpdateToast from '@/components/AppUpdateToast.vue'
import { appConfig } from '@/lib/config'
import { remoteRequest } from '@/lib/remoteInteraction'

const RemoteInteractionSheet = defineAsyncComponent(() => import('@/components/RemoteInteractionSheet.vue'))
const remoteSheet = appConfig.guest && appConfig.intents
</script>

<template>
  <RouterView />
  <AppUpdateToast />
  <RemoteInteractionSheet v-if="remoteSheet && remoteRequest" />
</template>
