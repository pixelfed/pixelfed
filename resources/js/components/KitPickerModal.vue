<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useLayout } from '@/composables/useLayout'
import { useKitPicker, useKitPickerChange } from '@/composables/useStarterKits'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import type { Account, StarterKitPickerKit } from '@/types/pixelfed'
import {
  accountDomain,
  consentText,
  displayName,
  KIT_PICKER_REASONS,
  kitPickerOrder,
  kitPickerRow,
  type KitPickerRowInfo,
  type KitPickerSlot,
} from '@/utils/starterKits'

const ASK_MS = 10_000

const props = defineProps<{
  account: Account
}>()

const emit = defineEmits<{
  close: []
  create: []
}>()

interface Row extends KitPickerRowInfo {
  kit: StarterKitPickerKit
  heading: string
  asking: boolean
}

const { isCompact } = useLayout()
const router = useRouter()
const toast = useToast()
const picker = useKitPicker(() => props.account.id)
const change = useKitPickerChange(() => props.account.id)

const data = computed(() => picker.data.value)
const domain = computed(() => accountDomain(props.account))
const name = computed(() => displayName(props.account))
const order = ref<KitPickerSlot[] | null>(null)
const asking = ref<string | null>(null)
const busy = ref<string[]>([])
const failure = ref('')
let askTimer: ReturnType<typeof setTimeout> | undefined

watch(
  data,
  (value) => {
    if (!value?.kits) {
      return
    }
    if (!order.value) {
      order.value = kitPickerOrder(value.kits, value)
      return
    }
    const known = new Set(order.value.map((slot) => slot.id))
    const fresh = value.kits.filter((kit) => !known.has(kit.id))
    if (fresh.length) {
      order.value = [...kitPickerOrder(fresh, value), ...order.value]
    }
  },
  { immediate: true },
)

const rows = computed<Row[]>(() => {
  const value = data.value
  const slots = order.value
  if (!value?.kits || !slots) {
    return []
  }
  const byId = new Map(value.kits.map((kit) => [kit.id, kit]))
  const out: Row[] = []
  let inside: boolean | null = null
  for (const slot of slots) {
    const kit = byId.get(slot.id)
    if (!kit) {
      continue
    }
    const info = kitPickerRow(kit, value, domain.value)
    const heading = inside === null || inside !== slot.inside ? (slot.inside ? 'Already in' : 'Your starter kits') : ''
    inside = slot.inside
    out.push({
      kit,
      ...info,
      heading,
      asking: asking.value === kit.id && (info.state === 'added' || info.state === 'waiting'),
    })
  }
  return out
})

const unavailable = computed(() => data.value?.available === false)
const blockedReason = computed(() => (data.value?.reason ? KIT_PICKER_REASONS[data.value.reason] : ''))
const canStart = computed(() => !!data.value?.can_create && !data.value?.consent)
const approval = computed(() => data.value?.decision === 'manual' && rows.value.some((row) => row.state === 'add'))
const emptyText = computed(() => blockedReason.value || (data.value?.consent ? consentText(data.value.consent) : ''))

function isBusy(kit: StarterKitPickerKit): boolean {
  return busy.value.includes(kit.id)
}

function track(kit: StarterKitPickerKit, on: boolean) {
  busy.value = on ? [...busy.value, kit.id] : busy.value.filter((id) => id !== kit.id)
}

function openKit(kit: StarterKitPickerKit) {
  emit('close')
  router.push({ name: 'starterKit', params: { id: kit.id } })
}

function stopAsking() {
  clearTimeout(askTimer)
  asking.value = null
}

function run(kit: StarterKitPickerKit, add: boolean, done: (pending: boolean) => void) {
  failure.value = ''
  track(kit, true)
  change.mutate(
    { kit, add },
    {
      onSuccess: (item) => done(item?.state === 'pending'),
      onError: (error) => {
        failure.value = getErrorMessage(error, 'That change did not save.')
      },
      onSettled: () => track(kit, false),
    },
  )
}

function onAction(row: Row) {
  if (isBusy(row.kit)) {
    return
  }
  if (row.state === 'add') {
    stopAsking()
    run(row.kit, true, (pending) => {
      toast.show(
        pending
          ? { message: `Request sent to ${props.account.acct}`, icon: 'hourglass-outline' }
          : {
              message: `Added to ${row.kit.name}`,
              icon: 'checkmark',
              action: { label: 'View kit', run: () => openKit(row.kit) },
            },
      )
    })
    return
  }
  if (!row.asking) {
    clearTimeout(askTimer)
    asking.value = row.kit.id
    askTimer = setTimeout(() => {
      asking.value = null
    }, ASK_MS)
    return
  }
  const waiting = row.state === 'waiting'
  stopAsking()
  run(row.kit, false, () => {
    toast.show({ message: waiting ? 'Request canceled' : `Removed from ${row.kit.name}` })
  })
}

