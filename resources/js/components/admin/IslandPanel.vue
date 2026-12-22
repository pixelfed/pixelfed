<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import IslandModal from '@/components/admin/IslandModal.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useIsland, useSetIsland } from '@/composables/useAdminFederation'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import { primaryButton } from '@/utils/form'
import { formatCount } from '@/utils/format'

const emit = defineEmits<{
  notice: [message: string]
  showAllowed: []
}>()

const { t } = useI18n()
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
    return t(s.enabled ? 'webui.admin.island_panel.managed_on' : 'webui.admin.island_panel.managed_off')
  }
  if (!s.federating) {
    return t('webui.admin.island_panel.federation_off')
  }
  return s.enabled
    ? t('webui.admin.island_panel.on_summary', { count: formatCount(s.allowed) }, s.allowed)
    : t('webui.admin.island_panel.off_summary')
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
            ? t('webui.admin.island_panel.on_seeded', { count: formatCount(value.seeded) }, value.seeded)
            : t('webui.admin.island_panel.on_notice'),
        )
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, t('webui.admin.island_panel.on_error'))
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
        emit('notice', t('webui.admin.island_panel.off_notice'))
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, t('webui.admin.island_panel.off_error'))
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
      <h2 id="island-title" class="text-title">{{ t('webui.admin.island_panel.title') }}</h2>
      <p class="text-body" :class="state?.enabled ? 'opacity-75' : 'text-ink-soft'">
        {{
          state
            ? summary
            : island.isError.value
              ? t('webui.admin.island_panel.load_error')
              : t('webui.admin.island_panel.loading')
        }}
      </p>
    </div>
    <div v-if="state" class="flex flex-wrap items-center gap-x-4 gap-y-2.5">
      <button
        v-if="state.enabled && state.allowed"
        type="button"
        class="inline-flex min-h-touch items-center text-small font-semibold underline-offset-2 hover:underline"
        @click="emit('showAllowed')"
      >
        {{ t('webui.admin.island_panel.see_allowed') }}
      </button>
      <button
        v-if="canChange && !state.enabled"
        type="button"
        :class="primaryButton"
        :disabled="!state.federating"
        @click="open"
      >
        {{ t('webui.admin.island_panel.turn_on') }}
      </button>
      <button
        v-if="canChange && state.enabled"
        type="button"
        class="inline-flex h-touch shrink-0 items-center justify-center rounded-full bg-bg px-[18px] text-[15px] font-semibold text-ink disabled:opacity-40"
        @click="turningOff = true"
      >
        {{ t('webui.common.turn_off') }}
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
      :title="t('webui.admin.island_panel.off_title')"
      :body="t('webui.admin.island_panel.off_body', { domain: appConfig.domain })"
      :confirm-label="t('webui.common.turn_off')"
      :pending-label="t('webui.common.turning_off')"
      :pending="save.isPending.value"
      :error="error"
      @confirm="turnOff"
      @close="close"
    />
  </section>
</template>
