<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  createClient,
  createToken,
  deleteClient,
  fetchClients,
  fetchScopes,
  fetchTokens,
  renewToken,
  revokeToken,
  updateClient,
} from '@/api/developers'
import { keys } from '@/api/keys'
import { fetchAccountSettings } from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsNotice from '@/components/Settings/SettingsNotice.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { getErrorData, getErrorMessage, getValidationErrors } from '@/lib/http'
import type { OAuthClient, PersonalAccessToken } from '@/types/settings'
import { copyText } from '@/utils/download'
import { formatDate } from '@/utils/format'
import { inputClass, secondaryButton, textButton } from '@/utils/form'

const { t } = useI18n()

type Reveal = { title: string; body: string; items: { label: string; value: string }[] }

const dangerText = 'inline-flex min-h-touch shrink-0 items-center px-2 text-small font-semibold text-like'

const queryClient = useQueryClient()

const account = useQuery({ queryKey: keys.settings('account'), queryFn: fetchAccountSettings, staleTime: 60_000 })
const clients = useQuery({ queryKey: keys.settings('developers-clients'), queryFn: fetchClients })
const tokens = useQuery({ queryKey: keys.settings('developers-tokens'), queryFn: fetchTokens })
const tokensEnabled = computed(() => !!account.data.value?.personal_tokens)
const scopes = useQuery({
  queryKey: keys.settings('developers-scopes'),
  queryFn: fetchScopes,
  enabled: tokensEnabled,
  staleTime: Infinity,
})

const appForm = reactive({ open: false, id: '' as string, name: '', redirect: '' })
const tokenForm = reactive({ open: false, name: '', scopes: [] as string[] })
const removing = ref<OAuthClient | null>(null)
const revoking = ref<PersonalAccessToken | null>(null)
const renewing = ref<PersonalAccessToken | null>(null)
const reveal = ref<Reveal | null>(null)
const copied = ref('')

function errorText(error: unknown): string {
  const data = getErrorData<{ error?: string }>(error)
  return data.error || getErrorMessage(error)
}

const saveApp = useMutation({
  mutationFn: () =>
    appForm.id
      ? updateClient({ id: appForm.id, name: appForm.name.trim(), redirect: appForm.redirect.trim() })
      : createClient({ name: appForm.name.trim(), redirect: appForm.redirect.trim() }),
  onSuccess: (client) => {
    queryClient.invalidateQueries({ queryKey: keys.settings('developers-clients') })
    const created = !appForm.id
    appForm.open = false
    if (created) {
      reveal.value = {
        title: t('webui.settings.developers.app_created'),
        body: t('webui.settings.developers.app_created_body'),
        items: [
          { label: t('webui.settings.developers.client_id'), value: client.id },
          ...(client.plain_secret
            ? [{ label: t('webui.settings.developers.client_secret'), value: client.plain_secret }]
            : []),
        ],
      }
    }
  },
})

const removeApp = useMutation({
  mutationFn: (client: OAuthClient) => deleteClient(client.id),
  onSuccess: () => {
    queryClient.invalidateQueries({ queryKey: keys.settings('developers-clients') })
    removing.value = null
  },
})

const addToken = useMutation({
  mutationFn: () => createToken({ name: tokenForm.name.trim(), scopes: tokenForm.scopes }),
  onSuccess: (result) => {
    queryClient.invalidateQueries({ queryKey: keys.settings('developers-tokens') })
    tokenForm.open = false
    showToken(t('webui.settings.developers.token_created'), result.accessToken)
  },
})

const renew = useMutation({
  mutationFn: (token: PersonalAccessToken) => renewToken(token.id),
  onSuccess: (result) => {
    queryClient.invalidateQueries({ queryKey: keys.settings('developers-tokens') })
    renewing.value = null
    showToken(t('webui.settings.developers.token_renewed'), result.accessToken)
  },
})

const revoke = useMutation({
  mutationFn: (token: PersonalAccessToken) => revokeToken(token.id),
  onSuccess: () => {
    queryClient.invalidateQueries({ queryKey: keys.settings('developers-tokens') })
    revoking.value = null
  },
})

function showToken(title: string, value: string) {
  reveal.value = {
    title,
    body: t('webui.settings.developers.token_body'),
    items: [{ label: t('webui.settings.developers.access_token'), value }],
  }
}

