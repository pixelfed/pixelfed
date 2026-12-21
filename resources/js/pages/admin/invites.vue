<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute } from 'vue-router'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import FormField from '@/components/FormField.vue'
import { useCreateInvite, useExpireInvite, useInvites } from '@/composables/useAdminTools'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { AdminInvite } from '@/types/admin'
import { inputClass, primaryButton, secondaryButton, selectClass, textareaClass, textButton } from '@/utils/form'
import { formatCount, formatDate, timeAgo } from '@/utils/format'
const { t } = useI18n()

const USES = computed(() => [
  { value: 1, label: t('webui.admin.invites.uses_once') },
  { value: 5, label: t('webui.admin.invites.uses_times', { count: 5 }) },
  { value: 10, label: t('webui.admin.invites.uses_times', { count: 10 }) },
  { value: 25, label: t('webui.admin.invites.uses_times', { count: 25 }) },
  { value: 100, label: t('webui.admin.invites.uses_times', { count: 100 }) },
  { value: 0, label: t('webui.admin.invites.uses_unlimited') },
])

const EXPIRY = computed(() => [
  { value: 1, label: t('webui.admin.invites.expiry_day') },
  { value: 7, label: t('webui.admin.invites.expiry_week') },
  { value: 30, label: t('webui.admin.invites.expiry_days', { count: 30 }) },
  { value: 90, label: t('webui.admin.invites.expiry_days', { count: 90 }) },
  { value: 0, label: t('webui.common.never') },
])

const route = useRoute()
const page = ref(1)
const show = ref<'active' | 'all'>('active')
const list = useInvites(page, show)
const create = useCreateInvite()
const expire = useExpireInvite()

const name = ref('')
const maxUses = ref(1)
const expiresIn = ref(7)
const skipVerification = ref(false)
const message = ref('')
const email = ref('')
const formError = ref('')
const fieldErrors = ref<Record<string, string>>({})
const created = ref<AdminInvite | null>(null)
const notice = ref('')
const expiring = ref<AdminInvite | null>(null)
const nameInput = ref<HTMLInputElement | null>(null)
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const data = computed(() => list.data.value)
const rows = computed(() => data.value?.data ?? [])
const enabled = computed(() => data.value?.enabled ?? true)

