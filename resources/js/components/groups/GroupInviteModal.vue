<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useInviteCandidates, useSendGroupInvites } from '@/composables/useGroupAdmin'
import { getErrorMessage } from '@/lib/http'
import type { Group, GroupInviteCandidate } from '@/types/groups'
import { primaryButton } from '@/utils/form'
import { formatCount } from '@/utils/format'

const props = defineProps<{
  group: Group
}>()

const emit = defineEmits<{
  close: []
}>()

const { t } = useI18n()
const term = ref('')
const query = ref('')
const selected = ref<string[]>([])
const sent = ref<number | null>(null)
let timer: ReturnType<typeof setTimeout> | undefined

watch(term, (value) => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    query.value = value.trim().replace(/^@/, '')
  }, 250)
})

onBeforeUnmount(() => clearTimeout(timer))

const candidates = useInviteCandidates(
  () => props.group.id,
  () => query.value,
)
const send = useSendGroupInvites(() => props.group.id)

const list = computed(() => candidates.data.value ?? [])
const statusLabel = computed<Record<GroupInviteCandidate['status'], string>>(() => ({
  available: '',
  member: t('webui.common.member'),
  requested: t('webui.groups.group_invite_modal.status_requested'),
  invited: t('webui.groups.group_invite_modal.status_invited'),
}))

function toggle(candidate: GroupInviteCandidate) {
  if (candidate.status !== 'available') {
    return
  }
  const id = candidate.account.id
  selected.value = selected.value.includes(id) ? selected.value.filter((item) => item !== id) : [...selected.value, id]
}

function submit() {
  if (!selected.value.length || send.isPending.value) {
    return
  }
  send.mutate(selected.value, {
    onSuccess: (result) => {
      sent.value = result.sent
      selected.value = []
    },
  })
}
</script>

<template>
  <ModalShell :label="t('webui.groups.group_invite_modal.title')" panel="w-full max-w-[520px]" @close="emit('close')">
    <div class="flex max-h-[85vh] w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex items-center gap-3 border-b border-line py-3 pr-3 pl-7">
        <div class="flex min-w-0 flex-1 flex-col">
          <h2 class="font-display text-title-sm">{{ t('webui.groups.group_invite_modal.title') }}</h2>
          <span class="truncate text-small text-mute">
            {{ t('webui.groups.group_invite_modal.to_group', { name: group.name }) }}
          </span>
        </div>
        <IconButton icon="close" :label="t('webui.common.close')" :size="22" @click="emit('close')" />
      </header>

      <div v-if="sent !== null" class="flex flex-col items-start gap-4 p-7">
        <p class="text-[15px] text-pretty">
          {{
            sent
              ? t('webui.groups.group_invite_modal.sent', { count: formatCount(sent) }, sent)
              : t('webui.groups.group_invite_modal.sent_none')
          }}
        </p>
        <div class="flex gap-2 self-end">
          <button
            type="button"
            class="inline-flex h-touch items-center rounded-full px-5 text-[15px] font-semibold text-ink-soft hover:bg-tile"
            @click="sent = null"
          >
            {{ t('webui.groups.group_invite_modal.invite_more') }}
          </button>
          <button type="button" :class="primaryButton" @click="emit('close')">{{ t('webui.common.done') }}</button>
        </div>
      </div>

      <template v-else>
        <div class="flex flex-col gap-2 px-5 pt-4 pb-2">
          <label class="flex h-11 items-center gap-2 rounded-full bg-tile px-4 text-mute focus-within:text-ink">
            <AppIcon name="search-outline" :size="18" />
            <span class="sr-only">{{ t('webui.groups.group_invite_modal.search') }}</span>
            <input
              v-model="term"
              type="search"
              autocomplete="off"
              :placeholder="t('webui.groups.group_invite_modal.search')"
              class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
            />
          </label>
          <p class="px-1 text-small text-mute">{{ t('webui.groups.group_invite_modal.hint') }}</p>
        </div>

        <div class="min-h-[240px] flex-1 overflow-y-auto px-3 pb-2">
          <div v-if="candidates.isPending.value" class="flex flex-col gap-3 px-2 py-2" aria-busy="true">
            <div v-for="index in 4" :key="index" class="flex items-center gap-3">
              <span class="size-10 rounded-full bg-tile" />
              <span class="h-3.5 w-32 rounded-full bg-tile" />
            </div>
          </div>

          <p v-else-if="list.length === 0" class="px-4 py-10 text-center text-[15px] text-mute">
            {{
              query ? t('webui.groups.group_invite_modal.no_match') : t('webui.groups.group_invite_modal.no_followers')
            }}
          </p>

          <ul v-else class="flex flex-col">
            <li v-for="candidate in list" :key="candidate.account.id">
              <button
                type="button"
                class="flex min-h-16 w-full items-center gap-3 rounded-2xl px-3 py-2 text-left enabled:hover:bg-tile disabled:cursor-default"
                :disabled="candidate.status !== 'available'"
                :aria-pressed="selected.includes(candidate.account.id)"
                @click="toggle(candidate)"
              >
                <Avatar :src="candidate.account.avatar" :name="candidate.account.username" :size="40" />
                <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
                  <span class="truncate font-semibold">{{ candidate.account.acct }}</span>
                  <span v-if="candidate.account.display_name" class="truncate text-small text-mute">
                    <EmojiText :text="candidate.account.display_name" :emojis="candidate.account.emojis" />
                  </span>
                </span>
                <span v-if="candidate.status !== 'available'" class="shrink-0 text-small text-mute">
                  {{ statusLabel[candidate.status] }}
                </span>
                <span
                  v-else
                  aria-hidden="true"
                  class="flex size-6 shrink-0 items-center justify-center rounded-full"
                  :class="selected.includes(candidate.account.id) ? 'bg-ink text-bg' : 'border-[1.5px] border-edge'"
                >
                  <AppIcon v-if="selected.includes(candidate.account.id)" name="checkmark" :size="15" />
                </span>
              </button>
            </li>
          </ul>
        </div>

        <footer class="flex items-center gap-3 border-t border-line px-7 py-4">
          <p v-if="send.isError.value" class="flex-1 text-caption text-like" role="alert">
            {{ getErrorMessage(send.error.value) }}
          </p>
          <span v-else class="flex-1 text-small text-mute">
            {{
              selected.length
                ? t('webui.groups.group_invite_modal.selected', { count: selected.length })
                : t('webui.groups.group_invite_modal.pick')
            }}
          </span>
          <button
            type="button"
            :class="primaryButton"
            :disabled="!selected.length || send.isPending.value"
            @click="submit"
          >
            {{ send.isPending.value ? t('webui.common.sending') : t('webui.groups.group_invite_modal.send') }}
          </button>
        </footer>
      </template>
    </div>
  </ModalShell>
</template>
