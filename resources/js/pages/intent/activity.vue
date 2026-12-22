<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { fetchAccount, followAccount } from '@/api/accounts'
import { resolveIntentObject, type IntentPage } from '@/api/activityIntents'
import type { Visibility } from '@/api/compose'
import { keys } from '@/api/keys'
import { favourite, postReply, reblog } from '@/api/statuses'
import AppIcon from '@/components/AppIcon.vue'
import AuthCard from '@/components/auth/AuthCard.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import { useDocumentTitle } from '@/composables/useDocumentTitle'
import { useRelationship } from '@/composables/useFollow'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { useStatus } from '@/composables/useStatus'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import { fullHandle, intentReturn, isLocalAccount } from '@/utils/activityIntents'
import { formatCount } from '@/utils/format'
import { textareaClass } from '@/utils/form'
import type { IconName } from '@/utils/ionicons'

const props = defineProps<{ type: IntentPage }>()

const { t } = useI18n()
const route = useRoute()
const { user } = useSession()
const { limits } = useSiteConfig()

function query(name: string): string {
  const value = route.query[name]
  return typeof value === 'string' ? value.trim() : ''
}

const object = computed(() => (props.type === 'create' ? query('inReplyTo') : query('object')))
const onSuccess = computed(() => intentReturn(query('on-success')))
const onCancel = computed(() => intentReturn(query('on-cancel')))

const resolved = useQuery({
  queryKey: computed(() => keys.activityIntent(props.type, object.value)),
  queryFn: () => resolveIntentObject(props.type, object.value),
  enabled: computed(() => !!object.value),
  retry: false,
  staleTime: Infinity,
})

const statusId = computed(() => (resolved.data.value?.type === 'status' ? resolved.data.value.id : ''))
const accountId = computed(() => (resolved.data.value?.type === 'account' ? resolved.data.value.id : ''))
const status = useStatus(statusId, () => !!statusId.value)
const account = useQuery({
  queryKey: computed(() => keys.account(accountId.value)),
  queryFn: () => fetchAccount(accountId.value),
  enabled: computed(() => !!accountId.value),
})
const isSelf = computed(() => !!accountId.value && user.value?.id === accountId.value)
const relationship = useRelationship(accountId, () => !!accountId.value && !isSelf.value)

const post = computed(() => status.data.value ?? null)
const person = computed(() => account.data.value ?? null)
const author = computed(() => post.value?.account ?? person.value)
const ready = computed(() => (props.type === 'follow' ? !!person.value : !!post.value))
const failed = computed(
  () =>
    !object.value || resolved.isError.value || (props.type === 'follow' ? account.isError.value : status.isError.value),
)
const loading = computed(() => !failed.value && !ready.value)

const server = computed(() => {
  const value = author.value
  if (!value) {
    return ''
  }
  return isLocalAccount(value) ? appConfig.domain : (value.acct.split('@')[1] ?? '')
})
const noun = computed(() => (post.value?.in_reply_to_id ? 'comment' : 'post'))
const who = computed(() => author.value?.username ?? '')
const thumb = computed(() => {
  const media = post.value?.media_attachments?.[0]
  return post.value && !post.value.sensitive && media ? media.preview_url || media.url : ''
})
const text = computed(() => {
  const value = post.value
  if (!value) {
    return ''
  }
  if (value.spoiler_text) {
    return t('webui.intent.content_warning', { text: value.spoiler_text })
  }
  return (
    value.content_text ??
    new DOMParser().parseFromString(value.content ?? '', 'text/html').body.textContent?.trim() ??
    ''
  )
})

const draft = ref(query('content'))
const remaining = computed(() => limits.value.captionLength - draft.value.length)
const replyVisibility = computed<Visibility>(() => {
  if (user.value?.locked) {
    return 'private'
  }
  const scope = post.value?.visibility
  return scope === 'private' || scope === 'unlisted' ? scope : 'public'
})
const audience = computed(() =>
  replyVisibility.value === 'private' ? 'followers' : replyVisibility.value === 'unlisted' ? 'unlisted' : 'public',
)

const already = computed(() => {
  if (props.type === 'like') {
    return !!post.value?.favourited
  }
  if (props.type === 'announce') {
    return !!post.value?.reblogged
  }
  if (props.type === 'follow') {
    return !!relationship.data.value?.following || !!relationship.data.value?.requested
  }
  return false
})

