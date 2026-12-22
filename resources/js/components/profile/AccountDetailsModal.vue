<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { fetchAccountDetails } from '@/api/accounts'
import { keys } from '@/api/keys'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useLayout } from '@/composables/useLayout'
import { appConfig } from '@/lib/config'
import type { Account } from '@/types/pixelfed'
import { softwareLabel } from '@/utils/admin'
import { formatLongDate, timeAgo } from '@/utils/format'
import type { IconName } from '@/utils/ionicons'

const props = defineProps<{
  account: Account
}>()

const emit = defineEmits<{
  close: []
}>()

interface DetailRow {
  key: string
  icon: IconName
  label: string
  value: string
  ok?: boolean
}

const { t } = useI18n()
const route = useRoute()
const { isCompact } = useLayout()
const copied = ref(false)
let copiedTimer: ReturnType<typeof setTimeout> | undefined

const query = useQuery({
  queryKey: computed(() => keys.profileDetails(props.account.acct)),
  queryFn: () => fetchAccountDetails(props.account.acct),
  staleTime: 60_000,
})

const details = computed(() => query.data.value ?? null)
const name = computed(() => props.account.display_name?.trim() || props.account.username)
const pronouns = computed(() => (props.account.pronouns ?? []).join(', '))

const rows = computed<DetailRow[]>(() => {
  const value = details.value
  if (!value) {
    return []
  }
  const host = value.server.domain
  const software = value.server.software ? softwareLabel(value.server.software) : null
  const rows: DetailRow[] = []

  if (value.admin) {
    rows.push({
      key: 'admin',
      icon: 'shield-checkmark-outline',
      label: t('webui.common.admin'),
      value: t('webui.profile.details.helps_run', { host }),
    })
  }
  if (value.local && value.joined_at) {
    rows.push({
      key: 'joined',
      icon: 'calendar-outline',
      label: t('webui.profile.details.date_joined'),
      value: [formatLongDate(value.joined_at), timeAgo(value.joined_at)].filter(Boolean).join(' · '),
    })
  }
  if (!value.local && value.first_seen_at) {
    rows.push({
      key: 'first-seen',
      icon: 'eye-outline',
      label: t('webui.profile.details.first_seen_on', { domain: appConfig.domain }),
      value: formatLongDate(value.first_seen_at),
    })
  }
  rows.push({
    key: 'server',
    icon: 'server-outline',
    label: t('webui.common.server'),
    value: value.local
      ? t('webui.profile.details.this_server', { host })
      : [host, software].filter(Boolean).join(' · '),
  })
  if (value.verified_links.length > 0) {
    rows.push({
      key: 'links',
      icon: 'checkmark-circle',
      label: t('webui.profile.details.verified_links', value.verified_links.length),
      value: value.verified_links.map((link) => link.value).join(', '),
      ok: true,
    })
  }
  if (value.last_post_at) {
    rows.push({
      key: 'last-post',
      icon: 'time-outline',
      label: value.local ? t('webui.profile.details.last_post') : t('webui.profile.details.last_post_seen_here'),
      value: formatLongDate(value.last_post_at),
    })
  }
  if (value.moved_from.length > 0) {
    rows.push({
      key: 'moved-from',
      icon: 'swap-horizontal-outline',
      label: t('webui.profile.details.moved_from'),
      value: value.moved_from.map((acct) => `@${acct}`).join(', '),
    })
  }
  return rows
})

async function copyHandle() {
  if (!details.value) {
    return
  }
  try {
    await navigator.clipboard.writeText(`@${details.value.handle}`)
    copied.value = true
    clearTimeout(copiedTimer)
    copiedTimer = setTimeout(() => {
      copied.value = false
    }, 1500)
  } catch {}
}

watch(
  () => route.fullPath,
  () => emit('close'),
)

onBeforeUnmount(() => clearTimeout(copiedTimer))
</script>

