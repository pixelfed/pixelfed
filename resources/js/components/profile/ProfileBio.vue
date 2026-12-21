<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import ProfileLinksSheet from '@/components/profile/ProfileLinksSheet.vue'
import RichText from '@/components/RichText.vue'
import TranslateLine from '@/components/TranslateLine.vue'
import { useSession } from '@/composables/useSession'
import { useTranslatable } from '@/composables/useTranslation'
import type { Account, ProfileLink, RemoteVideoAccountRef, VideoChannelInfo } from '@/types/pixelfed'
import { linkRel, primaryLink } from '@/utils/profileLinks'

const props = withDefaults(
  defineProps<{
    account: Account
    links?: ProfileLink[] | null
    videoChannel?: VideoChannelInfo | null
    lines?: number
    center?: boolean
    small?: boolean
  }>(),
  {
    links: null,
    videoChannel: null,
    lines: 3,
    center: false,
    small: false,
  },
)

const { t } = useI18n()
const hasBio = computed(() => !!(props.account.note?.trim() || props.account.note_text?.trim()))
const website = computed(() => (props.links ? '' : props.account.website?.trim() || ''))
const location = computed(() => props.account.location?.trim() || '')
const primary = computed(() => (props.links ? primaryLink(props.links) : null))
const more = computed(() => (props.links ? props.links.length - (primary.value ? 1 : 0) : 0))
const rel = computed(() => linkRel(!!props.account.local))
const linksOpen = ref(false)
type LinkedRef = RemoteVideoAccountRef & { acct: string }

const owner = computed(() => {
  const ref = props.videoChannel?.kind === 'channel' ? props.videoChannel.owner : null
  return ref?.acct ? (ref as LinkedRef) : null
})
const channels = computed(() =>
  props.videoChannel?.kind === 'account'
    ? props.videoChannel.channels.filter((channel): channel is LinkedRef => !!channel.acct)
    : [],
)
const shownChannels = computed(() => channels.value.slice(0, 3))
const hasVideo = computed(() => !!owner.value || channels.value.length > 0)
const visible = computed(
  () => hasBio.value || !!website.value || !!location.value || !!primary.value || more.value > 0 || hasVideo.value,
)

function profileRoute(acct: string) {
  return { name: 'profile', params: { username: acct } }
}

const { user } = useSession()
const tr = useTranslatable(() => ({
  kind: 'bio',
  id: props.account.id,
  html: props.account.note,
  text: props.account.note_text,
  mine: user.value?.id === props.account.id,
}))
</script>

<template>
  <div v-if="visible" class="flex min-w-0 flex-col gap-2" :class="center ? 'items-center text-center' : ''">
    <RichText
      v-if="hasBio"
      :html="tr.html.value ?? account.note"
      :text="tr.text.value ?? account.note_text"
      :emojis="account.emojis"
      :max-lines="lines"
      :less-label="t('webui.profile.bio.less')"
      class="max-w-[60ch] text-ink-soft"
      :class="small ? 'text-[14px] leading-[1.45]' : 'text-[15px] leading-[1.45]'"
    />
    <TranslateLine v-if="hasBio" :t="tr" :class="center ? 'justify-center' : ''" />
    <div
      v-if="website || location || primary || more > 0 || hasVideo"
      class="flex flex-wrap gap-x-4 gap-y-1.5"
      :class="[small ? 'text-small' : 'text-[14px]', center ? 'justify-center' : '']"
    >
      <span v-if="owner" class="inline-flex min-w-0 items-center gap-1.5 text-mute" data-video-channel-owner>
        <AppIcon name="videocam-outline" :size="15" class="shrink-0" />
        <I18nT keypath="webui.profile.bio.channel_by" tag="span" scope="global" class="truncate">
          <template #account>
            <RouterLink :to="profileRoute(owner.acct)" class="font-semibold text-ink-soft hover:text-ink">
              @{{ owner.acct }}
            </RouterLink>
          </template>
        </I18nT>
      </span>
      <span v-else-if="channels.length" class="inline-flex min-w-0 items-center gap-1.5 text-mute" data-video-channels>
        <AppIcon name="videocam-outline" :size="15" class="shrink-0" />
        <span class="truncate">
          {{ t('webui.profile.bio.channels', channels.length) }}
          <template v-for="(channel, index) in shownChannels" :key="channel.id">
            <span v-if="index > 0">,</span>
            <RouterLink :to="profileRoute(channel.acct)" class="font-semibold text-ink-soft hover:text-ink">
              {{ channel.display_name || channel.username }}
            </RouterLink>
          </template>
          <span v-if="channels.length > shownChannels.length">
            {{ t('webui.profile.bio.and_more', { count: channels.length - shownChannels.length }) }}
          </span>
        </span>
      </span>
      <span v-if="location" class="inline-flex min-w-0 items-center gap-1.5 text-mute">
        <AppIcon name="location-outline" :size="15" class="shrink-0" />
        <span class="truncate">{{ location }}</span>
      </span>
      <a
        v-if="website"
        :href="website"
        rel="me noopener nofollow"
        target="_blank"
        class="inline-flex min-w-0 items-center gap-1.5 font-semibold text-accent"
      >
        <AppIcon name="link-outline" :size="15" class="shrink-0" />
        <span class="truncate">{{ website.replace(/^https?:\/\//, '').replace(/\/$/, '') }}</span>
      </a>
      <span v-if="primary || more > 0" class="inline-flex min-w-0 items-center gap-1.5" data-profile-links>
        <a
          v-if="primary?.url"
          :href="primary.url"
          :rel="rel"
          target="_blank"
          class="inline-flex min-w-0 items-center gap-1.5 font-semibold text-accent"
          data-profile-link-primary
        >
          <AppIcon name="link-outline" :size="15" class="shrink-0" />
          <span class="truncate">{{ primary.value }}</span>
        </a>
        <span
          v-if="primary?.verified_at"
          class="shrink-0 text-ok"
          :title="t('webui.common.verified')"
          data-profile-link-check
        >
          <AppIcon name="checkmark-circle" :size="15" />
          <span class="sr-only">{{ t('webui.common.verified') }}</span>
        </span>
        <button
          v-if="more > 0"
          type="button"
          class="shrink-0 font-semibold whitespace-nowrap text-mute hover:text-ink"
          :class="primary ? 'ml-1' : ''"
          aria-haspopup="dialog"
          data-profile-links-more
          @click="linksOpen = true"
        >
          {{ primary ? t('webui.profile.bio.and_more', { count: more }) : t('webui.profile.bio.more_info') }}
        </button>
      </span>
    </div>
    <ProfileLinksSheet v-if="linksOpen && links" :links="links" :local="!!account.local" @close="linksOpen = false" />
  </div>
</template>
