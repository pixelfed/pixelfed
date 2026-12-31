<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import FormField from '@/components/FormField.vue'
import { useCreateInvite, useExpireInvite, useInvites } from '@/composables/useAdminTools'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { AdminInvite } from '@/types/admin'
import { inputClass, primaryButton, secondaryButton, selectClass, textareaClass, textButton } from '@/utils/form'
import { formatCount, formatDate, timeAgo } from '@/utils/format'

const USES = [
  { value: 1, label: 'Once' },
  { value: 5, label: '5 times' },
  { value: 10, label: '10 times' },
  { value: 25, label: '25 times' },
  { value: 100, label: '100 times' },
  { value: 0, label: 'No limit' },
]

const EXPIRY = [
  { value: 1, label: 'In a day' },
  { value: 7, label: 'In a week' },
  { value: 30, label: 'In 30 days' },
  { value: 90, label: 'In 90 days' },
  { value: 0, label: 'Never' },
]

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
          : getErrorMessage(failure, 'The invite could not be created.')
      },
    },
  )
}

async function copy(invite: AdminInvite) {
  try {
    await navigator.clipboard.writeText(invite.url)
    showNotice(`Link for ${invite.name} copied.`)
  } catch {
    showNotice('Copying is blocked in this browser. Select the link and copy it.')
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
      showNotice(`${invite.name} no longer works.`)
    },
    onError: (failure) => {
      expiring.value = null
      showNotice(getErrorMessage(failure, 'The invite could not be turned off.'))
    },
  })
}

function usesLabel(invite: AdminInvite): string {
  return invite.max_uses
    ? `${formatCount(invite.uses)} of ${formatCount(invite.max_uses)} used`
    : `${formatCount(invite.uses)} used`
}

function expiryLabel(invite: AdminInvite): string {
  if (!invite.expires_at) {
    return 'Never expires'
  }
  const at = new Date(invite.expires_at).getTime()
  return at < Date.now() ? `Expired ${timeAgo(invite.expires_at)}` : `Expires ${formatDate(invite.expires_at)}`
}

if (route.query.new) {
  setTimeout(() => nameInput.value?.focus(), 300)
}