<template>
  <ModalShell
    :label="t('webui.profile.account_details')"
    :padding="isCompact ? 'p-0' : 'p-6'"
    :panel="isCompact ? 'w-full self-end' : 'w-full max-w-[400px]'"
    @close="emit('close')"
  >
    <div
      class="flex w-full flex-col overflow-y-auto bg-surface"
      :class="isCompact ? 'max-h-[90dvh] rounded-t-[28px] pb-6' : 'max-h-[min(720px,100%)] rounded-tile'"
      data-account-details
    >
      <span v-if="isCompact" aria-hidden="true" class="mx-auto mt-3 block h-[5px] w-10 shrink-0 rounded-full bg-edge" />
      <header class="flex h-14 shrink-0 items-center px-2">
        <span aria-hidden="true" class="size-touch shrink-0" />
        <h2 class="flex-1 text-center text-[16px] font-semibold">{{ t('webui.profile.account_details') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>

      <div class="flex flex-col items-center gap-0.5 px-5 pt-1 pb-3 text-center">
        <Avatar :src="account.avatar" :name="account.username" :size="72" class="mb-2" />
        <b class="max-w-full truncate text-[17px] font-semibold tracking-[-0.01em]">
          <EmojiText :text="name" :emojis="account.emojis" />
        </b>
        <span class="max-w-full text-small wrap-anywhere text-mute">
          @{{ account.acct }}
          <template v-if="pronouns">· {{ pronouns }}</template>
        </span>
      </div>

      <div
        v-if="query.isPending.value"
        role="status"
        :aria-label="t('webui.common.loading')"
        class="flex flex-col gap-5 px-6 pt-3 pb-6"
      >
        <span v-for="n in 4" :key="n" aria-hidden="true" class="flex items-start gap-3.5">
          <span class="size-[22px] shrink-0 rounded-full bg-tile" />
          <span class="flex flex-col gap-2">
            <span class="h-3.5 w-24 rounded-full bg-tile" />
            <span class="h-3 w-44 rounded-full bg-tile" />
          </span>
        </span>
      </div>

      <p v-else-if="query.isError.value" class="px-6 pt-2 pb-8 text-center text-mute">
        {{ t('webui.profile.details.load_failed') }}
        <button type="button" class="font-semibold text-accent" @click="query.refetch()">
          {{ t('webui.common.try_again') }}
        </button>
      </p>

      <div v-else-if="details" class="flex flex-col px-6 pb-6">
        <ul class="flex flex-col">
          <li v-for="row in rows" :key="row.key" class="flex items-start gap-3.5 py-2.5" :data-detail="row.key">
            <AppIcon :name="row.icon" :size="22" :class="row.ok ? 'text-ok' : ''" />
            <span class="flex min-w-0 flex-col gap-0.5">
              <b class="text-[15px] font-semibold">{{ row.label }}</b>
              <span class="text-body wrap-anywhere text-mute">{{ row.value }}</span>
            </span>
          </li>
          <li class="flex items-start gap-3.5 py-2.5" data-detail="handle">
            <AppIcon name="at-outline" :size="22" />
            <span class="flex min-w-0 flex-1 flex-col gap-0.5">
              <b class="text-[15px] font-semibold">{{ t('webui.profile.details.full_handle') }}</b>
              <span class="text-body wrap-anywhere text-mute">@{{ details.handle }}</span>
            </span>
            <button
              type="button"
              class="relative -mt-1 -mr-1.5 flex size-9 shrink-0 items-center justify-center rounded-full bg-tile before:absolute before:-inset-1 before:content-[''] hover:bg-hover"
              :aria-label="copied ? t('webui.profile.details.handle_copied') : t('webui.common.copy_handle')"
              @click="copyHandle"
            >
              <AppIcon :name="copied ? 'checkmark' : 'copy-outline'" :size="17" />
            </button>
          </li>
        </ul>

        <template v-if="!details.local">
          <a
            :href="account.url"
            target="_blank"
            rel="noopener noreferrer"
            class="mt-2.5 inline-flex h-touch items-center justify-center gap-2 rounded-full bg-tile text-[15px] font-semibold hover:bg-hover"
          >
            <AppIcon name="globe-outline" :size="18" />
            {{ t('webui.profile.view_original_profile') }}
          </a>
          <p class="mt-3 text-center text-caption text-mute">
            {{ t('webui.profile.details.remote_note', { domain: appConfig.domain }) }}
          </p>
        </template>
      </div>
    </div>
  </ModalShell>
</template>
