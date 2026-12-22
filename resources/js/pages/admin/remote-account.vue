<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import FormField from '@/components/FormField.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import SensitiveProfileModal from '@/components/admin/SensitiveProfileModal.vue'
import { useAdminSession } from '@/composables/useAdmin'
import {
  useCreateModeratedProfile,
  useDeleteModeratedProfile,
  useUpdateModeratedProfile,
} from '@/composables/useAdminFederation'
import { useRemoteAccount, useRemoteAccountAction } from '@/composables/useAdminTools'
import { getErrorMessage } from '@/lib/http'
import type { ModeratedProfile, RemoteAccountAction } from '@/types/admin'
import { compactNumber, reasonLabel } from '@/utils/admin'
import { primaryButton, secondaryButton, textareaClass, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'
import { sensitiveLabelText } from '@/utils/sensitiveProfile'
const { t } = useI18n()

type Rule = 'sensitive' | 'unlisted'

const route = useRoute()
const router = useRouter()
const { can } = useAdminSession()

const id = computed(() => String(route.params.id))
const account = useRemoteAccount(id)
const act = useRemoteAccountAction()
const createRule = useCreateModeratedProfile()
const updateRule = useUpdateModeratedProfile()
const deleteRule = useDeleteModeratedProfile()

const notice = ref('')
const confirming = ref<'remove' | 'block' | 'feed_hide' | null>(null)
const reason = ref('')
const confirmError = ref('')
const ruleError = ref('')
const labeling = ref(false)
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const data = computed(() => account.data.value ?? null)
const rulePending = computed(
  () => createRule.isPending.value || updateRule.isPending.value || deleteRule.isPending.value,
)

const chips = computed(() => {
  const d = data.value
  if (!d) {
    return []
  }
  const out: string[] = []
  if (d.sensitive_profile) {
    out.push(t('webui.admin.remote_account.sensitive_profile'))
  } else if (d.rule?.sensitive) {
    out.push(t('webui.admin.remote_account.chip_posts_sensitive'))
  }
  if (d.rule?.unlisted) {
    out.push(t('webui.admin.remote_account.chip_unlisted'))
  }
  if (d.feed_hidden) {
    out.push(t('webui.admin.remote_account.chip_filtered'))
  }
  if (d.server.blocked) {
    out.push(t('webui.admin.remote_account.chip_server_blocked'))
  } else if (d.server.limited) {
    out.push(t('webui.admin.remote_account.chip_server_limited'))
  }
  if (d.moved_to) {
    out.push(t('webui.admin.remote_account.chip_moved', { name: d.moved_to }))
  }
  return out
})

const activity = computed(() => {
  const d = data.value
  if (!d) {
    return []
  }
  return [
    { label: t('webui.admin.remote_account.activity_posts'), value: d.posts },
    { label: t('webui.common.followers'), value: d.followers },
    { label: t('webui.admin.remote_account.activity_local_followers'), value: d.local.followers },
    { label: t('webui.admin.remote_account.activity_follows_locals'), value: d.local.following },
  ]
})

const facts = computed(() => {
  const d = data.value
  if (!d) {
    return []
  }
  return [
    {
      k: t('webui.common.server'),
      v: d.server.software ? `${d.server.domain} (${d.server.software})` : d.server.domain,
    },
    { k: t('webui.admin.remote_account.fact_first_seen'), v: timeAgo(d.first_seen_at) },
    {
      k: t('webui.admin.remote_account.fact_last_post'),
      v: d.last_post_at ? timeAgo(d.last_post_at) : t('webui.common.never'),
    },
    {
      k: t('webui.admin.remote_account.fact_last_refreshed'),
      v: d.last_fetched_at ? timeAgo(d.last_fetched_at) : t('webui.common.never'),
    },
    ...(d.website ? [{ k: t('webui.common.website'), v: d.website }] : []),
  ]
})

const confirmCopy = computed(() => {
  const d = data.value
  if (!d || !confirming.value) {
    return null
  }
  const who = `@${d.acct}`
  if (confirming.value === 'remove') {
    return {
      title: t('webui.admin.remote_account.remove_title'),
      body: t('webui.admin.remote_account.remove_body', { who }),
      confirm: t('webui.common.remove'),
    }
  }
  if (confirming.value === 'block') {
    return {
      title: t('webui.admin.remote_account.block_title'),
      body: t('webui.admin.remote_account.block_body', { who }),
      confirm: t('webui.common.block'),
    }
  }
  return {
    title: t('webui.admin.remote_account.filter_title'),
    body: t('webui.admin.remote_account.filter_body', { who }),
    confirm: t('webui.admin.remote_account.filter_quietly'),
  }
})

function showNotice(text: string) {
  notice.value = text
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function open(kind: 'remove' | 'block' | 'feed_hide') {
  reason.value = ''
  confirmError.value = ''
  confirming.value = kind
}

function run(action: RemoteAccountAction, text?: string | null) {
  const d = data.value
  if (!d || act.isPending.value) {
    return
  }
  confirmError.value = ''
  act.mutate(
    { id: d.id, action, reason: text ?? null },
    {
      onSuccess: () => {
        confirming.value = null
        if (action === 'remove') {
          router.replace({ name: 'adminUsers', query: { scope: 'remote' } })
          return
        }
        showNotice(
          action === 'refresh'
            ? t('webui.admin.remote_account.notice_refreshed')
            : action === 'feed_hide'
              ? t('webui.admin.remote_account.notice_filtered', { who: `@${d.acct}` })
              : t('webui.admin.remote_account.notice_unfiltered', { who: `@${d.acct}` }),
        )
      },
      onError: (failure) => {
        const message = getErrorMessage(failure, t('webui.admin.remote_account.action_failed'))
        if (confirming.value) {
          confirmError.value = message
        } else {
          showNotice(message)
        }
      },
    },
  )
}

function ruleRecord(): ModeratedProfile | null {
  const d = data.value
  if (!d?.rule) {
    return null
  }
  return {
    id: d.rule.id,
    url: d.url,
    domain: d.domain,
    acct: d.acct,
    name: d.display_name,
    emojis: d.emojis,
    avatar: d.avatar,
    profile_id: d.id,
    removed: false,
    note: d.rule.note,
    blocked: d.rule.blocked,
    sensitive: d.rule.sensitive,
    unlisted: d.rule.unlisted,
    created_at: null,
  }
}

const labeled = computed(() => !!data.value?.sensitive_profile)
const labelSummary = computed(() => sensitiveLabelText(data.value?.sensitive_profile).join(', '))

function labelSaved(message: string) {
  labeling.value = false
  showNotice(message)
}

function afterRule(message: string) {
  ruleError.value = ''
  void account.refetch()
  showNotice(message)
}

function toggleRule(key: Rule, value: boolean) {
  const d = data.value
  if (!d || rulePending.value) {
    return
  }
  ruleError.value = ''
  const next = { sensitive: d.rule?.sensitive ?? false, unlisted: d.rule?.unlisted ?? false, [key]: value }
  const notice = (on: boolean) =>
    t(
      key === 'sensitive'
        ? on
          ? 'webui.admin.remote_account.notice_sensitive_on'
          : 'webui.admin.remote_account.notice_sensitive_off'
        : on
          ? 'webui.admin.remote_account.notice_unlisted_on'
          : 'webui.admin.remote_account.notice_unlisted_off',
    )
  const fail = (failure: unknown) =>
    (ruleError.value = getErrorMessage(failure, t('webui.admin.remote_account.rule_failed')))
  const existing = ruleRecord()

  if (!existing) {
    if (!d.url) {
      ruleError.value = t('webui.admin.remote_account.rule_no_url')
      return
    }
    createRule.mutate(
      { account: d.url, blocked: false, sensitive: next.sensitive, unlisted: next.unlisted, note: null },
      { onSuccess: () => afterRule(notice(true)), onError: fail },
    )
    return
  }

  if (!next.sensitive && !next.unlisted && !existing.blocked && !d.sensitive_profile) {
    deleteRule.mutate(existing, { onSuccess: () => afterRule(notice(false)), onError: fail })
    return
  }

  updateRule.mutate(
    { id: existing.id, input: { [key]: value } },
    { onSuccess: () => afterRule(notice(value)), onError: fail },
  )
}

function confirmBlock() {
  const d = data.value
  if (!d || rulePending.value) {
    return
  }
  confirmError.value = ''
  const note = reason.value.trim() || null
  const done = () => {
    confirming.value = null
    router.replace({ name: 'adminUsers', query: { scope: 'remote' } })
  }
  const fail = (failure: unknown) =>
    (confirmError.value = getErrorMessage(failure, t('webui.admin.remote_account.block_failed')))
  const existing = ruleRecord()
  if (existing) {
    updateRule.mutate({ id: existing.id, input: { blocked: true, note } }, { onSuccess: done, onError: fail })
  } else if (d.url) {
    createRule.mutate(
      { account: d.url, blocked: true, sensitive: false, unlisted: false, note },
      { onSuccess: done, onError: fail },
    )
  }
}

function confirm() {
  if (confirming.value === 'block') {
    confirmBlock()
  } else if (confirming.value) {
    run(confirming.value, reason.value.trim() || null)
  }
}

onBeforeUnmount(() => clearTimeout(noticeTimer))
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <RouterLink
      :to="{ name: 'adminUsers', query: { scope: 'remote' } }"
      class="inline-flex items-center gap-1.5 self-start text-body font-semibold text-accent"
    >
      <AppIcon name="chevron-back" :size="16" />
      {{ t('webui.admin.remote_account.back') }}
    </RouterLink>

    <div v-if="account.isError.value" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.remote_account.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(account.error.value) }}</p>
      <button type="button" :class="textButton" @click="account.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <template v-else-if="data">
      <div class="flex flex-wrap items-center gap-x-7 gap-y-5">
        <Avatar :src="data.avatar" :name="data.acct" :size="104" />
        <div class="flex min-w-[min(100%,360px)] flex-1 flex-col gap-2">
          <h1
            class="font-display text-[40px] leading-none font-extrabold tracking-[-0.05em] break-words sm:text-[56px]"
          >
            <EmojiText v-if="data.display_name" :text="data.display_name" :emojis="data.emojis" />
            <template v-else>{{ data.acct }}</template>
          </h1>
          <p class="text-body-lg break-all text-ink-soft">@{{ data.acct }}</p>
          <div v-if="chips.length" class="flex flex-wrap gap-1.5">
            <span
              v-for="chip in chips"
              :key="chip"
              class="inline-flex h-7 items-center rounded-full bg-tile px-3 text-small font-semibold"
            >
              {{ chip }}
            </span>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <a v-if="data.url" :href="data.url" target="_blank" rel="noopener noreferrer" :class="secondaryButton">
            {{ t('webui.admin.remote_account.view_on', { domain: data.domain }) }}
          </a>
          <button
            v-if="data.can.refresh"
            type="button"
            :class="secondaryButton"
            :disabled="act.isPending.value"
            @click="run('refresh')"
          >
            {{
              act.isPending.value && act.variables.value?.action === 'refresh'
                ? t('webui.admin.remote_account.refreshing')
                : t('webui.admin.remote_account.refresh')
            }}
          </button>
          <template v-if="data.can.act">
            <button
              v-if="data.feed_hidden"
              type="button"
              :class="secondaryButton"
              :disabled="act.isPending.value"
              @click="run('feed_show')"
            >
              {{ t('webui.admin.remote_account.stop_filtering') }}
            </button>
            <button v-else type="button" :class="secondaryButton" @click="open('feed_hide')">
              {{ t('webui.admin.remote_account.filter_quietly') }}
            </button>
            <button type="button" :class="primaryButton" @click="open('remove')">
              {{ t('webui.admin.remote_account.remove_title') }}
            </button>
          </template>
        </div>
      </div>

      <p
        v-if="notice"
        role="status"
        class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
      >
        {{ notice }}
      </p>

      <div class="grid grid-flow-dense grid-cols-1 gap-3.5 md:grid-cols-2 xl:grid-cols-4">
        <section
          :aria-label="t('webui.admin.remote_account.activity_label')"
          class="grid grid-cols-2 gap-3 rounded-[32px] bg-tile p-6 sm:grid-cols-4 md:col-span-2"
        >
          <div v-for="stat in activity" :key="stat.label" class="flex flex-col gap-1.5">
            <span class="text-label text-mute">{{ stat.label }}</span>
            <span class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
              {{ compactNumber(stat.value) }}
            </span>
          </div>
        </section>

        <section
          aria-labelledby="ra-about"
          class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-6 md:col-span-2 xl:row-span-2"
        >
          <h2 id="ra-about" class="mb-2 text-title">{{ t('webui.common.about') }}</h2>
          <p v-if="data.bio" class="m-0 mb-2 text-body break-words whitespace-pre-line">
            <EmojiText :text="data.bio" :emojis="data.emojis" />
          </p>
          <dl class="m-0">
            <div
              v-for="fact in facts"
              :key="fact.k"
              class="flex justify-between gap-4 border-t border-line py-3 text-body"
            >
              <dt class="text-mute">{{ fact.k }}</dt>
              <dd class="m-0 text-right font-semibold break-all">{{ fact.v }}</dd>
            </div>
          </dl>
          <RouterLink
            v-if="can('servers')"
            :to="{ name: 'adminServer', params: { domain: data.domain } }"
            :class="textButton"
            class="self-start"
          >
            {{ t('webui.admin.remote_account.open_domain', { domain: data.domain }) }}
          </RouterLink>
        </section>

        <section
          aria-labelledby="ra-posts"
          class="flex flex-col gap-3.5 rounded-[32px] bg-tile p-6 md:col-span-2 xl:row-span-2"
        >
          <div class="flex items-baseline justify-between gap-3">
            <h2 id="ra-posts" class="text-title">{{ t('webui.admin.remote_account.posts_title') }}</h2>
            <RouterLink :to="{ name: 'adminRemoteAccountContent', params: { id } }" :class="textButton">
              {{ t('webui.common.see_all') }}
            </RouterLink>
          </div>
          <div v-if="data.posts_preview.length" class="grid grid-cols-3 gap-1.5">
            <a
              v-for="post in data.posts_preview"
              :key="post.id"
              :href="post.url ?? undefined"
              target="_blank"
              rel="noopener noreferrer"
              :aria-label="post.text || t('webui.admin.remote_account.post_fallback')"
              class="relative flex aspect-square items-end overflow-hidden rounded-[12px] bg-surface p-2"
            >
              <img
                v-if="post.image"
                :src="post.image"
                alt=""
                loading="lazy"
                class="absolute inset-0 size-full object-cover"
                :class="post.sensitive ? 'blur-md' : ''"
              />
              <span v-else class="line-clamp-4 text-caption text-ink-soft">
                <EmojiText :text="post.text" :emojis="post.emojis" />
              </span>
            </a>
          </div>
          <p v-else class="text-body text-mute">{{ t('webui.admin.remote_account.posts_empty') }}</p>
        </section>

        <section aria-labelledby="ra-rules" class="flex flex-col gap-2 rounded-[32px] bg-tile p-6 md:col-span-2">
          <h2 id="ra-rules" class="text-title">{{ t('webui.admin.remote_account.rules_title') }}</h2>
          <p class="m-0 text-small text-mute">
            {{ t('webui.admin.remote_account.rules_intro') }}
          </p>
          <div class="flex flex-col rounded-[20px] bg-surface px-4 py-1">
            <div class="flex items-center gap-4 py-3" data-remote-sensitive>
              <span class="flex min-w-0 flex-1 flex-col">
                <span class="text-body font-semibold">{{ t('webui.admin.remote_account.sensitive_profile') }}</span>
                <span class="text-small text-mute">
                  {{ labeled ? labelSummary : t('webui.admin.remote_account.sensitive_hint') }}
                </span>
              </span>
              <button v-if="data.can.act" type="button" :class="textButton" @click="labeling = true">
                {{ labeled ? t('webui.common.edit') : t('webui.admin.remote_account.mark_sensitive') }}
              </button>
            </div>
            <div class="border-t border-line">
              <SwitchRow
                :label="t('webui.admin.remote_account.rule_sensitive')"
                :hint="
                  labeled
                    ? t('webui.admin.remote_account.rule_sensitive_forced')
                    : t('webui.admin.remote_account.rule_sensitive_hint')
                "
                :model-value="labeled || (data.rule?.sensitive ?? false)"
                :disabled="!data.can.rules || rulePending || labeled"
                @update:model-value="toggleRule('sensitive', $event)"
              />
            </div>
            <div class="border-t border-line">
              <SwitchRow
                :label="t('webui.admin.remote_account.rule_unlisted')"
                :hint="t('webui.admin.remote_account.rule_unlisted_hint')"
                :model-value="data.rule?.unlisted ?? false"
                :disabled="!data.can.rules || rulePending"
                @update:model-value="toggleRule('unlisted', $event)"
              />
            </div>
          </div>
          <p v-if="data.rule?.note" class="m-0 text-small text-ink-soft">
            {{ t('webui.admin.remote_account.rule_note', { note: data.rule.note }) }}
          </p>
          <p v-if="ruleError" class="m-0 text-small text-like" role="alert">{{ ruleError }}</p>
          <div class="flex flex-wrap items-center gap-x-5">
            <button
              v-if="data.can.rules"
              type="button"
              class="inline-flex min-h-touch items-center text-small font-semibold text-like"
              @click="open('block')"
            >
              {{ t('webui.admin.remote_account.block_title') }}
            </button>
            <p v-else class="m-0 text-small text-mute">{{ t('webui.admin.remote_account.rules_staff_only') }}</p>
          </div>
        </section>

        <section aria-labelledby="ra-reports" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-6">
          <div class="mb-2 flex items-baseline justify-between gap-3">
            <h2 id="ra-reports" class="text-title">{{ t('webui.admin.remote_account.reports_title') }}</h2>
            <RouterLink
              v-if="can('reports') && data.reports_list.length"
              :to="{ name: 'adminReports' }"
              :class="textButton"
            >
              {{ t('webui.common.open') }}
            </RouterLink>
          </div>
          <div
            v-for="report in data.reports_list"
            :key="report.id"
            class="grid grid-cols-[1fr_auto] gap-x-3 gap-y-0.5 border-t border-line py-3 text-body"
          >
            <span class="font-semibold">
              {{
                report.open
                  ? reasonLabel(report.reason)
                  : t('webui.admin.remote_account.report_closed', { reason: reasonLabel(report.reason) })
              }}
            </span>
            <span class="text-mute">{{ timeAgo(report.created_at) }}</span>
            <span class="col-span-2 text-ink-soft">
              {{
                t(
                  report.object === 'account'
                    ? 'webui.admin.remote_account.report_on_account'
                    : report.object === 'post'
                      ? 'webui.admin.remote_account.report_on_post'
                      : report.object === 'story'
                        ? 'webui.admin.remote_account.report_on_story'
                        : 'webui.admin.remote_account.report_on_other',
                  {
                    who: report.reporter ? `@${report.reporter}` : t('webui.admin.remote_account.reporter_fallback'),
                  },
                )
              }}
            </span>
          </div>
          <p v-if="!data.reports_list.length" class="border-t border-line pt-3 text-body text-mute">
            {{ t('webui.admin.remote_account.reports_empty') }}
          </p>
        </section>

        <section aria-labelledby="ra-history" class="flex flex-col gap-1 rounded-[32px] bg-tile p-6">
          <h2 id="ra-history" class="mb-2 text-title">{{ t('webui.admin.remote_account.history_title') }}</h2>
          <ol class="m-0 list-none p-0">
            <li
              v-for="(event, index) in data.history"
              :key="index"
              class="grid grid-cols-[8px_1fr] gap-3 border-t border-line py-2.5 text-body"
            >
              <span class="mt-[7px] size-2 rounded-full" :class="event.type === 'staff' ? 'bg-accent' : 'bg-faint'" />
              <span class="flex flex-col">
                <span class="font-semibold">{{ event.text }}</span>
                <span class="text-small text-mute">
                  {{
                    event.actor
                      ? t('webui.admin.remote_account.history_by', { time: timeAgo(event.at), actor: event.actor })
                      : timeAgo(event.at)
                  }}
                </span>
              </span>
            </li>
          </ol>
        </section>
      </div>

      <p class="text-small text-mute">
        {{
          t(
            'webui.admin.remote_account.follow_summary',
            { count: formatCount(data.followers), following: formatCount(data.following) },
            data.followers,
          )
        }}
      </p>
    </template>

    <div v-else class="flex flex-col gap-4" aria-busy="true">
      <div class="h-[104px] w-[420px] max-w-full rounded-[32px] bg-tile" />
      <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
        <div v-for="n in 4" :key="n" class="h-[220px] rounded-[32px] bg-tile" />
      </div>
    </div>

    <SensitiveProfileModal
      v-if="labeling && data"
      :target="{ kind: 'remote', id: data.id, acct: data.acct, labels: data.sensitive_profile ?? null }"
      @close="labeling = false"
      @saved="labelSaved"
    />
    <ConfirmModal
      v-if="confirming && confirmCopy"
      :title="confirmCopy.title"
      :body="confirmCopy.body"
      :confirm-label="confirmCopy.confirm"
      :pending-label="t('webui.admin.remote_account.working')"
      tone="danger"
      :pending="act.isPending.value || rulePending"
      :error="confirmError"
      @confirm="confirm"
      @close="confirming = null"
    >
      <FormField :label="t('webui.admin.remote_account.note_label')" for="ra-note">
        <textarea id="ra-note" v-model="reason" rows="2" maxlength="500" :class="textareaClass" />
      </FormField>
    </ConfirmModal>
  </div>
</template>