function showNotice(text: string) {
  notice.value = text
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function submit() {
  if (!name.value.trim() || create.isPending.value) {
    return
  }
  formError.value = ''
  fieldErrors.value = {}
  create.mutate(
    {
      name: name.value.trim(),
      message: message.value.trim() || null,
      max_uses: maxUses.value,
      expires_in: expiresIn.value,
      skip_email_verification: skipVerification.value,
      email: email.value.trim() || null,
    },
    {
      onSuccess: (invite) => {
        created.value = invite
        name.value = ''
        message.value = ''
        email.value = ''
        page.value = 1
        show.value = 'active'
      },
      onError: (failure) => {
        const errors = getValidationErrors(failure)
        fieldErrors.value = Object.fromEntries(Object.entries(errors).map(([key, value]) => [key, value[0] ?? '']))
        formError.value = Object.keys(fieldErrors.value).length
          ? ''
          : getErrorMessage(failure, t('webui.admin.invites.create_failed'))
      },
    },
  )
}

async function copy(invite: AdminInvite) {
  try {
    await navigator.clipboard.writeText(invite.url)
    showNotice(t('webui.admin.invites.notice_copied', { name: invite.name }))
  } catch {
    showNotice(t('webui.admin.invites.copy_blocked'))
  }
}

function confirmExpire() {
  const invite = expiring.value
  if (!invite) {
    return
  }
  expire.mutate(invite.id, {
    onSuccess: () => {
      expiring.value = null
      if (created.value?.id === invite.id) {
        created.value = null
      }
      showNotice(t('webui.admin.invites.notice_off', { name: invite.name }))
    },
    onError: (failure) => {
      expiring.value = null
      showNotice(getErrorMessage(failure, t('webui.admin.invites.turn_off_failed')))
    },
  })
}

function usesLabel(invite: AdminInvite): string {
  return invite.max_uses
    ? t('webui.admin.invites.uses_of', { used: formatCount(invite.uses), max: formatCount(invite.max_uses) })
    : t('webui.admin.invites.uses_used', { used: formatCount(invite.uses) })
}

function expiryLabel(invite: AdminInvite): string {
  if (!invite.expires_at) {
    return t('webui.admin.invites.expires_never')
  }
  const at = new Date(invite.expires_at).getTime()
  return at < Date.now()
    ? t('webui.admin.invites.expired_ago', { time: timeAgo(invite.expires_at) })
    : t('webui.admin.invites.expires_on', { date: formatDate(invite.expires_at) })
}

if (route.query.new) {
  setTimeout(() => nameInput.value?.focus(), 300)
}

onBeforeUnmount(() => clearTimeout(noticeTimer))
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-col gap-2">
      <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
        {{ t('webui.admin.invites.title') }}
      </h1>
      <p class="text-body-lg text-ink-soft">{{ t('webui.admin.invites.subtitle') }}</p>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="!enabled" class="rounded-[28px] bg-tile p-[22px] sm:p-[26px]" role="alert">
      <p class="m-0 font-semibold">{{ t('webui.admin.invites.off_title') }}</p>
      <p class="m-0 mt-1 text-small text-mute">
        {{ t('webui.admin.invites.off_body') }}
      </p>
    </div>

    <div class="flex flex-wrap items-start gap-5">
      <form
        aria-labelledby="inv-new"
        class="flex min-w-0 flex-[1_1_360px] flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        @submit.prevent="submit"
      >
        <h2 id="inv-new" class="text-title">{{ t('webui.admin.invites.new_title') }}</h2>
        <FormField :label="t('webui.common.name')" for="inv-name" :error="fieldErrors.name">
          <input
            id="inv-name"
            ref="nameInput"
            v-model="name"
            type="text"
            maxlength="120"
            :placeholder="t('webui.admin.invites.name_placeholder')"
            :class="inputClass"
            class="bg-surface"
          />
        </FormField>
        <div class="grid grid-cols-2 gap-3">
          <FormField :label="t('webui.admin.invites.uses_label')" for="inv-uses">
            <select id="inv-uses" v-model.number="maxUses" :class="selectClass" class="bg-surface">
              <option v-for="option in USES" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
          </FormField>
          <FormField :label="t('webui.admin.invites.expires_label')" for="inv-expiry">
            <select id="inv-expiry" v-model.number="expiresIn" :class="selectClass" class="bg-surface">
              <option v-for="option in EXPIRY" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
          </FormField>
        </div>
        <FormField
          :label="t('webui.admin.invites.message_label')"
          for="inv-message"
          :count="message.length"
          :max="1000"
        >
          <textarea
            id="inv-message"
            v-model="message"
            rows="3"
            maxlength="1000"
            :placeholder="t('webui.admin.invites.message_placeholder')"
            :class="textareaClass"
            class="bg-surface"
          />
        </FormField>
        <FormField :label="t('webui.admin.invites.email_label')" for="inv-email" :error="fieldErrors.email">
          <input
            id="inv-email"
            v-model="email"
            type="email"
            autocomplete="off"
            placeholder="name@example.com"
            :class="inputClass"
            class="bg-surface"
          />
        </FormField>
        <div class="flex flex-col">
          <AdminSwitchRow
            v-model="skipVerification"
            :label="t('webui.admin.invites.skip_label')"
            :hint="t('webui.admin.invites.skip_hint')"
          />
        </div>
        <div class="flex flex-wrap items-center gap-3">
          <span v-if="formError" class="flex-1 text-small text-like" role="alert">{{ formError }}</span>
          <button
            type="submit"
            :class="primaryButton"
            class="ml-auto"
            :disabled="!enabled || !name.trim() || create.isPending.value"
          >
            {{ create.isPending.value ? t('webui.common.creating') : t('webui.admin.invites.create') }}
          </button>
        </div>
        <div v-if="created" class="flex flex-col gap-2 rounded-[18px] bg-ink p-4 text-bg" role="status">
          <span class="text-small font-semibold opacity-75">
            {{
              created.emailed
                ? t('webui.admin.invites.created_emailed', { name: created.name })
                : t('webui.admin.invites.created_ready', { name: created.name })
            }}
          </span>
          <span class="font-mono text-[13px] break-all">{{ created.url }}</span>
          <button
            type="button"
            class="h-9 self-start rounded-full bg-bg px-4 text-caption font-semibold text-ink"
            @click="copy(created)"
          >
            {{ t('webui.common.copy_link') }}
          </button>
        </div>
      </form>

      <section aria-labelledby="inv-list" class="flex min-w-0 flex-[2_1_520px] flex-col gap-3">
        <div class="flex flex-wrap items-center gap-3">
          <h2 id="inv-list" class="flex-1 text-title">{{ t('webui.common.links') }}</h2>
          <div role="group" :aria-label="t('webui.admin.invites.show_label')" class="flex gap-2">
            <button
              v-for="option in ['active', 'all'] as const"
              :key="option"
              type="button"
              :aria-pressed="show === option"
              class="inline-flex h-9 items-center rounded-full px-3.5 text-caption font-semibold"
              :class="show === option ? 'bg-ink text-bg' : 'border border-edge text-ink-soft'"
              @click="((show = option), (page = 1))"
            >
              {{ option === 'active' ? t('webui.admin.invites.show_working') : t('webui.common.all') }}
            </button>
          </div>
        </div>
        <div v-if="list.isPending.value" class="flex flex-col gap-2" aria-busy="true">
          <div v-for="n in 4" :key="n" class="h-[96px] rounded-[20px] bg-tile" />
        </div>
        <p v-else-if="list.isError.value" class="m-0 rounded-[20px] bg-tile p-6 text-body text-mute">
          {{ getErrorMessage(list.error.value) }}
          <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
        </p>
        <p v-else-if="!rows.length" class="m-0 rounded-[20px] bg-tile px-5 py-6 text-body text-mute">
          {{ show === 'active' ? t('webui.admin.invites.empty_active') : t('webui.admin.invites.empty_all') }}
        </p>
        <ul v-else class="m-0 flex list-none flex-col gap-2 p-0" :aria-label="t('webui.admin.invites.list_label')">
          <li
            v-for="invite in rows"
            :key="invite.id"
            class="flex flex-col gap-2 rounded-[20px] bg-tile px-4 py-3.5"
            :class="invite.active ? '' : 'opacity-60'"
          >
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
              <span class="min-w-0 flex-1 truncate font-semibold">{{ invite.name }}</span>
              <span class="text-caption whitespace-nowrap text-mute">
                {{ usesLabel(invite) }} · {{ expiryLabel(invite) }}
                <template v-if="invite.skip_email_verification">
                  · {{ t('webui.admin.invites.no_email_check') }}
                </template>
              </span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <span class="min-w-0 flex-1 truncate font-mono text-[12px] text-ink-soft">{{ invite.url }}</span>
              <button
                v-if="invite.active"
                type="button"
                class="h-9 rounded-full bg-surface px-4 text-caption font-semibold"
                :aria-label="t('webui.admin.invites.copy_for', { name: invite.name })"
                @click="copy(invite)"
              >
                {{ t('webui.common.copy') }}
              </button>
              <button
                v-if="invite.active"
                type="button"
                class="h-9 rounded-full px-3 text-caption font-semibold text-like"
                :aria-label="t('webui.admin.invites.turn_off_name', { name: invite.name })"
                @click="expiring = invite"
              >
                {{ t('webui.common.turn_off') }}
              </button>
            </div>
            <div v-if="invite.used_by.length" class="flex flex-wrap items-center gap-1.5 text-caption text-mute">
              {{ t('webui.admin.invites.used_by') }}
              <template v-for="(person, index) in invite.used_by" :key="`${invite.id}-${index}`">
                <RouterLink
                  v-if="person.user_id"
                  :to="{ name: 'adminUser', params: { id: person.user_id } }"
                  class="font-semibold text-ink-soft"
                >
                  @{{ person.username }}
                </RouterLink>
                <span v-else>@{{ person.username }}</span>
              </template>
            </div>
          </li>
        </ul>
        <div v-if="page > 1 || data?.meta.has_more" class="flex flex-wrap items-center gap-2.5">
          <span class="flex-1 text-small text-mute">
            {{ t('webui.admin.invites.page', { page: formatCount(page) }) }}
          </span>
          <button type="button" :class="secondaryButton" :disabled="page <= 1" @click="page -= 1">
            {{ t('webui.common.previous') }}
          </button>
          <button type="button" :class="secondaryButton" :disabled="!data?.meta.has_more" @click="page += 1">
            {{ t('webui.common.next') }}
          </button>
        </div>
      </section>
    </div>

    <ConfirmModal
      v-if="expiring"
      :title="t('webui.admin.invites.turn_off_name', { name: expiring.name })"
      :body="t('webui.admin.invites.turn_off_body')"
      :confirm-label="t('webui.common.turn_off')"
      :pending-label="t('webui.common.turning_off')"
      tone="danger"
      :pending="expire.isPending.value"
      @confirm="confirmExpire"
      @close="expiring = null"
    />
  </div>
</template>
