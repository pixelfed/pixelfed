<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import { useRelationship } from '@/composables/useFollow'
import { useSession } from '@/composables/useSession'
import { appConfig } from '@/lib/config'
import type { Status } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'
import { visibilityInfo, type LimitedVisibility } from '@/utils/visibility'

const props = withDefaults(
  defineProps<{
    status: Status
    kind: LimitedVisibility
    sheet?: boolean
  }>(),
  {
    sheet: false,
  },
)

const { t } = useI18n()
const { user } = useSession()
const acct = computed(() => props.status.account.acct)
const own = computed(() => !!user.value && user.value.id === props.status.account.id)
const followersOnly = computed(() => props.status.visibility === 'private')
const relationship = useRelationship(
  () => props.status.account.id,
  () => followersOnly.value && !!user.value && !own.value,
)
const meta = computed(() => visibilityInfo(props.kind, t))
const domain = appConfig.domain

const who = computed(() => {
  if (props.kind === 'local') {
    if (followersOnly.value) {
      return own.value
        ? t('webui.components.visibility.local_followers_own', { domain })
        : t('webui.components.visibility.local_followers_other', { domain, account: acct.value })
    }
    return t('webui.components.visibility.local_signed_in', { domain })
  }
  if (props.kind === 'private') {
    return own.value
      ? t('webui.components.visibility.private_own')
      : t('webui.components.visibility.private_other', { account: acct.value })
  }
  return own.value
    ? t('webui.components.visibility.public_own')
    : t('webui.components.visibility.public_other', { account: acct.value })
})

const rows = computed<{ icon: IconName; text: string }[]>(() => {
  if (props.kind === 'local') {
    return [
      { icon: 'server-outline', text: t('webui.components.visibility.never_sent') },
      { icon: 'chatbubble-outline', text: t('webui.components.visibility.stays_on', { domain }) },
    ]
  }
  return [
    { icon: 'eye-off-outline', text: t('webui.components.visibility.not_in_public') },
    ...(props.kind === 'unlisted'
      ? [{ icon: 'people-outline' as const, text: t('webui.components.visibility.followers_home_feed') }]
      : []),
  ]
})

const footer = computed(() =>
  followersOnly.value && !own.value && relationship.data.value?.following
    ? t('webui.components.visibility.you_follow', { account: acct.value })
    : '',
)
</script>

<template>
  <div class="flex flex-col gap-2.5 text-ink" data-visibility-card :data-kind="kind">
    <span v-if="sheet" class="-mt-1 mb-1 h-[5px] w-10 self-center rounded-full bg-line" aria-hidden="true" />
    <span class="flex items-center gap-2.5">
      <span class="flex size-[34px] shrink-0 items-center justify-center rounded-full bg-tile">
        <AppIcon :name="meta.icon" :size="18" />
      </span>
      <span class="text-[15px] font-semibold">{{ meta.label }}</span>
    </span>
    <span class="text-[14px] leading-[1.45] text-pretty">{{ who }}</span>
    <span v-for="row in rows" :key="row.text" class="flex items-center gap-2.5 text-[13px] text-ink-soft">
      <AppIcon :name="row.icon" :size="16" class="shrink-0" />
      {{ row.text }}
    </span>
    <span v-if="footer" class="border-t border-line pt-2.5 text-caption text-mute">{{ footer }}</span>
  </div>
</template>
