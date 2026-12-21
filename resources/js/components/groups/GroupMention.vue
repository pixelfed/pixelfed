<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { RouteLocationRaw } from 'vue-router'
import { fetchGroup, lookupGroup } from '@/api/groups'
import { keys } from '@/api/keys'
import GroupMentionCard from '@/components/groups/GroupMentionCard.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useHoverCard } from '@/composables/useHoverCard'

const props = defineProps<{
  text: string
  to: RouteLocationRaw
  acct: string
  groupId: string | null
  linkClass: string
}>()

const { t } = useI18n()

const {
  anchor,
  card,
  wanted,
  open,
  popped,
  sheet,
  cardStyle,
  close,
  keepOpen,
  scheduleClose,
  onEnter,
  onLeave,
  onPressStart,
  onPressMove,
  onPressEnd,
  onClick,
  onContextMenu,
} = useHoverCard({ width: 320, height: 340 })

const query = useQuery({
  queryKey: computed(() => (props.groupId ? keys.group(props.groupId) : keys.groupLookup(props.acct))),
  queryFn: () => (props.groupId ? fetchGroup(props.groupId) : lookupGroup(props.acct)),
  enabled: wanted,
  staleTime: 60_000,
  retry: false,
})

const group = computed(() => query.data.value ?? null)
const label = computed(() => (group.value ? `${props.text}, ${group.value.name}` : props.text))

watch(
  () => query.isError.value,
  (failed) => {
    if (failed) {
      close()
    }
  },
)
</script>

<template>
  <RouterLink v-slot="{ href, navigate }" :to="to" custom>
    <a
      ref="anchor"
      :href="href"
      :class="linkClass"
      class="[-webkit-touch-callout:none]"
      :aria-label="label"
      :aria-expanded="open"
      data-group-mention
      :data-acct="acct"
      @click="onClick($event, navigate)"
      @pointerenter="onEnter"
      @pointerleave="onLeave"
      @pointerdown="onPressStart"
      @pointermove="onPressMove"
      @pointerup="onPressEnd"
      @pointercancel="onPressEnd"
      @contextmenu="onContextMenu"
    >
      {{ text }}
    </a>
  </RouterLink>

  <Teleport v-if="popped && !query.isError.value" to="body">
    <div
      ref="card"
      role="dialog"
      :aria-label="group ? group.name : t('webui.groups.group_mention.loading_group')"
      class="fixed z-[70]"
      :style="cardStyle"
      @pointerenter="keepOpen"
      @pointerleave="scheduleClose"
    >
      <GroupMentionCard v-if="group" :group="group" />
      <div
        v-else
        class="flex w-[320px] flex-col gap-3 rounded-[20px] border border-line bg-surface p-4 shadow-dock"
        aria-busy="true"
        data-group-mention-loading
      >
        <span class="h-[72px] rounded-xl bg-tile" />
        <span class="h-4 w-40 rounded-full bg-tile" />
        <span class="h-3 w-28 rounded-full bg-tile" />
        <span class="h-3 w-64 rounded-full bg-tile" />
        <span class="flex gap-2">
          <span class="h-9 w-16 rounded-full bg-tile" />
          <span class="h-9 w-28 rounded-full bg-tile" />
        </span>
      </div>
    </div>
  </Teleport>

  <ModalShell v-if="sheet && group" :label="group.name" padding="p-0" panel="w-full self-end" @close="close">
    <div class="w-full rounded-t-[28px] bg-surface px-5 pt-3 pb-8">
      <span aria-hidden="true" class="mx-auto mb-3 block h-[5px] w-10 rounded-full bg-edge" />
      <GroupMentionCard :group="group" sheet />
    </div>
  </ModalShell>
</template>
