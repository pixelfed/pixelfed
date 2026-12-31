<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import { RouterLink, type RouteLocationRaw } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import { useDecryptErrorCode, useDiagnostics, useRunDiagnostics } from '@/composables/useAdminSystem'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { AdminDiagnostics, DiagnosticCheck, DiagnosticState } from '@/types/admin'
import { primaryButton, secondaryButton, textareaClass, textButton } from '@/utils/form'
import { formatDate, timeAgo } from '@/utils/format'

const STATE_LABEL: Record<DiagnosticState, string> = { ok: 'OK', warn: 'CHECK', bad: 'FAIL', info: 'INFO' }

const ACTIONS: Record<string, { to: RouteLocationRaw; label: string }> = {
  'settings:email': { to: { name: 'adminSettings', params: { section: 'email' } }, label: 'Open mail settings' },
  'settings:media': { to: { name: 'adminSettings', params: { section: 'media' } }, label: 'Open media settings' },
  queues: { to: { name: 'adminQueues' }, label: 'Open queues' },
}

const diagnostics = useDiagnostics()
const runner = useRunDiagnostics()
const decrypt = useDecryptErrorCode()

const notice = ref('')
const code = ref('')
const decoded = ref('')
const decodeError = ref('')
const showConfig = ref(false)
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const data = computed(() => diagnostics.data.value)
const checks = computed(() => (data.value?.groups ?? []).flatMap((g) => g.checks))
const scored = computed(() => checks.value.filter((c) => c.state !== 'info'))
const passing = computed(() => scored.value.filter((c) => c.state === 'ok').length)
const problems = computed(() => [
  ...scored.value.filter((c) => c.state === 'bad'),
  ...scored.value.filter((c) => c.state === 'warn'),
])
const top = computed(() => problems.value[0] ?? null)

const versionLine = computed(() => {
  const v = data.value?.version
  if (!v) {
    return ''
  }
  if (v.running_latest === true) {
    return 'Latest release'
  }
  if (v.running_latest === false && v.latest) {
    return `${v.latest} is out`
  }
  return 'Could not check for updates'
})

const deployAge = computed(() => {
  const at = data.value?.deploy.at
  if (!at) {
    return 'Unknown'
  }
  const days = Math.floor((Date.now() - new Date(at).getTime()) / 86_400_000)
  if (days < 1) {
    return 'Today'
  }
  if (days < 365) {
    return days === 1 ? '1 day' : `${days} days`
  }
  const years = Math.floor(days / 365)
  return years === 1 ? '1 year' : `${years} years`
})

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function run() {
  runner.mutate(undefined, {
    onSuccess: (result) => {
      const bad = result.groups.flatMap((g) => g.checks).filter((c) => c.state === 'bad' || c.state === 'warn').length
      showNotice(
        bad
          ? `Checked. ${bad === 1 ? '1 thing needs' : `${bad} things need`} a look.`
          : 'Checked. Everything looks good.',
      )
    },
    onError: (failure) => showNotice(getErrorMessage(failure, 'The checks could not run.')),
  })
}

function report(d: AdminDiagnostics): string {
  const lines = [
    'Pixelfed diagnostics',
    `Server: ${appConfig.domain}`,
    `Version: ${d.version.current}${d.version.commit ? ` (${d.version.commit})` : ''}${d.version.latest ? `, latest ${d.version.latest}` : ''}`,
    `Checked: ${d.checked_at}`,
  ]
  for (const group of d.groups) {
    lines.push('', `[${group.name}]`)
    for (const c of group.checks) {
      lines.push(`${STATE_LABEL[c.state].padEnd(5)} ${c.label}: ${c.value}${c.hint ? ` (${c.hint})` : ''}`)
    }
  }
  lines.push('', '[Configuration]')
  for (const [, name, value] of d.config) {
    lines.push(`${name}: ${value}`)
  }
  return lines.join('\n')
}

async function copy() {
  const d = data.value
  if (!d) {
    return
  }
  try {
    await navigator.clipboard.writeText(report(d))
    showNotice('Report copied. It has no passwords or keys.')
  } catch {
    showNotice('Copying is blocked in this browser. Open the configuration list and copy it by hand.')
    showConfig.value = true
  }
}

function read() {
  decoded.value = ''
  decodeError.value = ''
  if (!code.value.trim()) {
    return
  }
  decrypt.mutate(code.value.trim(), {
    onSuccess: (result) => (decoded.value = result.message || 'The error had no message.'),
    onError: (failure) => (decodeError.value = getErrorMessage(failure, 'That code could not be read.')),
  })
}

