<script setup lang="ts">
import { computed, ref } from 'vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { appConfig } from '@/lib/config'
import type { IslandState } from '@/types/admin'
import { primaryButton, secondaryButton } from '@/utils/form'
import { formatCount, pluralize } from '@/utils/format'

const props = defineProps<{
  state: IslandState
  pending: boolean
  error: string
}>()

const emit = defineEmits<{
  close: []
  confirm: [seed: boolean]
}>()

const seed = ref(props.state.seed.servers > 0)

const rest = computed(() => Math.max(0, props.state.seed.servers - props.state.seed.sample.length))
const nobodyLeft = computed(() => props.state.allowed === 0 && (!seed.value || props.state.seed.servers === 0))
const cutOff = computed(() => !seed.value && (props.state.followers.accounts > 0 || props.state.following.accounts > 0))
</script>

<template>
  <ModalShell label="Turn on Island mode" panel="w-full max-w-[560px]" @close="emit('close')">
    <form
      class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
      data-island-modal
      @submit.prevent="emit('confirm', seed)"
    >
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Turn on Island mode?</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="text-body text-ink-soft">
          Only allowed servers can follow people on {{ appConfig.domain }}, send posts here or read posts from here.
          Posts and people from other servers are hidden, not deleted, and come back if you turn it off.
        </p>

        <ul class="m-0 flex list-none flex-col gap-2 p-0" data-island-impact>
          <li class="flex items-start gap-3 rounded-[18px] bg-tile px-4 py-3" data-impact="followers">
            <span class="flex flex-col">
              <span class="font-semibold">
                {{ pluralize(state.followers.accounts, 'account', 'accounts') }} on
                {{ pluralize(state.followers.servers, 'server', 'servers') }} follow people here
              </span>
              <span class="text-small text-mute">
                {{ seed && state.followers.accounts ? 'Their servers get allowed below.' : 'They stop getting posts.' }}
              </span>
            </span>
          </li>
          <li class="flex items-start gap-3 rounded-[18px] bg-tile px-4 py-3" data-impact="following">
            <span class="flex flex-col">
              <span class="font-semibold">
                People here follow {{ pluralize(state.following.accounts, 'account', 'accounts') }} on
                {{ pluralize(state.following.servers, 'server', 'servers') }}
              </span>
              <span class="text-small text-mute">
                {{
                  seed && state.following.accounts ? 'Their servers get allowed below.' : 'Their posts stop showing up.'
                }}
              </span>
            </span>
          </li>
        </ul>

        <label v-if="state.seed.servers" class="flex items-start gap-3" data-island-seed>
          <input v-model="seed" type="checkbox" class="mt-1 accent-primary" />
          <span class="flex min-w-0 flex-col gap-2">
            <span class="flex flex-col">
              <span class="font-semibold">
                First allow the {{ pluralize(state.seed.servers, 'server', 'servers') }} with follows to or from people
                here
              </span>
              <span class="text-small text-mute">Subdomains stay off. You can remove any of them later.</span>
            </span>
            <span class="flex flex-wrap gap-1.5">
              <span
                v-for="item in state.seed.sample"
                :key="item.domain"
                class="max-w-full truncate rounded-full bg-tile px-3 py-1 text-small font-semibold"
              >
                {{ item.domain }}
                <span class="font-normal text-mute tabular-nums">{{ formatCount(item.accounts) }}</span>
              </span>
              <span v-if="rest" class="rounded-full px-1 py-1 text-small text-mute">
                and {{ formatCount(rest) }} more
              </span>
            </span>
          </span>
        </label>

        <p
          v-if="nobodyLeft"
          class="rounded-[18px] border border-edge px-4 py-3 text-small font-semibold"
          role="note"
          data-island-empty
        >
          No servers are allowed yet, so nothing federates until you allow some.
        </p>
        <p v-else-if="cutOff" class="text-small text-mute" data-island-cutoff>
          Follows between people here and servers that aren't allowed stay saved, but nothing moves between them.
        </p>
        <p v-else class="text-small text-mute" data-island-kept>
          Everyone people here follow or are followed by stays reachable.
        </p>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="submit" :class="primaryButton" :disabled="pending">
          {{ pending ? 'Turning on' : 'Turn on' }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
