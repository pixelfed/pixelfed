<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import AuthCard from '@/components/auth/AuthCard.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import { useAccount } from '@/composables/useAccount'
import { profileTitle, useDocumentTitle } from '@/composables/useDocumentTitle'
import { useFollow, useRelationship } from '@/composables/useFollow'
import { useInstance } from '@/composables/useInstance'
import { useSession } from '@/composables/useSession'
import { loginHereUrl } from '@/lib/auth'
import { appConfig } from '@/lib/config'
import { openRemoteInteraction } from '@/lib/remoteInteraction'
import { formatCount } from '@/utils/format'

const { t } = useI18n()
const route = useRoute()
const { user } = useSession()
const instance = useInstance()
const { stateOf, labelOf, toggle } = useFollow()

const username = computed(() => (typeof route.query.user === 'string' ? route.query.user.trim() : ''))
const account = useAccount(username)
const data = computed(() => account.data.value)
const isSelf = computed(() => !!user.value && !!data.value && user.value.id === data.value.id)
const relationship = useRelationship(
  () => data.value?.id,
  () => !!user.value && !isSelf.value,
)

const notFound = computed(
  () =>
    !username.value ||
    (isAxiosError(account.error.value) && [400, 404, 410, 422].includes(account.error.value.response?.status ?? 0)),
)
const canRegister = computed(() => instance.data.value?.registrations !== false)
const state = computed(() => (data.value ? stateOf(data.value.id) : 'none'))
const profile = computed(() => ({ name: 'profile', params: { username: data.value?.acct ?? username.value } }))
const handle = computed(() => {
  const acct = data.value?.acct ?? ''
  return acct.includes('@') ? `@${acct}` : `@${acct}@${appConfig.domain}`
})

useDocumentTitle(() =>
  data.value
    ? t('webui.intent.title_follow', { name: profileTitle(data.value) })
    : notFound.value
      ? t('webui.common.not_found')
      : null,
)

const big = 'inline-flex h-[52px] w-full items-center justify-center rounded-full px-6 text-[16px] font-semibold'
</script>

<template>
  <AuthCard>
    <div
      v-if="account.isPending.value && username"
      class="flex animate-pulse flex-col items-center gap-4 motion-reduce:animate-none"
      aria-hidden="true"
    >
      <span class="size-24 rounded-full bg-tile" />
      <span class="h-5 w-40 rounded-full bg-tile" />
      <span class="h-4 w-28 rounded-full bg-tile" />
      <span class="mt-4 h-[52px] w-full rounded-full bg-tile" />
    </div>

    <div v-else-if="!data" class="flex flex-col items-center gap-2 text-center">
      <h1 class="font-display text-title">
        {{ notFound ? t('webui.intent.account_not_available') : t('webui.intent.account_load_failed') }}
      </h1>
      <p class="text-[15px] text-mute">
        {{ notFound ? t('webui.intent.account_link_broken') : t('webui.intent.try_again_moment') }}
      </p>
      <RouterLink to="/" :class="[big, 'mt-5 bg-tile']">
        {{ t('webui.intent.go_to', { name: appConfig.name }) }}
      </RouterLink>
    </div>

    <div v-else class="flex flex-col items-center text-center">
      <Avatar :src="data.avatar" :name="data.username" :size="96" />
      <h1 class="mt-4 font-display text-title wrap-anywhere">
        <EmojiText :text="data.display_name || data.username" :emojis="data.emojis" />
      </h1>
      <p class="text-[15px] wrap-anywhere text-mute">{{ handle }}</p>
      <p class="mt-3 text-[15px]">
        <strong class="font-semibold">{{ formatCount(data.followers_count) }}</strong>
        {{ t('webui.intent.followers_label', data.followers_count) }}
      </p>

      <div class="mt-7 flex w-full flex-col gap-3">
        <template v-if="appConfig.guest">
          <a :href="loginHereUrl()" :class="[big, 'bg-ink text-bg']">
            {{ t('webui.intent.login_to_follow') }}
          </a>
          <button
            v-if="appConfig.intents"
            type="button"
            :class="[big, 'border-[1.5px] border-ink']"
            data-remote-follow
            @click="openRemoteInteraction({ kind: 'follow', account: data })"
          >
            {{ t('webui.intent.follow_from_server') }}
          </button>
          <a v-if="canRegister" href="/register" :class="[big, 'border-[1.5px] border-ink']">
            {{ t('webui.common.create_account') }}
          </a>
        </template>
        <p v-else-if="isSelf" class="text-[15px] text-mute">{{ t('webui.intent.own_account') }}</p>
        <button
          v-else
          type="button"
          :class="[big, state === 'none' ? 'bg-ink text-bg' : 'border-[1.5px] border-ink']"
          :aria-pressed="state !== 'none'"
          :disabled="relationship.isPending.value"
          @click="toggle(data)"
        >
          {{ labelOf(data.id) }}
        </button>
        <RouterLink :to="profile" :class="[big, 'bg-tile']">
          {{ t('webui.common.view_profile') }}
        </RouterLink>
      </div>
    </div>

    <template v-if="user" #after>
      <I18nT keypath="webui.intent.logged_in_as" tag="span" scope="global">
        <template #username>
          <RouterLink :to="{ name: 'profile', params: { username: user.username } }" class="font-semibold text-ink">
            @{{ user.username }}
          </RouterLink>
        </template>
      </I18nT>
    </template>
  </AuthCard>
</template>