function actionLabel(row: Row): string {
  if (row.state === 'add') {
    return 'Add'
  }
  if (row.asking) {
    return row.state === 'waiting' ? 'Cancel request' : 'Remove'
  }
  return row.state === 'waiting' ? 'Waiting' : 'Added'
}

function actionAria(row: Row): string {
  if (row.state === 'add') {
    return `Add to ${row.kit.name}`
  }
  if (row.asking) {
    return row.state === 'waiting' ? `Cancel request for ${row.kit.name}` : `Remove from ${row.kit.name}`
  }
  return row.state === 'waiting'
    ? `Waiting for ${row.kit.name}, press to cancel`
    : `Added to ${row.kit.name}, press to remove`
}

function actionClass(row: Row): string {
  if (row.state === 'add') {
    return 'bg-primary px-3.5 text-on-primary'
  }
  if (row.asking) {
    return 'bg-like px-3.5 text-white'
  }
  return row.state === 'waiting' ? 'gap-1.5 bg-tile px-3 text-ink-soft' : 'gap-1 border-[1.5px] border-line px-3'
}

onBeforeUnmount(() => clearTimeout(askTimer))
</script>

<template>
  <ModalShell
    label="Add to a starter kit"
    :padding="isCompact ? 'p-0' : 'p-6'"
    :panel="isCompact ? 'w-full self-end' : 'w-full max-w-[420px]'"
    @close="emit('close')"
  >
    <div
      class="flex max-h-full w-full flex-col overflow-hidden bg-surface"
      :class="isCompact ? 'max-h-[92dvh] rounded-t-[28px] pb-[env(safe-area-inset-bottom)]' : 'rounded-tile'"
      data-kit-picker
    >
      <span v-if="isCompact" class="mx-auto mt-3 h-[5px] w-10 shrink-0 rounded-full bg-line" aria-hidden="true" />
      <header class="flex h-14 shrink-0 items-center gap-2 px-2">
        <span class="size-touch shrink-0" aria-hidden="true" />
        <h2 class="min-w-0 flex-1 truncate text-center text-[16px] font-semibold">Add to a starter kit</h2>
        <IconButton icon="close" label="Close" :size="20" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-col overflow-y-auto px-5 pb-3">
        <div class="flex items-center gap-3 pt-1 pb-3.5">
          <Avatar :src="account.avatar" :name="account.acct" :size="40" />
          <span class="flex min-w-0 flex-col">
            <span class="truncate text-[15px] font-semibold">
              <bdi><EmojiText :text="name" :emojis="account.emojis" /></bdi>
            </span>
            <span class="truncate text-small text-mute">@{{ account.acct }}</span>
          </span>
        </div>

        <div
          v-if="picker.isPending.value"
          class="flex animate-pulse flex-col gap-4 py-2 motion-reduce:animate-none"
          aria-hidden="true"
          data-kit-picker-loading
        >
          <div v-for="n in 3" :key="n" class="flex items-center gap-3">
            <span class="size-11 rounded-xl bg-tile" />
            <span class="h-3.5 flex-1 rounded-full bg-tile" />
          </div>
        </div>

        <div v-else-if="picker.isError.value" class="flex flex-col items-start gap-3 py-3">
          <p class="text-mute">Your starter kits did not load.</p>
          <button
            type="button"
            class="h-9 rounded-full bg-tile px-4 text-small font-semibold"
            @click="picker.refetch()"
          >
            Try again
          </button>
        </div>

        <p v-else-if="unavailable" class="py-3 text-mute">{{ account.acct }} can't be added to starter kits.</p>

        <template v-else-if="data">
          <p
            v-if="blockedReason && rows.length"
            role="status"
            class="mb-3 flex items-start gap-2 rounded-2xl bg-tile px-3 py-2.5 text-small text-ink-soft"
            data-kit-picker-reason
          >
            <AppIcon name="alert-circle-outline" :size="16" class="mt-px shrink-0" />
            {{ blockedReason }}
          </p>
          <p
            v-else-if="approval"
            class="mb-3 flex items-start gap-2 rounded-2xl bg-tile px-3 py-2.5 text-small text-ink-soft"
            data-kit-picker-approval
          >
            <AppIcon name="hourglass-outline" :size="16" class="mt-px shrink-0" />
            {{ account.acct }} approves starter kits first. Adding sends them a request, and they show up once they say
            yes.
          </p>

          <div v-if="rows.length" class="flex flex-col">
            <template v-for="row in rows" :key="row.kit.id">
              <p
                v-if="row.heading"
                class="pb-1.5 text-caption font-semibold text-mute"
                :class="row.heading === 'Already in' && row !== rows[0] ? 'pt-3.5' : 'pt-0.5'"
              >
                {{ row.heading }}
              </p>
              <div class="flex min-h-[60px] items-center gap-3" :data-kit-row="row.state" :data-kit-id="row.kit.id">
                <span
                  class="grid size-11 shrink-0 grid-cols-2 gap-0.5 overflow-hidden rounded-xl"
                  :class="row.state === 'full' || row.state === 'no' ? 'opacity-45' : ''"
                  aria-hidden="true"
                >
                  <template v-if="row.kit.faces.length">
                    <span v-for="n in 4" :key="n" class="block bg-tile">
                      <img
                        v-if="row.kit.faces[n - 1]?.avatar"
                        :src="row.kit.faces[n - 1]?.avatar ?? ''"
                        alt=""
                        class="size-full object-cover"
                        loading="lazy"
                      />
                    </span>
                  </template>
                  <span v-else class="col-span-2 row-span-2 flex items-center justify-center bg-tile text-mute">
                    <AppIcon name="people-outline" :size="20" />
                  </span>
                </span>
                <span class="flex min-w-0 flex-1 flex-col">
                  <span
                    class="truncate text-[15px] font-semibold"
                    :class="row.state === 'full' || row.state === 'no' ? 'text-mute' : ''"
                  >
                    {{ row.kit.name }}
                  </span>
                  <span class="truncate text-small text-mute">{{ row.sub }}</span>
                </span>
                <button
                  v-if="row.state === 'add' || row.state === 'added' || row.state === 'waiting'"
                  type="button"
                  class="relative inline-flex h-8 shrink-0 items-center rounded-full text-small font-semibold before:absolute before:inset-x-0 before:-inset-y-1.5 before:content-[''] aria-busy:opacity-50"
                  :class="actionClass(row)"
                  :aria-label="actionAria(row)"
                  :aria-busy="isBusy(row.kit) || undefined"
                  :data-kit-action="row.asking ? 'confirm' : row.state"
                  @click="onAction(row)"
                >
                  <AppIcon v-if="row.state === 'added' && !row.asking" name="checkmark" :size="15" />
                  <AppIcon v-else-if="row.state === 'waiting' && !row.asking" name="hourglass-outline" :size="13" />
                  {{ actionLabel(row) }}
                </button>
                <span v-else-if="row.state === 'full'" class="shrink-0 px-1 text-small font-semibold text-mute">
                  Full
                </span>
                <span v-else class="shrink-0 px-1 text-small font-semibold text-mute">Can't add</span>
              </div>
            </template>

            <button
              v-if="canStart"
              type="button"
              class="mt-1.5 flex min-h-[52px] w-full items-center gap-3 border-t border-line text-left text-[15px] font-semibold"
              data-kit-picker-new
              @click="emit('create')"
            >
              <span class="flex w-11 shrink-0 justify-center">
                <AppIcon name="add-circle-outline" :size="24" />
              </span>
              <span class="min-w-0 truncate">New starter kit with {{ account.acct }}</span>
            </button>
          </div>

          <div
            v-else-if="canStart"
            class="flex flex-col items-center gap-1.5 px-2 pt-3 pb-1 text-center"
            data-kit-picker-empty
          >
            <span class="mb-1.5 flex size-14 items-center justify-center rounded-full bg-tile" aria-hidden="true">
              <AppIcon name="people-outline" :size="28" />
            </span>
            <p class="text-[16px] font-semibold">You have no starter kits yet</p>
            <p class="text-small text-pretty text-mute">
              Start one with {{ account.acct }} and add more people anytime.
            </p>
            <button
              type="button"
              class="mt-3 h-11 w-full rounded-full bg-primary text-[15px] font-semibold text-on-primary"
              @click="emit('create')"
            >
              Create a starter kit
            </button>
          </div>

          <p v-else class="py-3 text-pretty text-mute" data-kit-picker-reason>{{ emptyText }}</p>
        </template>
      </div>

      <footer v-if="failure" class="shrink-0 border-t border-line px-5 py-3">
        <p class="text-caption text-like" role="alert">{{ failure }}</p>
      </footer>
    </div>
  </ModalShell>
</template>