const blocked = computed(() => {
  if (props.type === 'follow') {
    return isSelf.value ? t('webui.intent.own_account') : ''
  }
  if (props.type === 'announce' && post.value && (post.value.visibility ?? 'public') !== 'public') {
    return t('webui.intent.only_public')
  }
  if (props.type === 'create' && post.value?.comments_disabled) {
    return noun.value === 'comment' ? t('webui.intent.replies_off_comment') : t('webui.intent.replies_off_post')
  }
  return ''
})

const heading = computed(() => {
  switch (props.type) {
    case 'follow':
      return t('webui.intent.heading_follow', { name: person.value?.display_name || who.value })
    case 'announce':
      return noun.value === 'comment' ? t('webui.intent.heading_share_comment') : t('webui.intent.heading_share_post')
    case 'create':
      return t('webui.intent.heading_reply', { name: who.value })
    default:
      return noun.value === 'comment' ? t('webui.intent.heading_like_comment') : t('webui.intent.heading_like_post')
  }
})
const verb = computed(
  () =>
    ({
      follow: t('webui.common.follow'),
      like: t('webui.common.like'),
      announce: t('webui.common.share'),
      create: t('webui.intent.reply'),
    })[props.type],
)
const verbIcon = computed<IconName>(
  () =>
    ({ follow: 'person-add-outline', like: 'heart', announce: 'sync', create: 'chatbubble-outline' } as const)[
      props.type
    ],
)

useDocumentTitle(() =>
  ready.value ? heading.value.replace(/\?$/, '') : failed.value ? t('webui.common.not_found') : null,
)

const busy = ref(false)
const error = ref('')
const outcome = ref<'done' | 'cancelled' | null>(null)
const doneTitle = ref('')
const closeFailed = ref(false)

const canSubmit = computed(
  () => !busy.value && !blocked.value && (props.type !== 'create' || (!!draft.value.trim() && remaining.value >= 0)),
)

function finish(kind: 'done' | 'cancelled') {
  outcome.value = kind
  const target = kind === 'done' ? onSuccess.value : onCancel.value
  if (target && 'close' in target) {
    window.close()
    window.setTimeout(() => {
      closeFailed.value = true
    }, 400)
  }
}

function completed(title: string) {
  doneTitle.value = title
  finish('done')
}

async function confirm() {
  if (!canSubmit.value) {
    return
  }
  busy.value = true
  error.value = ''
  try {
    if (props.type === 'follow' && person.value) {
      const result = await followAccount(person.value.id)
      completed(result.requested && !result.following ? t('webui.intent.requested') : t('webui.common.following'))
    } else if (props.type === 'like' && post.value) {
      await favourite(post.value.id)
      completed(t('webui.intent.liked'))
    } else if (props.type === 'announce' && post.value) {
      await reblog(post.value.id)
      completed(t('webui.intent.shared'))
    } else if (props.type === 'create' && post.value) {
      await postReply(post.value.id, { status: draft.value.trim(), visibility: replyVisibility.value })
      completed(t('webui.intent.reply_posted'))
    }
  } catch (failure) {
    error.value = getErrorMessage(failure, t('webui.intent.action_failed'))
  } finally {
    busy.value = false
  }
}

const alreadyTitle = computed(() =>
  props.type === 'follow'
    ? relationship.data.value?.requested && !relationship.data.value?.following
      ? t('webui.intent.already_requested')
      : t('webui.intent.already_following')
    : props.type === 'announce'
      ? t('webui.intent.already_shared')
      : t('webui.intent.already_liked'),
)

const back = computed(() => {
  const target = outcome.value === 'done' ? onSuccess.value : outcome.value === 'cancelled' ? onCancel.value : null
  return target && 'url' in target ? target : null
})
const closing = computed(() => {
  const target = outcome.value === 'done' ? onSuccess.value : outcome.value === 'cancelled' ? onCancel.value : null
  return !!target && 'close' in target
})
const stay = computed(() => {
  if (post.value) {
    return { name: 'post', params: { username: post.value.account.acct, id: post.value.id } }
  }
  if (person.value) {
    return { name: 'profile', params: { username: person.value.acct } }
  }
  return { name: 'home' }
})

