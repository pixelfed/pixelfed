<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import { useGroupSettings } from '@/composables/useAdminContent'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { GroupBusyLevel, GroupCreateMode, GroupSettings, GroupSettingsInput } from '@/types/admin'
import { primaryButton, secondaryButton, selectClass } from '@/utils/form'

const props = defineProps<{
  settings: GroupSettings
}>()

const SOFTWARE_NAMES: Record<string, string> = {
  pixelfed: 'Pixelfed',
  lemmy: 'Lemmy',
  piefed: 'PieFed',
  mbin: 'Mbin',
  smithereen: 'Smithereen',
  bonfire: 'Bonfire',
  mastodon: 'Mastodon',
  friendica: 'Friendica',
}
const SOFTWARE_PATTERN = /^[a-z0-9_.-]{1,64}(:\d+(\.\d+){0,3})?$/
const SOFTWARE_LIMIT = 20

const BUSY: { key: GroupBusyLevel; label: string }[] = [
  { key: 'fewer', label: 'Fewer' },
  { key: 'normal', label: 'Normal' },
  { key: 'more', label: 'More' },
]

const save = useGroupSettings()
const form = ref<GroupSettingsInput>(pick(props.settings))
const software = ref('')
const softwareError = ref('')
const error = ref('')
const saved = ref(false)

const modes = computed<{ key: GroupCreateMode; label: string }[]>(() => [
  { key: 'everyone', label: 'Everyone' },
  { key: 'established', label: `Accounts older than ${props.settings.established_days} days` },
  { key: 'staff', label: 'Staff only' },
  { key: 'nobody', label: 'Nobody' },
])

const createMaxValid = computed(
  () => Number.isInteger(form.value.create_max) && form.value.create_max >= 1 && form.value.create_max <= 1000,
)
const memberMaxValid = computed(
  () => Number.isInteger(form.value.member_max) && form.value.member_max >= 0 && form.value.member_max <= 1000000,
)
const dirty = computed(() => JSON.stringify(form.value) !== JSON.stringify(pick(props.settings)))
const valid = computed(() => createMaxValid.value && memberMaxValid.value)
const busyHint = computed(
  () =>
    ({
      fewer: 'Posts need twice the usual activity before people hear they are taking off.',
      normal: 'The usual bar, which rises with group size.',
      more: 'Posts need half the usual activity. Good for small, quiet servers.',
    })[form.value.busy_level],
)

function pick(value: GroupSettings): GroupSettingsInput {
  return {
    enabled: value.enabled,
    federation: value.federation,
    federation_remote: value.federation_remote,
    create_mode: value.create_mode,
    create_max: value.create_max,
    member_max: value.member_max,
    private_software: [...value.private_software],
    busy_level: value.busy_level,
    milestones: value.milestones,
  }
}

function softwareLabel(entry: string): string {
  const [name, version] = entry.split(':')
  const label = SOFTWARE_NAMES[name] ?? name.charAt(0).toUpperCase() + name.slice(1)
  return version ? `${label} ${version} and newer` : label
}

function addSoftware() {
  const value = software.value.trim().toLowerCase().replace(/\s+/g, ':')
  softwareError.value = ''
  if (!value) {
    return
  }
  if (!SOFTWARE_PATTERN.test(value)) {
    softwareError.value = 'Use a software name, with an optional version like lemmy:1.0.'
    return
  }
  const name = value.split(':')[0]
  if (form.value.private_software.some((entry) => entry.split(':')[0] === name)) {
    softwareError.value = `${softwareLabel(name)} is already on the list.`
    return
  }
  if (form.value.private_software.length >= SOFTWARE_LIMIT) {
    softwareError.value = `Up to ${SOFTWARE_LIMIT} entries.`
    return
  }
  form.value.private_software = [...form.value.private_software, value]
  software.value = ''
}

function removeSoftware(entry: string) {
  form.value.private_software = form.value.private_software.filter((item) => item !== entry)
}