function openApp(client: OAuthClient | null) {
  saveApp.reset()
  appForm.id = client?.id ?? ''
  appForm.name = client?.name ?? ''
  appForm.redirect = client?.redirect_uris.join(', ') ?? ''
  appForm.open = true
}

function openToken() {
  addToken.reset()
  tokenForm.name = ''
  tokenForm.scopes = ['read']
  tokenForm.open = true
}

function askRemove(client: OAuthClient) {
  removeApp.reset()
  removing.value = client
}

function askRenew(token: PersonalAccessToken) {
  renew.reset()
  renewing.value = token
}

function askRevoke(token: PersonalAccessToken) {
  revoke.reset()
  revoking.value = token
}

function toggleScope(id: string, on: boolean) {
  tokenForm.scopes = on ? [...new Set([...tokenForm.scopes, id])] : tokenForm.scopes.filter((scope) => scope !== id)
}

async function copy(value: string) {
  if (await copyText(value)) {
    copied.value = value
    window.setTimeout(() => {
      if (copied.value === value) {
        copied.value = ''
      }
    }, 2000)
  }
}

function tokenMeta(token: PersonalAccessToken): string {
  const parts = [token.created_at ? t('webui.settings.developers.created', { date: formatDate(token.created_at) }) : '']
  if (token.expires_at) {
    parts.push(t('webui.settings.shared.expires', { date: formatDate(token.expires_at) }))
  }
  return parts.filter(Boolean).join(' · ')
}

const appErrors = computed(() => getValidationErrors(saveApp.error.value))
const appError = computed(() =>
  saveApp.isError.value && !appErrors.value.name && !appErrors.value.redirect ? errorText(saveApp.error.value) : '',
)
const tokenErrors = computed(() => getValidationErrors(addToken.error.value))
const tokenError = computed(() =>
  addToken.isError.value && !tokenErrors.value.name ? errorText(addToken.error.value) : '',
)
const showTokens = computed(() => tokensEnabled.value || (tokens.data.value?.length ?? 0) > 0)
</script>

