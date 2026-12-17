<script setup lang="ts">
import { computed, ref } from 'vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import IslandModal from '@/components/admin/IslandModal.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useIsland, useSetIsland } from '@/composables/useAdminFederation'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import { primaryButton } from '@/utils/form'
import { pluralize } from '@/utils/format'

const emit = defineEmits<{
  notice: [message: string]
  showAllowed: []
}>()

const { can } = useAdminSession()
const island = useIsland()
const save = useSetIsland()

const turningOn = ref(false)
const turningOff = ref(false)
const error = ref('')

const state = computed(() => island.data.value ?? null)
const canChange = computed(() => can('settings') && !!state.value && !state.value.managed)

const summary = computed(() => {
  const s = state.value
  if (!s) {
    return ''
  }
  if (s.managed) {
    return `${s.enabled ? 'On' : 'Off'}. Set with AP_ISLAND_MODE in the .env file on this server.`
  }
  if (!s.federating) {
    return 'Federation is off in Settings, so this server does not talk to other servers at all.'
  }
  return s.enabled
    ? `On. Only federating with ${pluralize(s.allowed, 'allowed server', 'allowed servers')}.`
    : "Off. Federating with every server that isn't blocked."
})

function open() {
  error.value = ''
  turningOn.value = true
}

function close() {
  error.value = ''
  turningOn.value = false
  turningOff.value = false
}

function turnOn(seed: boolean) {
  if (save.isPending.value) {
    return
  }
  error.value = ''
  save.mutate(
    { enabled: true, seed },
    {
      onSuccess: (value) => {
        close()
        emit(
          'notice',
          value.seeded
            ? `Island mode is on. ${pluralize(value.seeded, 'server was', 'servers were')} allowed first.`
            : 'Island mode is on.',
        )
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, 'Island mode could not be turned on.')
      },
    },
  )
}

function turnOff() {
  if (save.isPending.value) {
    return
  }
  error.value = ''
  save.mutate(
    { enabled: false, seed: false },
    {
      onSuccess: () => {
        close()
        emit('notice', 'Island mode is off.')
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, 'Island mode could not be turned off.')
      },
    },
  )
}
</script>

<template>
  <section
    aria-labelledby="island-title"
    class="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-[28px] p-[22px] sm:p-[26px]"
    :class="state?.enabled ? 'bg-ink text-bg' : 'bg-tile'"
    data-island-panel
    :data-island-state="state ? (state.enabled ? 'on' : 'off') : 'loading'"
  >
    <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-1">
      <h2 id="island-title" class="text-title">Island mode</h2>
      <p class="text-body" :class="state?.enabled ? 'opacity-75' : 'text-ink-soft'">
        {{ state ? summary : island.isError.value ? 'Island mode could not be loaded.' : 'Loading.' }}
      </p>
    </div>
    <div v-if="state" class="flex flex-wrap items-center gap-x-4 gap-y-2.5">
      <button
        v-if="state.enabled && state.allowed"
        type="button"
        class="inline-flex min-h-touch items-center text-small font-semibold underline-offset-2 hover:underline"
        @click="emit('showAllowed')"
      >
        See allowed servers
      </button>
      <button
        v-if="canChange && !state.enabled"
        type="button"
        :class="primaryButton"
        :disabled="!state.federating"
        @click="open"
      >
        Turn on
      </button>
      <button
        v-if="canChange && state.enabled"
        type="button"
        class="inline-flex h-touch shrink-0 items-center justify-center rounded-full bg-bg px-[18px] text-[15px] font-semibold text-ink disabled:opacity-40"
        @click="turningOff = true"
      >
        Turn off
      </button>
    </div>

    <IslandModal
      v-if="turningOn && state"
      :state="state"
      :pending="save.isPending.value"
      :error="error"
      @confirm="turnOn"
      @close="close"
    />
    <ConfirmModal
      v-if="turningOff"
      title="Turn off Island mode?"
      :body="`Every server that isn't blocked can federate with ${appConfig.domain} again, and posts and people from servers that weren't allowed show up again. Your allowlist stays saved.`"
      confirm-label="Turn off"
      pending-label="Turning off"
      :pending="save.isPending.value"
      :error="error"
      @confirm="turnOff"
      @close="close"
    />
  </section>
</template>
