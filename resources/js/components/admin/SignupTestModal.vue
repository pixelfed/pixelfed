<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useTestSignup } from '@/composables/useAdminSignups'
import { getErrorMessage } from '@/lib/http'
import type { SignupTestResult } from '@/types/admin'
import { RULE_TYPE_LABELS, signupRuleMatch } from '@/utils/admin'
import { inputClass, primaryButton, secondaryButton } from '@/utils/form'

const emit = defineEmits<{
  close: []
}>()

const { t } = useI18n()
const test = useTestSignup()

const ip = ref('')
const email = ref('')
const username = ref('')
const result = ref<SignupTestResult | null>(null)
const error = ref('')

const filled = computed(() => !!(ip.value.trim() || email.value.trim() || username.value.trim()))

const networkLine = computed(() => {
  const network = result.value?.network
  if (!network) {
    return ''
  }
  const asn = network.asn ? `AS${network.asn}${network.asn_name ? ` ${network.asn_name}` : ''}` : ''
  return [network.country, asn].filter(Boolean).join(' · ')
})

function submit() {
  if (!filled.value || test.isPending.value) {
    return
  }
  error.value = ''
  test.mutate(
    { ip: ip.value.trim(), email: email.value.trim(), username: username.value.trim() },
    {
      onSuccess: (data) => {
        result.value = data
      },
      onError: (failure) => {
        result.value = null
        error.value = getErrorMessage(failure, t('webui.admin.signup_test_modal.test_failed'))
      },
    },
  )
}
</script>

<template>
  <ModalShell :label="t('webui.admin.signup_test_modal.title')" panel="w-full max-w-[520px]" @close="emit('close')">
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.admin.signup_test_modal.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="m-0 text-body text-ink-soft">
          {{ t('webui.admin.signup_test_modal.intro') }}
        </p>
        <FormField :label="t('webui.admin.signup_test_modal.ip_label')" for="test-ip">
          <input
            id="test-ip"
            v-model="ip"
            type="text"
            autocomplete="off"
            spellcheck="false"
            placeholder="203.0.113.7"
            :class="inputClass"
          />
        </FormField>
        <FormField :label="t('webui.common.email')" for="test-email">
          <input
            id="test-email"
            v-model="email"
            type="text"
            autocomplete="off"
            spellcheck="false"
            placeholder="someone@example.com"
            :class="inputClass"
          />
        </FormField>
        <FormField :label="t('webui.common.username')" for="test-username">
          <input
            id="test-username"
            v-model="username"
            type="text"
            autocomplete="off"
            spellcheck="false"
            placeholder="newperson"
            :class="inputClass"
          />
        </FormField>
        <div
          v-if="result"
          role="status"
          class="flex flex-col gap-1 rounded-[18px] px-[18px] py-3.5"
          :class="result.blocked ? 'bg-ink text-bg' : 'bg-tile'"
        >
          <span class="font-semibold">
            {{
              result.blocked
                ? t('webui.admin.signup_test_modal.result_stopped')
                : t('webui.admin.signup_test_modal.result_allowed')
            }}
          </span>
          <span v-if="result.rule" class="text-small opacity-80">
            {{
              t('webui.admin.signup_test_modal.by_rule', {
                type: RULE_TYPE_LABELS[result.rule.type]?.toLowerCase(),
                match: signupRuleMatch(result.rule),
              })
            }}
          </span>
          <span v-if="result.login_blocked" class="text-small opacity-80">
            {{ t('webui.admin.signup_test_modal.login_blocked') }}
          </span>
          <span v-if="networkLine" class="text-small opacity-80">{{ networkLine }}</span>
        </div>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.close') }}</button>
        <button type="submit" :class="primaryButton" :disabled="!filled || test.isPending.value">
          {{
            test.isPending.value ? t('webui.admin.signup_test_modal.testing') : t('webui.admin.signup_test_modal.test')
          }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