function iconFor(check: DiagnosticCheck) {
  return check.state === 'ok' ? 'checkmark-outline' : check.state === 'bad' ? 'alert-circle-outline' : 'warning-outline'
}

onBeforeUnmount(() => clearTimeout(noticeTimer))
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-4">
      <div class="flex flex-[1_1_420px] flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          Diagnostics
        </h1>
        <p class="text-body-lg text-ink-soft">
          Health checks for {{ appConfig.domain }}. Copy the report when you ask for help.
        </p>
      </div>
      <button type="button" :class="secondaryButton" :disabled="!data" @click="copy">Copy report</button>
      <button type="button" :class="primaryButton" :disabled="runner.isPending.value" @click="run">
        {{ runner.isPending.value ? 'Checking' : 'Run checks' }}
      </button>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="diagnostics.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">Diagnostics could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(diagnostics.error.value) }}</p>
      <button type="button" :class="textButton" @click="diagnostics.refetch()">Try again</button>
    </div>

    <template v-else-if="data">
      <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
        <section
          aria-labelledby="dg-score"
          class="col-span-2 flex min-w-0 flex-wrap gap-x-8 gap-y-5 rounded-[28px] bg-ink p-[22px] text-bg sm:rounded-[32px] sm:p-7"
        >
          <div class="flex min-w-[150px] flex-col gap-1.5">
            <h2 id="dg-score" class="text-small font-semibold opacity-75">Checks passing</h2>
            <span
              class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] tabular-nums sm:text-[56px]"
            >
              {{ passing }}
              <span class="opacity-40">/{{ scored.length }}</span>
            </span>
            <span class="text-small opacity-60">Checked {{ timeAgo(data.checked_at) }}</span>
          </div>
          <div v-if="top" class="flex min-w-0 flex-[1_1_260px] flex-col gap-1.5">
            <span class="inline-flex items-center gap-2 font-semibold">
              <span
                class="size-2 rounded-full"
                :class="top.state === 'bad' ? 'bg-like' : 'bg-accent'"
                aria-hidden="true"
              />
              {{ top.label }}: {{ top.value }}
            </span>
            <span v-if="top.hint" class="text-small break-words opacity-75">{{ top.hint }}</span>
            <RouterLink
              v-if="top.action && ACTIONS[top.action]"
              :to="ACTIONS[top.action].to"
              class="text-small font-semibold underline"
            >
              {{ ACTIONS[top.action].label }}
            </RouterLink>
            <span v-if="problems.length > 1" class="mt-1 text-small opacity-60">
              and {{ problems.length - 1 }} more below
            </span>
          </div>
          <div v-else class="flex min-w-0 flex-[1_1_260px] flex-col justify-center gap-1.5">
            <span class="font-semibold">Everything looks good</span>
            <span class="text-small opacity-75">Run the checks again after you change the server.</span>
          </div>
        </section>
        <section aria-label="Version" class="flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
          <span class="text-small font-semibold text-mute">Pixelfed</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ data.version.current }}
          </span>
          <a
            v-if="data.version.running_latest === false && data.version.latest_url"
            :href="data.version.latest_url"
            target="_blank"
            rel="noopener noreferrer"
            class="text-small font-semibold text-accent"
          >
            {{ versionLine }}
          </a>
          <span v-else class="text-small text-ink-soft">{{ versionLine }}</span>
          <span v-if="data.version.commit" class="font-mono text-caption text-mute">{{ data.version.commit }}</span>
        </section>
        <section
          aria-label="Last deploy"
          class="flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">Last deploy</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ deployAge }}
          </span>
          <span class="text-small text-ink-soft">
            {{
              data.deploy.at
                ? `since packages were installed on ${formatDate(data.deploy.at)}`
                : 'Could not tell when packages were installed'
            }}
          </span>
        </section>
      </div>

      <div class="grid gap-3.5 lg:grid-cols-2">
        <section
          v-for="group in data.groups"
          :key="group.key"
          :aria-label="group.name"
          class="flex min-w-0 flex-col rounded-[28px] bg-tile px-[22px] pt-[22px] pb-2 sm:px-[26px] sm:pt-[26px]"
        >
          <h2 class="mb-2 text-title">{{ group.name }}</h2>
          <div
            v-for="check in group.checks"
            :key="check.key"
            class="flex flex-col gap-0.5 border-t border-line py-3"
            :data-state="check.state"
          >
            <div class="flex items-center gap-3">
              <span
                class="flex size-6 shrink-0 items-center justify-center rounded-full"
                :class="
                  check.state === 'ok'
                    ? 'bg-surface text-ink'
                    : check.state === 'bad'
                      ? 'bg-like text-white'
                      : check.state === 'warn'
                        ? 'bg-accent text-on-accent'
                        : 'bg-surface text-mute'
                "
              >
                <AppIcon v-if="check.state !== 'info'" :name="iconFor(check)" :size="14" />
                <span v-else class="size-1.5 rounded-full bg-mute" />
                <span class="sr-only">{{ STATE_LABEL[check.state] }}</span>
              </span>
              <span class="min-w-0 flex-1 font-semibold">{{ check.label }}</span>
              <span
                class="min-w-0 text-right text-small break-words"
                :class="
                  check.state === 'bad'
                    ? 'font-semibold text-like'
                    : check.state === 'warn'
                      ? 'font-semibold text-accent'
                      : 'text-ink-soft'
                "
              >
                {{ check.value }}
              </span>
            </div>
            <div
              v-if="(check.hint || (check.action && ACTIONS[check.action])) && check.state !== 'ok'"
              class="flex flex-wrap items-center gap-x-3 pl-9 text-small text-mute"
            >
              <span v-if="check.hint" class="min-w-0 break-words">{{ check.hint }}</span>
              <RouterLink
                v-if="check.action && ACTIONS[check.action]"
                :to="ACTIONS[check.action].to"
                class="font-semibold text-accent"
              >
                {{ ACTIONS[check.action].label }}
              </RouterLink>
            </div>
          </div>
        </section>
      </div>

      <div class="flex flex-wrap items-start gap-3.5">
        <section
          aria-labelledby="dg-decrypt"
          class="flex min-w-0 flex-[1_1_420px] flex-col gap-3 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <div class="flex flex-col gap-1">
            <h2 id="dg-decrypt" class="text-title">Read an error code</h2>
            <p class="m-0 text-small text-mute">
              The "Something went wrong" page shows a code anyone can copy for you. It hides the error in case it has
              private details.
            </p>
          </div>
          <form class="flex flex-col gap-2.5" @submit.prevent="read">
            <label for="dg-code" class="sr-only">Error code</label>
            <textarea
              id="dg-code"
              v-model="code"
              rows="3"
              spellcheck="false"
              placeholder="Paste the code here"
              :class="textareaClass"
              class="bg-surface font-mono text-[13px]"
            />
            <div class="flex flex-wrap items-center gap-2.5">
              <button
                type="submit"
                :class="secondaryButton"
                class="bg-surface"
                :disabled="decrypt.isPending.value || !code.trim()"
              >
                {{ decrypt.isPending.value ? 'Reading' : 'Read code' }}
              </button>
              <span v-if="decodeError" class="text-small text-like" role="alert">{{ decodeError }}</span>
            </div>
          </form>
          <pre
            v-if="decoded"
            aria-label="Error message"
            class="m-0 max-h-[280px] overflow-auto rounded-[14px] bg-surface p-3.5 font-mono text-[12px] leading-[1.5] whitespace-pre-wrap"
            >{{ decoded }}</pre>
        </section>

        <section
          aria-labelledby="dg-config"
          class="flex min-w-0 flex-[1_1_420px] flex-col gap-2 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <button
            id="dg-config"
            type="button"
            class="flex items-center gap-2 text-left"
            :aria-expanded="showConfig"
            @click="showConfig = !showConfig"
          >
            <span class="flex flex-1 flex-col gap-1">
              <span class="text-title">Configuration</span>
              <span class="text-small text-mute">Settings included in the report. No passwords or keys.</span>
            </span>
            <AppIcon name="chevron-down" :size="20" :class="showConfig ? 'rotate-180' : ''" />
          </button>
          <dl v-if="showConfig" class="m-0 mt-2 grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-x-4 text-small">
            <template v-for="[group, name, value] in data.config" :key="`${group}-${name}`">
              <dt class="truncate border-t border-line py-2 font-mono text-[12px] text-ink-soft">{{ name }}</dt>
              <dd class="m-0 border-t border-line py-2 font-mono text-[12px] break-all">{{ value || '(empty)' }}</dd>
            </template>
          </dl>
        </section>
      </div>
    </template>

    <div v-else class="flex flex-col gap-3.5" aria-busy="true">
      <div class="h-[220px] rounded-[32px] bg-tile" />
      <div class="grid gap-3.5 lg:grid-cols-2">
        <div v-for="n in 4" :key="n" class="h-[300px] rounded-[28px] bg-tile" />
      </div>
    </div>
  </div>
</template>
