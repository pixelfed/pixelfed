<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import GroupJoinButton from '@/components/groups/GroupJoinButton.vue'
import { loginUrl } from '@/lib/auth'
import type { Group } from '@/types/groups'
import { primaryButton } from '@/utils/form'

const props = withDefaults(
  defineProps<{
    group: Group
    reason?: 'private' | 'signed-in'
  }>(),
  {
    reason: 'private',
  },
)

const { t } = useI18n()
const route = useRoute()

const title = computed(() =>
  props.reason === 'signed-in'
    ? t('webui.groups.group_gate.title_signed_in')
    : t('webui.groups.group_gate.title_private'),
)

const host = computed(() => props.group.remote?.host ?? null)

const text = computed(() => {
  if (props.reason === 'signed-in') {
    return t('webui.groups.group_gate.text_signed_in')
  }
  if (host.value) {
    if (props.group.self?.requested) {
      return t('webui.groups.group_gate.remote_requested', { host: host.value })
    }
    if (props.group.self?.rejected) {
      return t('webui.groups.group_gate.remote_rejected', { host: host.value })
    }
    if (!props.group.self) {
      return t('webui.groups.group_gate.remote_guest', { host: host.value })
    }
    return t('webui.groups.group_gate.remote_ask', { host: host.value })
  }
  if (props.group.self?.requested) {
    return t('webui.groups.group_gate.requested')
  }
  if (props.group.self?.rejected) {
    return t('webui.groups.group_gate.rejected')
  }
  if (!props.group.self) {
    return t('webui.groups.group_gate.guest')
  }
  return t('webui.groups.group_gate.ask')
})
</script>

<template>
  <div class="flex flex-col items-center gap-3 rounded-tile bg-tile px-6 py-12 text-center">
    <span class="flex size-14 items-center justify-center rounded-full bg-surface dark:bg-screen">
      <AppIcon :name="reason === 'signed-in' ? 'log-in-outline' : 'lock-closed-outline'" :size="26" />
    </span>
    <h2 class="font-display text-title-sm">{{ title }}</h2>
    <p class="max-w-[380px] text-[15px] text-pretty text-ink-soft">{{ text }}</p>
    <div v-if="reason === 'signed-in'" class="pt-2">
      <a :href="loginUrl(route.fullPath)" :class="primaryButton">{{ t('webui.common.log_in') }}</a>
    </div>
    <div v-else-if="!group.self?.requested && !group.self?.rejected" class="pt-2">
      <GroupJoinButton :group="group" />
    </div>
  </div>
</template>
