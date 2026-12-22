<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { keys } from '@/api/keys'
import { fetchMigration, startMigration } from '@/api/settings'
import AccountRow from '@/components/AccountRow.vue'
import FormField from '@/components/FormField.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsNotice from '@/components/Settings/SettingsNotice.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { useLayout } from '@/composables/useLayout'
import { useSession } from '@/composables/useSession'
import { appConfig } from '@/lib/config'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import { copyText } from '@/utils/download'
import { inputClass, primaryBlockButton, primaryButton, textButton } from '@/utils/form'

const { t } = useI18n()

const { active } = useLayout()
const { user } = useSession()
const queryClient = useQueryClient()

const query = useQuery({
  queryKey: keys.settings('migration'),
  queryFn: fetchMigration,
})

const form = reactive({
  acct: '',
  password: '',
})
const confirming = ref(false)
const copied = ref(false)

const migrate = useMutation({
  mutationFn: startMigration,
  onSuccess: async (data) => {
    queryClient.setQueryData(keys.settings('migration'), data)
    confirming.value = false
    form.acct = ''
    form.password = ''
    await queryClient.invalidateQueries({ queryKey: keys.session() })
  },
  onError: () => {
    confirming.value = false
  },
})

const isDock = computed(() => active.value === 'dock')
const handle = computed(() => (user.value ? `@${user.value.username}@${appConfig.domain}` : ''))
const settings = computed(() => query.data.value)
const errors = computed(() => getValidationErrors(migrate.error.value))
const failure = computed(() =>
  migrate.isError.value && Object.keys(errors.value).length === 0 ? getErrorMessage(migrate.error.value) : '',
)
const canSubmit = computed(() => form.acct.trim().includes('@') && form.password.length > 0 && !migrate.isPending.value)

async function copyHandle() {
  if (handle.value && (await copyText(handle.value))) {
    copied.value = true
    setTimeout(() => {
      copied.value = false
    }, 2000)
  }
}

function submit() {
  if (canSubmit.value) {
    migrate.reset()
    confirming.value = true
  }
}

function confirmMove() {
  migrate.mutate({ acct: form.acct.trim().replace(/^@/, ''), password: form.password })
}
</script>

<template>
  <SettingsPage page="Move account" :title="t('webui.settings.migration.title')">
    <SettingsSkeleton v-if="query.isPending.value" :rows="3" />
    <SettingsLoadError v-else-if="query.isError.value" @retry="query.refetch()" />

    <SettingsNotice v-else-if="settings && !settings.enabled">
      <p>{{ t('webui.settings.migration.disabled') }}</p>
    </SettingsNotice>

    <template v-else-if="settings">
      <section
        v-if="settings.moved_to"
        :aria-label="t('webui.settings.migration.current_move')"
        class="flex flex-col gap-2"
      >
        <h3 class="text-small font-semibold text-mute">{{ t('webui.settings.migration.moved_to') }}</h3>
        <AccountRow
          :name="settings.moved_to.acct"
          :avatar="settings.moved_to.avatar"
          :sub="settings.moved_to.display_name"
          :emojis="settings.moved_to.emojis"
          :size="44"
          class="border-y border-line py-2"
        />
      </section>

      <SettingsNotice v-if="settings.recently_migrated" icon="time-outline">
        <p>{{ t('webui.settings.migration.recently_migrated') }}</p>
      </SettingsNotice>

      <template v-else>
        <p class="text-pretty">
          {{ t('webui.settings.migration.intro') }}
        </p>

        <ol class="flex flex-col gap-4">
          <li class="flex gap-3">
            <span
              class="flex size-7 shrink-0 items-center justify-center rounded-full bg-ink text-caption font-semibold text-bg"
            >
              1
            </span>
            <div class="flex min-w-0 flex-col gap-1.5">
              <span class="text-[15px]">{{ t('webui.settings.migration.step_alias') }}</span>
              <code class="truncate rounded-lg bg-tile px-3 py-2 font-mono text-small">{{ handle }}</code>
              <span class="text-caption text-mute">
                {{ t('webui.settings.migration.full_address', { url: settings.profile_url }) }}
              </span>
              <button type="button" :class="[textButton, 'self-start']" @click="copyHandle">
                {{ copied ? t('webui.common.copied') : t('webui.common.copy_handle') }}
              </button>
            </div>
          </li>
          <li class="flex gap-3">
            <span
              class="flex size-7 shrink-0 items-center justify-center rounded-full bg-ink text-caption font-semibold text-bg"
            >
              2
            </span>
            <span class="text-[15px]">{{ t('webui.settings.migration.step_confirm') }}</span>
          </li>
        </ol>

        <form
          :aria-label="t('webui.settings.migration.move_account')"
          class="flex flex-col gap-5"
          @submit.prevent="submit"
        >
          <FormField :label="t('webui.settings.migration.new_account')" for="migration-acct" :error="errors.acct?.[0]">
            <input
              id="migration-acct"
              v-model="form.acct"
              type="text"
              autocapitalize="off"
              autocomplete="off"
              spellcheck="false"
              placeholder="username@example.social"
              :class="inputClass"
            />
          </FormField>

          <FormField
            :label="t('webui.settings.shared.current_password')"
            for="migration-password"
            :error="errors.password?.[0]"
          >
            <input
              id="migration-password"
              v-model="form.password"
              type="password"
              autocomplete="current-password"
              :class="inputClass"
            />
          </FormField>

          <p v-if="failure" class="text-small text-like" role="alert">{{ failure }}</p>

          <button
            type="submit"
            :class="isDock ? primaryBlockButton : [primaryButton, 'self-end']"
            :disabled="!canSubmit"
          >
            {{ migrate.isPending.value ? t('webui.settings.migration.moving') : 'Move account' }}
          </button>
        </form>
      </template>
    </template>
  </SettingsPage>

  <ConfirmModal
    v-if="confirming"
    :title="t('webui.settings.migration.move_account')"
    :body="t('webui.settings.migration.confirm_body', { account: form.acct.trim() })"
    confirm-label="Move account"
    pending-label="Moving"
    tone="danger"
    :pending="migrate.isPending.value"
    @confirm="confirmMove"
    @close="confirming = false"
  />
</template>