const big = 'inline-flex h-[52px] w-full items-center justify-center gap-2 rounded-full px-6 text-[16px] font-semibold'
</script>

<template>
  <AuthCard>
    <div
      v-if="loading"
      class="flex animate-pulse flex-col gap-4 motion-reduce:animate-none"
      aria-hidden="true"
      data-intent-loading
    >
      <span class="h-4 w-32 rounded-full bg-tile" />
      <span class="h-7 w-48 rounded-full bg-tile" />
      <span class="h-56 w-full rounded-2xl bg-tile" />
      <span class="h-[52px] w-full rounded-full bg-tile" />
    </div>

    <div v-else-if="failed" class="flex flex-col items-center gap-2 text-center" data-intent-missing>
      <h1 class="font-display text-title">{{ t('webui.intent.unavailable_title') }}</h1>
      <p class="text-[15px] text-mute">
        {{ type === 'follow' ? t('webui.intent.unavailable_account') : t('webui.intent.unavailable_post') }}
      </p>
      <RouterLink to="/" :class="[big, 'mt-5 bg-tile']">
        {{ t('webui.intent.go_to', { name: appConfig.name }) }}
      </RouterLink>
    </div>

    <div v-else-if="outcome" class="flex flex-col gap-4" data-intent-outcome>
      <div class="flex flex-col items-center gap-2.5 py-2 text-center">
        <span
          class="flex size-16 items-center justify-center rounded-full"
          :class="outcome === 'done' ? 'bg-accent/10 text-accent' : 'bg-tile text-mute'"
        >
          <AppIcon :name="outcome === 'done' ? verbIcon : 'close'" :size="30" />
        </span>
        <h1 class="font-display text-title-sm">
          {{ outcome === 'done' ? doneTitle : t('webui.intent.nothing_changed') }}
        </h1>
        <p class="text-[15px] text-mute">
          <template v-if="type === 'follow'">@{{ person ? fullHandle(person) : '' }}</template>
          <template v-else>
            {{
              noun === 'comment'
                ? t('webui.intent.comment_on_server', { who, server })
                : t('webui.intent.post_on_server', { who, server })
            }}
          </template>
        </p>
      </div>

      <template v-if="back">
        <div class="flex flex-col gap-2.5 rounded-2xl bg-tile p-4" data-intent-leaving>
          <p class="text-[15px] font-semibold">{{ t('webui.intent.leaving', { name: appConfig.name }) }}</p>
          <p class="text-small text-mute">{{ t('webui.intent.asked_back', { host: back.host }) }}</p>
          <code class="rounded-lg bg-bg px-2.5 py-2 text-caption break-all">{{ back.url }}</code>
        </div>
        <a :href="back.url" rel="noopener noreferrer" :class="[big, 'bg-ink text-bg']">
          {{ t('webui.intent.go_back', { host: back.host }) }}
          <AppIcon name="open-outline" :size="17" />
        </a>
        <RouterLink :to="stay" :class="[big, 'bg-tile']">
          {{ t('webui.intent.stay_on', { name: appConfig.name }) }}
        </RouterLink>
      </template>

      <template v-else>
        <p v-if="closing && closeFailed" class="text-center text-[15px] text-mute" data-intent-close-hint>
          {{ t('webui.intent.close_tab') }}
        </p>
        <RouterLink :to="stay" :class="[big, 'bg-ink text-bg']">
          {{
            post
              ? noun === 'comment'
                ? t('webui.intent.view_comment')
                : t('webui.intent.view_post')
              : person
                ? t('webui.common.view_profile')
                : t('webui.intent.go_to', { name: appConfig.name })
          }}
        </RouterLink>
      </template>
    </div>

    <div v-else class="flex flex-col gap-4" data-intent-confirm>
      <p class="flex items-center gap-1.5 text-small text-mute">
        <AppIcon name="globe-outline" :size="14" />
        {{
          type === 'follow'
            ? t('webui.intent.profile_on', { server })
            : noun === 'comment'
              ? t('webui.intent.comment_from', { server })
              : t('webui.intent.post_from', { server })
        }}
      </p>
      <h1 class="font-display text-title-sm wrap-anywhere">{{ already ? alreadyTitle : heading }}</h1>

      <div v-if="person" class="flex flex-col items-center gap-2 rounded-2xl border border-line p-5 text-center">
        <Avatar :src="person.avatar" :name="person.username" :size="72" />
        <p class="font-semibold wrap-anywhere">
          <EmojiText :text="person.display_name || person.username" :emojis="person.emojis" />
        </p>
        <p class="text-small wrap-anywhere text-mute">@{{ fullHandle(person) }}</p>
        <p class="text-small">
          <strong class="font-semibold">{{ formatCount(person.followers_count) }}</strong>
          {{ t('webui.intent.followers_label', person.followers_count) }}
        </p>
      </div>

      <div v-else-if="post" class="overflow-hidden rounded-2xl border border-line" data-intent-preview>
        <div class="flex items-center gap-2.5 p-3">
          <Avatar :src="post.account.avatar" :name="post.account.username" :size="32" />
          <div class="flex min-w-0 flex-col leading-[1.3]">
            <span class="truncate text-[15px] font-semibold">
              <EmojiText :text="post.account.display_name || post.account.username" :emojis="post.account.emojis" />
            </span>
            <span class="truncate text-caption text-mute">@{{ fullHandle(post.account) }}</span>
          </div>
        </div>
        <img v-if="thumb" :src="thumb" alt="" class="aspect-[4/3] w-full bg-tile object-cover" />
        <p v-if="text" class="line-clamp-4 p-3 text-small leading-[1.45] wrap-anywhere">{{ text }}</p>
      </div>

      <template v-if="type === 'create' && !blocked">
        <div class="flex flex-col gap-1.5">
          <label for="intent-reply" class="text-small font-semibold text-mute">
            {{ t('webui.intent.your_reply') }}
          </label>
          <textarea
            id="intent-reply"
            v-model="draft"
            rows="4"
            :class="[textareaClass, remaining < 0 ? 'border-like' : '']"
            data-intent-draft
          />
          <p class="flex justify-between gap-3 text-caption text-mute">
            <span>
              {{
                audience === 'followers'
                  ? t('webui.intent.visible_followers')
                  : audience === 'unlisted'
                    ? t('webui.intent.visible_unlisted')
                    : t('webui.intent.visible_everyone')
              }}
            </span>
            <span :class="remaining < 0 ? 'text-like' : ''">{{ remaining }}</span>
          </p>
        </div>
      </template>

      <p v-if="blocked" role="alert" class="rounded-2xl bg-tile px-4 py-3 text-[15px]" data-intent-blocked>
        {{ blocked }}
      </p>
      <p v-if="error" role="alert" class="flex items-start gap-1.5 text-small text-like">
        <AppIcon name="alert-circle-outline" :size="16" class="mt-px shrink-0" />
        {{ error }}
      </p>

      <div v-if="already" class="flex flex-col gap-3">
        <button type="button" :class="[big, 'bg-ink text-bg']" data-intent-continue @click="completed(alreadyTitle)">
          {{ t('webui.common.continue') }}
        </button>
      </div>
      <div v-else class="flex gap-3">
        <button
          type="button"
          :class="[big, 'flex-1 bg-tile']"
          :disabled="busy"
          data-intent-cancel
          @click="finish('cancelled')"
        >
          {{ t('webui.common.cancel') }}
        </button>
        <button
          v-if="!blocked"
          type="button"
          :class="[big, 'flex-1 bg-ink text-bg disabled:opacity-40']"
          :disabled="!canSubmit"
          data-intent-submit
          @click="confirm"
        >
          <span
            v-if="busy"
            class="size-4 animate-spin rounded-full border-2 border-bg/40 border-t-bg"
            aria-hidden="true"
          />
          <AppIcon v-else :name="verbIcon" :size="18" />
          {{ verb }}
        </button>
      </div>

      <p class="flex items-start gap-2 text-caption leading-[1.45] text-mute">
        <AppIcon name="shield-checkmark-outline" :size="14" class="mt-0.5 shrink-0" />
        <span>
          {{ t('webui.intent.tap_notice', { action: already ? t('webui.common.continue') : verb }) }}
          <template v-if="user">{{ t('webui.intent.logged_in_as_sentence', { username: user.username }) }}</template>
        </span>
      </p>
    </div>
  </AuthCard>
</template>