function discard() {
  form.value = pick(props.settings)
  softwareError.value = ''
  error.value = ''
}

function submit() {
  if (!dirty.value || !valid.value || save.isPending.value) {
    return
  }
  error.value = ''
  saved.value = false
  save.mutate(
    { ...form.value, private_software: [...form.value.private_software] },
    {
      onSuccess: () => {
        saved.value = true
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, 'The settings could not be saved.')
      },
    },
  )
}

watch(
  () => props.settings,
  (value) => {
    if (!save.isPending.value) {
      form.value = pick(value)
    }
  },
)

watch(form, () => (saved.value = false), { deep: true })

const card = 'flex flex-col rounded-[28px] bg-tile p-[22px]'
const row = 'flex items-center gap-3.5 border-t border-line py-3'
const field =
  'h-11 rounded-[12px] border border-edge bg-surface px-3 text-[15px] font-normal tabular-nums aria-[invalid=true]:border-like'
</script>

<template>
  <form class="flex flex-col gap-4" data-group-settings @submit.prevent="submit">
    <div class="grid items-start gap-4 lg:grid-cols-2">
      <div class="flex flex-col gap-4">
        <section :class="card" aria-labelledby="group-settings-general">
          <h2 id="group-settings-general" class="mb-2 text-title">General</h2>
          <div :class="row">
            <span class="flex flex-1 flex-col">
              <span class="font-semibold">Groups</span>
              <span class="text-small text-mute">Turn off to hide groups everywhere</span>
            </span>
            <AdminSwitch :checked="form.enabled" label="Groups" @toggle="form.enabled = !form.enabled" />
          </div>
          <label class="flex flex-col gap-1.5 border-t border-line py-3 font-semibold">
            Who can start a group
            <select v-model="form.create_mode" :class="selectClass" class="bg-surface font-normal">
              <option v-for="mode in modes" :key="mode.key" :value="mode.key">{{ mode.label }}</option>
            </select>
          </label>
          <div class="grid grid-cols-2 items-end gap-2.5 border-t border-line py-3">
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              Groups per person
              <input
                v-model.number="form.create_max"
                type="number"
                min="1"
                max="1000"
                inputmode="numeric"
                :class="field"
                :aria-invalid="!createMaxValid"
              />
            </label>
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              Members per group
              <input
                v-model.number="form.member_max"
                type="number"
                min="0"
                max="1000000"
                inputmode="numeric"
                :class="field"
                :aria-invalid="!memberMaxValid"
              />
            </label>
            <p class="col-span-2 text-small text-mute">
              Groups per person is how many one person can start. Admins have no limit. 0 members means no limit, and
              the member limit applies when people join or get approved.
            </p>
          </div>
        </section>

        <section :class="card" aria-labelledby="group-settings-notifications">
          <h2 id="group-settings-notifications" class="mb-2 text-title">Notifications</h2>
          <div :class="row" class="flex-wrap">
            <span class="flex min-w-[220px] flex-1 flex-col">
              <span class="font-semibold">Busy post alerts</span>
              <span class="text-small text-mute">{{ busyHint }}</span>
            </span>
            <span
              role="radiogroup"
              aria-label="Busy post alerts"
              class="inline-flex gap-0.5 rounded-full bg-surface p-[3px] shadow-[inset_0_0_0_1px_var(--color-line)]"
            >
              <button
                v-for="level in BUSY"
                :key="level.key"
                type="button"
                role="radio"
                :aria-checked="form.busy_level === level.key"
                class="h-8 rounded-full px-3.5 text-small font-semibold"
                :class="form.busy_level === level.key ? 'bg-ink text-bg' : 'text-ink-soft'"
                @click="form.busy_level = level.key"
              >
                {{ level.label }}
              </button>
            </span>
          </div>
          <div :class="row">
            <span class="flex flex-1 flex-col">
              <span class="font-semibold">Member milestones</span>
              <span class="text-small text-mute">Tell founders and admins at 100, 500, 1k members and up</span>
            </span>
            <AdminSwitch
              :checked="form.milestones"
              label="Member milestones"
              @toggle="form.milestones = !form.milestones"
            />
          </div>
        </section>
      </div>

      <section :class="card" aria-labelledby="group-settings-federation">
        <h2 id="group-settings-federation" class="mb-2 text-title">Federation</h2>
        <p v-if="!settings.activitypub" class="mb-2 rounded-[16px] bg-surface px-4 py-3 text-small" role="status">
          Federation is off for this whole server, so these take effect once it is on again.
        </p>
        <div :class="row">
          <span class="flex flex-1 flex-col">
            <span class="font-semibold">Groups here federate</span>
            <span class="text-small text-mute">
              Groups started here get a handle like !photography@{{ appConfig.domain }} and take members and posts from
              other servers
            </span>
          </span>
          <AdminSwitch
            :checked="form.federation"
            label="Groups here federate"
            @toggle="form.federation = !form.federation"
          />
        </div>
        <div :class="row">
          <span class="flex flex-1 flex-col">
            <span class="font-semibold">Join groups on other servers</span>
            <span class="text-small text-mute">
              People here can join Lemmy, PieFed and Mbin communities. Off keeps the ones people joined readable, but
              they stop updating.
            </span>
          </span>
          <AdminSwitch
            :checked="form.federation_remote"
            label="Join groups on other servers"
            @toggle="form.federation_remote = !form.federation_remote"
          />
        </div>
        <div class="flex flex-col gap-2 border-t border-line py-3" data-group-private-software>
          <span class="font-semibold">Private groups share posts with</span>
          <span class="text-small text-mute">
            Only servers running this software get posts from private groups, since they keep them private. Add a
            version to require it or newer, like lemmy:1.0.
          </span>
          <ul class="flex flex-wrap gap-1.5" aria-label="Software that gets private group posts">
            <li
              v-for="entry in form.private_software"
              :key="entry"
              class="inline-flex h-8 items-center gap-1 rounded-full bg-surface pr-1 pl-3 text-small shadow-[inset_0_0_0_1px_var(--color-line)]"
            >
              {{ softwareLabel(entry) }}
              <button
                type="button"
                class="flex size-6 items-center justify-center rounded-full hover:bg-tile"
                :aria-label="`Remove ${softwareLabel(entry)}`"
                @click="removeSoftware(entry)"
              >
                <AppIcon name="close" :size="14" />
              </button>
            </li>
            <li v-if="!form.private_software.length" class="text-small text-mute">
              Nobody. Private groups stay on this server.
            </li>
          </ul>
          <div class="flex gap-2">
            <input
              v-model="software"
              type="text"
              autocomplete="off"
              spellcheck="false"
              placeholder="Software, like mbin or lemmy:1.0"
              aria-label="Add software"
              :class="field"
              class="min-w-0 flex-1"
              @keydown.enter.prevent="addSoftware"
            />
            <button type="button" :class="secondaryButton" @click="addSoftware">Add</button>
          </div>
          <p v-if="softwareError" class="text-small text-like" role="alert">{{ softwareError }}</p>
        </div>
      </section>
    </div>

    <div class="flex flex-wrap items-center justify-end gap-2.5">
      <p v-if="error" class="mr-auto text-small text-like" role="alert">{{ error }}</p>
      <p v-else-if="saved" class="mr-auto text-small text-ink-soft" role="status">Saved.</p>
      <button type="button" :class="secondaryButton" :disabled="!dirty || save.isPending.value" @click="discard">
        Discard
      </button>
      <button type="submit" :class="primaryButton" :disabled="!dirty || !valid || save.isPending.value">
        {{ save.isPending.value ? 'Saving' : 'Save changes' }}
      </button>
    </div>
  </form>
</template>