<template>
  <SettingsPage
    page="Developers"
    :title="t('webui.settings.developers.title')"
    :description="t('webui.settings.developers.description')"
  >
    <SettingsSkeleton v-if="account.isPending.value" :rows="3" />

    <SettingsNotice v-else-if="account.data.value && !account.data.value.developers">
      <p>{{ t('webui.settings.developers.disabled') }}</p>
    </SettingsNotice>

    <template v-else>
      <section aria-labelledby="dev-apps" class="flex flex-col gap-3">
        <div class="flex items-center justify-between gap-3">
          <h3 id="dev-apps" class="font-display text-title-sm">{{ t('webui.settings.developers.your_apps') }}</h3>
          <button type="button" :class="secondaryButton" @click="openApp(null)">
            {{ t('webui.settings.developers.new_app') }}
          </button>
        </div>

        <SettingsSkeleton v-if="clients.isPending.value" :rows="2" />
        <SettingsLoadError v-else-if="clients.isError.value" @retry="clients.refetch()" />
        <p v-else-if="!clients.data.value?.length" class="py-2 text-mute">
          {{ t('webui.settings.developers.no_apps') }}
        </p>
        <ul
          v-else
          class="flex flex-col divide-y divide-line border-y border-line"
          :aria-label="t('webui.settings.developers.your_apps')"
        >
          <li v-for="client in clients.data.value" :key="client.id" class="flex min-h-[72px] items-center gap-3 py-2.5">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-tile" aria-hidden="true">
              <AppIcon name="apps-outline" :size="22" />
            </span>
            <div class="flex min-w-0 flex-1 flex-col gap-0.5">
              <span class="flex items-center gap-2">
                <span class="truncate text-[15px] font-semibold">{{ client.name }}</span>
                <span
                  v-if="client.hold"
                  class="shrink-0 rounded-full bg-tile px-2 py-0.5 text-micro font-semibold"
                  :class="client.hold === 'revoked' ? 'text-like' : ''"
                >
                  {{ client.hold === 'review' ? t('webui.common.waiting_for_approval') : t('webui.common.turned_off') }}
                </span>
              </span>
              <span class="truncate font-mono text-caption text-mute">
                {{ t('webui.settings.developers.app_id', { id: client.id }) }}
              </span>
              <span class="truncate text-caption text-mute">
                {{ client.redirect_uris.join(', ') || t('webui.settings.developers.no_redirect') }}
              </span>
            </div>
            <div class="flex shrink-0 items-center gap-1">
              <button type="button" :class="textButton" class="px-2" @click="openApp(client)">
                {{ t('webui.common.edit') }}
              </button>
              <button type="button" :class="dangerText" @click="askRemove(client)">
                {{ t('webui.common.delete') }}
              </button>
            </div>
          </li>
        </ul>
      </section>

      <section v-if="showTokens" aria-labelledby="dev-tokens" class="mt-4 flex flex-col gap-3">
        <div class="flex items-center justify-between gap-3">
          <h3 id="dev-tokens" class="font-display text-title-sm">
            {{ t('webui.settings.developers.personal_tokens') }}
          </h3>
          <button v-if="tokensEnabled" type="button" :class="secondaryButton" @click="openToken">
            {{ t('webui.settings.developers.new_token') }}
          </button>
        </div>
        <p v-if="!tokensEnabled" class="text-small text-mute">
          {{ t('webui.settings.developers.tokens_disabled') }}
        </p>

        <SettingsSkeleton v-if="tokens.isPending.value" :rows="2" />
        <SettingsLoadError v-else-if="tokens.isError.value" @retry="tokens.refetch()" />
        <p v-else-if="!tokens.data.value?.length" class="py-2 text-mute">
          {{ t('webui.settings.developers.no_tokens') }}
        </p>
        <ul
          v-else
          class="flex flex-col divide-y divide-line border-y border-line"
          :aria-label="t('webui.settings.developers.personal_tokens')"
        >
          <li v-for="token in tokens.data.value" :key="token.id" class="flex min-h-[72px] items-center gap-3 py-2.5">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-tile" aria-hidden="true">
              <AppIcon name="key-outline" :size="22" />
            </span>
            <div class="flex min-w-0 flex-1 flex-col gap-1">
              <span class="truncate text-[15px] font-semibold">{{ token.name }}</span>
              <span class="truncate text-caption text-mute">{{ tokenMeta(token) }}</span>
              <span v-if="token.scopes.length" class="flex flex-wrap gap-1">
                <span
                  v-for="scope in token.scopes"
                  :key="scope"
                  class="rounded-full border border-line px-2 py-px text-micro text-mute"
                >
                  {{ scope }}
                </span>
              </span>
            </div>
            <div class="flex shrink-0 items-center gap-1">
              <button v-if="tokensEnabled" type="button" :class="textButton" class="px-2" @click="askRenew(token)">
                {{ t('webui.settings.developers.renew') }}
              </button>
              <button type="button" :class="dangerText" @click="askRevoke(token)">
                {{ t('webui.common.revoke') }}
              </button>
            </div>
          </li>
        </ul>
      </section>

      <I18nT keypath="webui.settings.developers.applications_note" tag="p" scope="global" class="text-small text-mute">
        <template #link>
          <RouterLink :to="{ name: 'settingsApplications' }" class="font-semibold text-accent">
            {{ t('webui.settings.shared.applications') }}
          </RouterLink>
        </template>
      </I18nT>
    </template>
  </SettingsPage>

  <ConfirmModal
    v-if="appForm.open"
    :title="appForm.id ? t('webui.settings.developers.edit_app') : t('webui.settings.developers.new_app')"
    :confirm-label="appForm.id ? t('webui.common.save') : t('webui.settings.developers.create_app')"
    :pending-label="appForm.id ? t('webui.common.saving') : t('webui.common.creating')"
    :pending="saveApp.isPending.value"
    :disabled="!appForm.name.trim() || !appForm.redirect.trim()"
    :error="appError"
    @confirm="saveApp.mutate()"
    @close="appForm.open = false"
  >
    <FormField :label="t('webui.common.name')" for="app-name" :error="appErrors.name?.[0]">
      <input id="app-name" v-model="appForm.name" type="text" maxlength="255" autocomplete="off" :class="inputClass" />
    </FormField>
    <FormField :label="t('webui.settings.developers.redirect_url')" for="app-redirect" :error="appErrors.redirect?.[0]">
      <input
        id="app-redirect"
        v-model="appForm.redirect"
        type="text"
        inputmode="url"
        autocapitalize="off"
        spellcheck="false"
        autocomplete="off"
        placeholder="https://example.com/callback"
        :class="inputClass"
      />
    </FormField>
    <p class="-mt-2 text-caption text-mute">{{ t('webui.settings.developers.redirect_hint') }}</p>
  </ConfirmModal>

  <ConfirmModal
    v-if="tokenForm.open"
    :title="t('webui.settings.developers.new_token')"
    :confirm-label="t('webui.settings.developers.create_token')"
    :pending-label="t('webui.common.creating')"
    :pending="addToken.isPending.value"
    :disabled="tokenForm.name.trim().length < 2"
    :error="tokenError"
    @confirm="addToken.mutate()"
    @close="tokenForm.open = false"
  >
    <FormField :label="t('webui.common.name')" for="token-name" :error="tokenErrors.name?.[0]">
      <input
        id="token-name"
        v-model="tokenForm.name"
        type="text"
        maxlength="255"
        autocomplete="off"
        :placeholder="t('webui.settings.developers.placeholder_token_name')"
        :class="inputClass"
      />
    </FormField>
    <fieldset class="flex flex-col gap-1.5">
      <legend class="mb-1.5 text-small font-semibold text-mute">
        {{ t('webui.settings.developers.permissions') }}
      </legend>
      <p v-if="scopes.isPending.value" class="text-small text-mute">
        {{ t('webui.settings.developers.loading_permissions') }}
      </p>
      <p v-else-if="scopes.isError.value" class="text-small text-like">
        {{ t('webui.settings.developers.permissions_failed') }}
      </p>
      <div
        v-else
        class="flex max-h-[260px] flex-col divide-y divide-line overflow-y-auto rounded-xl border border-line"
      >
        <label
          v-for="scope in scopes.data.value"
          :key="scope.id"
          class="flex cursor-pointer items-start gap-3 px-3.5 py-2.5"
        >
          <input
            type="checkbox"
            class="mt-0.5 size-[18px] shrink-0 cursor-pointer accent-ink"
            :checked="tokenForm.scopes.includes(scope.id)"
            @change="toggleScope(scope.id, ($event.target as HTMLInputElement).checked)"
          />
          <span class="flex min-w-0 flex-col">
            <span class="font-mono text-small">{{ scope.id }}</span>
            <span class="text-caption text-mute">{{ scope.description }}</span>
          </span>
        </label>
      </div>
    </fieldset>
  </ConfirmModal>

  <ConfirmModal
    v-if="reveal"
    :title="reveal.title"
    :body="reveal.body"
    :confirm-label="t('webui.common.done')"
    cancel-label=""
    @confirm="reveal = null"
    @close="reveal = null"
  >
    <div v-for="item in reveal.items" :key="item.label" class="flex flex-col gap-1.5">
      <span class="text-small font-semibold text-mute">{{ item.label }}</span>
      <div class="flex items-center gap-2 rounded-xl bg-tile py-2 pr-2 pl-3.5">
        <code class="min-w-0 flex-1 font-mono text-small break-all">{{ item.value }}</code>
        <button type="button" :class="textButton" class="shrink-0 px-2" @click="copy(item.value)">
          {{ copied === item.value ? t('webui.common.copied') : t('webui.common.copy') }}
        </button>
      </div>
    </div>
  </ConfirmModal>

  <ConfirmModal
    v-if="removing"
    :title="t('webui.settings.developers.delete_title', { name: removing.name })"
    :body="t('webui.settings.developers.delete_body')"
    :confirm-label="t('webui.common.delete')"
    :pending-label="t('webui.common.deleting')"
    tone="danger"
    :pending="removeApp.isPending.value"
    :error="removeApp.isError.value ? errorText(removeApp.error.value) : ''"
    @confirm="removeApp.mutate(removing!)"
    @close="removing = null"
  />

  <ConfirmModal
    v-if="renewing"
    :title="t('webui.settings.developers.renew_title', { name: renewing.name })"
    :body="t('webui.settings.developers.renew_body')"
    :confirm-label="t('webui.settings.developers.renew')"
    :pending-label="t('webui.settings.developers.renewing')"
    :pending="renew.isPending.value"
    :error="renew.isError.value ? errorText(renew.error.value) : ''"
    @confirm="renew.mutate(renewing!)"
    @close="renewing = null"
  />

  <ConfirmModal
    v-if="revoking"
    :title="t('webui.settings.shared.revoke_title', { name: revoking.name })"
    :body="t('webui.settings.developers.revoke_body')"
    :confirm-label="t('webui.common.revoke')"
    :pending-label="t('webui.settings.shared.revoking')"
    tone="danger"
    :pending="revoke.isPending.value"
    :error="revoke.isError.value ? errorText(revoke.error.value) : ''"
    @confirm="revoke.mutate(revoking!)"
    @close="revoking = null"
  />
</template>