onBeforeUnmount(() => clearTimeout(noticeTimer))
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-col gap-2">
      <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">Invites</h1>
      <p class="text-body-lg text-ink-soft">Links that let people sign up, even while registration is closed</p>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="!enabled" class="rounded-[28px] bg-tile p-[22px] sm:p-[26px]" role="alert">
      <p class="m-0 font-semibold">Invite links are turned off.</p>
      <p class="m-0 mt-1 text-small text-mute">
        Set PF_ADMIN_INVITES_ENABLED=true in the server's .env to create and use them.
      </p>
    </div>

    <div class="flex flex-wrap items-start gap-5">
      <form
        aria-labelledby="inv-new"
        class="flex min-w-0 flex-[1_1_360px] flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        @submit.prevent="submit"
      >
        <h2 id="inv-new" class="text-title">New invite link</h2>
        <FormField label="Name" for="inv-name" :error="fieldErrors.name">
          <input
            id="inv-name"
            ref="nameInput"
            v-model="name"
            type="text"
            maxlength="120"
            placeholder="Photo club, March meetup"
            :class="inputClass"
            class="bg-surface"
          />
        </FormField>
        <div class="grid grid-cols-2 gap-3">
          <FormField label="Can be used" for="inv-uses">
            <select id="inv-uses" v-model.number="maxUses" :class="selectClass" class="bg-surface">
              <option v-for="option in USES" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
          </FormField>
          <FormField label="Expires" for="inv-expiry">
            <select id="inv-expiry" v-model.number="expiresIn" :class="selectClass" class="bg-surface">
              <option v-for="option in EXPIRY" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
          </FormField>
        </div>
        <FormField label="Welcome message (optional)" for="inv-message" :count="message.length" :max="1000">
          <textarea
            id="inv-message"
            v-model="message"
            rows="3"
            maxlength="1000"
            placeholder="Shown on the signup page"
            :class="textareaClass"
            class="bg-surface"
          />
        </FormField>
        <FormField label="Email the link to (optional)" for="inv-email" :error="fieldErrors.email">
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
            label="Skip email verification"
            hint="People who sign up with this link don't have to confirm their email"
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
            {{ create.isPending.value ? 'Creating' : 'Create link' }}
          </button>
        </div>
        <div v-if="created" class="flex flex-col gap-2 rounded-[18px] bg-ink p-4 text-bg" role="status">
          <span class="text-small font-semibold opacity-75">
            {{ created.name }} is ready{{ created.emailed ? ' and on its way by email' : '' }}
          </span>
          <span class="font-mono text-[13px] break-all">{{ created.url }}</span>
          <button
            type="button"
            class="h-9 self-start rounded-full bg-bg px-4 text-caption font-semibold text-ink"
            @click="copy(created)"
          >
            Copy link
          </button>
        </div>
      </form>

      <section aria-labelledby="inv-list" class="flex min-w-0 flex-[2_1_520px] flex-col gap-3">
        <div class="flex flex-wrap items-center gap-3">
          <h2 id="inv-list" class="flex-1 text-title">Links</h2>
          <div role="group" aria-label="Show invites" class="flex gap-2">
            <button
              v-for="option in ['active', 'all'] as const"
              :key="option"
              type="button"
              :aria-pressed="show === option"
              class="inline-flex h-9 items-center rounded-full px-3.5 text-caption font-semibold"
              :class="show === option ? 'bg-primary text-on-primary' : 'border border-edge text-ink-soft'"
              @click="((show = option), (page = 1))"
            >
              {{ option === 'active' ? 'Working' : 'All' }}
            </button>
          </div>
        </div>
        <div v-if="list.isPending.value" class="flex flex-col gap-2" aria-busy="true">
          <div v-for="n in 4" :key="n" class="h-[96px] rounded-[20px] bg-tile" />
        </div>
        <p v-else-if="list.isError.value" class="m-0 rounded-[20px] bg-tile p-6 text-body text-mute">
          {{ getErrorMessage(list.error.value) }}
          <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
        </p>
        <p v-else-if="!rows.length" class="m-0 rounded-[20px] bg-tile px-5 py-6 text-body text-mute">
          {{ show === 'active' ? 'No invite links are working right now.' : 'No invite links yet.' }}
        </p>
        <ul v-else class="m-0 flex list-none flex-col gap-2 p-0" aria-label="Invite links">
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
                <template v-if="invite.skip_email_verification">· No email check</template>
              </span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <span class="min-w-0 flex-1 truncate font-mono text-[12px] text-ink-soft">{{ invite.url }}</span>
              <button
                v-if="invite.active"
                type="button"
                class="h-9 rounded-full bg-surface px-4 text-caption font-semibold"
                :aria-label="`Copy link for ${invite.name}`"
                @click="copy(invite)"
              >
                Copy
              </button>
              <button
                v-if="invite.active"
                type="button"
                class="h-9 rounded-full px-3 text-caption font-semibold text-like"
                :aria-label="`Turn off ${invite.name}`"
                @click="expiring = invite"
              >
                Turn off
              </button>
            </div>
            <div v-if="invite.used_by.length" class="flex flex-wrap items-center gap-1.5 text-caption text-mute">
              Used by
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
          <span class="flex-1 text-small text-mute">Page {{ formatCount(page) }}</span>
          <button type="button" :class="secondaryButton" :disabled="page <= 1" @click="page -= 1">Previous</button>
          <button type="button" :class="secondaryButton" :disabled="!data?.meta.has_more" @click="page += 1">
            Next
          </button>
        </div>
      </section>
    </div>

    <ConfirmModal
      v-if="expiring"
      :title="`Turn off ${expiring.name}`"
      body="The link stops working right away. People who already signed up with it keep their accounts."
      confirm-label="Turn off"
      pending-label="Turning off"
      tone="danger"
      :pending="expire.isPending.value"
      @confirm="confirmExpire"
      @close="expiring = null"
    />
  </div>
</template>
