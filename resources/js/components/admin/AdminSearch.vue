<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter, type RouteLocationRaw } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import { useAdminSearch, useAdminSession } from '@/composables/useAdmin'
import { useModalStack } from '@/composables/useModalStack'
import type { CustomEmoji } from '@/types/pixelfed'
import { resolveNav, softwareLabel } from '@/utils/admin'
import type { IconName } from '@/utils/ionicons'

interface Result {
  id: string
  group: string
  label: string
  emojis?: CustomEmoji[]
  sub?: string
  icon?: IconName
  avatar?: string | null
  thumb?: string | null
  to?: RouteLocationRaw
  href?: string
}

const emit = defineEmits<{
  close: []
}>()

const ID_LOOKUP = /^(pid|sid):\s*(\d{1,20})$/i

const ACCOUNT_STATE_KEYS: Record<string, string> = {
  suspended: 'webui.admin.admin_search.state_suspended',
  disabled: 'webui.admin.admin_search.state_deactivated',
}

const { t } = useI18n()
const router = useRouter()
const stack = useModalStack()
const { session } = useAdminSession()

const input = ref<HTMLInputElement | null>(null)
const term = ref('')
const query = ref('')
const active = ref(0)
const pendingEnter = ref<string | null>(null)
let timer: ReturnType<typeof setTimeout> | undefined
let restore: HTMLElement | null = null

const search = useAdminSearch(query)

watch(term, (value) => {
  clearTimeout(timer)
  active.value = 0
  pendingEnter.value = null
  timer = setTimeout(() => {
    query.value = value.trim()
  }, 200)
})

const pages = computed<Result[]>(() => {
  if (!session.value) {
    return []
  }
  const needle = term.value.trim().toLowerCase()
  return resolveNav(session.value)
    .flatMap((section) => section.items.map((item) => ({ item, section: section.label })))
    .filter(({ item, section }) => !needle || `${item.label} ${section}`.toLowerCase().includes(needle))
    .map(({ item, section }) => ({
      id: `page-${item.key}`,
      group: t('webui.admin.admin_search.group_pages'),
      label: item.label,
      sub: section || undefined,
      icon: item.icon,
      to: item.route ? { name: item.route } : undefined,
      href: item.href ?? undefined,
    }))
})

const remote = computed<Result[]>(() => {
  const data = query.value ? search.data.value : undefined
  if (!data || !session.value) {
    return []
  }
  return [
    ...data.accounts.map((account) => ({
      id: `account-${account.id}`,
      group: t('webui.admin.admin_search.group_people'),
      label: account.display_name || account.acct,
      emojis: account.emojis,
      sub:
        account.state && ACCOUNT_STATE_KEYS[account.state]
          ? t('webui.admin.admin_search.account_with_state', {
              acct: account.acct,
              state: t(ACCOUNT_STATE_KEYS[account.state]),
            })
          : `@${account.acct}`,
      avatar: account.avatar,
      to: account.user_id
        ? { name: 'adminUser', params: { id: account.user_id } }
        : account.local
          ? `/@${account.acct}`
          : { name: 'adminRemoteAccount', params: { id: account.id } },
    })),
    ...data.posts.map((post) => ({
      id: `post-${post.id}`,
      group: t('webui.common.posts'),
      label: post.text || t('webui.admin.admin_search.post_no_caption'),
      emojis: post.emojis,
      sub: `@${post.acct}`,
      thumb: post.preview,
      to: { name: 'adminPosts', query: { id: post.id } },
    })),
    ...data.servers.map((server) => ({
      id: `server-${server.id}`,
      group: t('webui.admin.admin_search.group_servers'),
      label: server.domain,
      sub: [
        server.software ? softwareLabel(server.software) : '',
        server.user_count ? t('webui.admin.admin_search.server_people', { count: server.user_count }) : '',
      ]
        .filter(Boolean)
        .join(' · '),
      icon: 'earth-outline' as IconName,
      to: { name: 'adminServer', params: { domain: server.domain } },
    })),
    ...(data.networks ?? []).map((network) => ({
      id: `network-${network.asn}`,
      group: t('webui.admin.admin_search.group_networks'),
      label: network.label ? `AS${network.asn} ${network.label}` : `AS${network.asn}`,
      sub: t('webui.admin.admin_search.signup_count', { count: network.signups }, network.signups),
      icon: 'git-network-outline' as IconName,
      to: { name: 'adminNetwork', params: { asn: String(network.asn) } },
    })),
  ]
})

const results = computed<Result[]>(() => [...pages.value, ...remote.value].filter((r) => r.to || r.href))
const groups = computed(() => {
  const out: { name: string; items: { result: Result; index: number }[] }[] = []
  results.value.forEach((result, index) => {
    const group = out.find((entry) => entry.name === result.group)
    if (group) {
      group.items.push({ result, index })
    } else {
      out.push({ name: result.group, items: [{ result, index }] })
    }
  })
  return out
})
const searching = computed(() => !!query.value && search.isFetching.value)
const empty = computed(() => !!term.value.trim() && !searching.value && results.value.length === 0)

function go(result: Result) {
  emit('close')
  if (result.to) {
    router.push(result.to)
  } else if (result.href) {
    window.location.assign(result.href)
  }
}

function onKeydown(event: KeyboardEvent) {
  const total = results.value.length
  if (event.key === 'ArrowDown' && total) {
    event.preventDefault()
    active.value = (active.value + 1) % total
  } else if (event.key === 'ArrowUp' && total) {
    event.preventDefault()
    active.value = (active.value - 1 + total) % total
  } else if (event.key === 'Enter') {
    const typed = term.value.trim()
    const lookup = typed.match(ID_LOOKUP)
    if (lookup && (query.value !== typed || search.isFetching.value)) {
      event.preventDefault()
      clearTimeout(timer)
      query.value = typed
      pendingEnter.value = `${lookup[1].toLowerCase() === 'pid' ? 'account' : 'post'}-${lookup[2]}`
      return
    }
    const result = results.value[active.value]
    if (result) {
      event.preventDefault()
      go(result)
    }
  }
}

watch([remote, () => search.isFetching.value], ([found, fetching]) => {
  const wanted = pendingEnter.value
  if (!wanted) {
    return
  }
  const match = found.find((result) => result.id === wanted)
  if (match) {
    pendingEnter.value = null
    go(match)
  } else if (!fetching && query.value === term.value.trim() && !search.isPlaceholderData.value) {
    pendingEnter.value = null
  }
})

function onWindowKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape' && stack.isTop()) {
    emit('close')
  }
}

watch(active, async (index) => {
  await nextTick()
  document.getElementById(`admin-search-${index}`)?.scrollIntoView({ block: 'nearest' })
})

onMounted(() => {
  restore = document.activeElement instanceof HTMLElement ? document.activeElement : null
  stack.push()
  window.addEventListener('keydown', onWindowKeydown)
  input.value?.focus()
})

onBeforeUnmount(() => {
  clearTimeout(timer)
  window.removeEventListener('keydown', onWindowKeydown)
  stack.pop()
  restore?.focus()
})
</script>

<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-50 flex justify-center bg-black/50 px-4 pt-[10vh] text-ink" @click.self="emit('close')">
      <div
        role="dialog"
        aria-modal="true"
        :aria-label="t('webui.admin.admin_search.label')"
        class="flex max-h-[70vh] w-full max-w-[640px] flex-col self-start overflow-hidden rounded-tile bg-surface shadow-dock"
      >
        <div class="flex h-16 shrink-0 items-center gap-3 border-b border-line px-5">
          <AppIcon name="search-outline" :size="20" class="text-mute" />
          <input
            ref="input"
            v-model="term"
            type="text"
            enterkeyhint="go"
            autocomplete="off"
            spellcheck="false"
            role="combobox"
            aria-autocomplete="list"
            aria-controls="admin-search-results"
            :aria-expanded="results.length > 0"
            :aria-activedescendant="results.length ? `admin-search-${active}` : undefined"
            :placeholder="t('webui.admin.admin_search.placeholder')"
            class="h-full min-w-0 flex-1 bg-transparent text-body-lg outline-none placeholder:text-mute"
            @keydown="onKeydown"
          />
          <button
            type="button"
            :aria-label="t('webui.admin.admin_search.close')"
            class="flex size-9 shrink-0 items-center justify-center rounded-full hover:bg-tile"
            @click="emit('close')"
          >
            <AppIcon name="close-outline" :size="22" />
          </button>
        </div>

        <div
          id="admin-search-results"
          role="listbox"
          :aria-label="t('webui.admin.admin_search.results')"
          class="min-h-0 flex-1 overflow-y-auto p-2"
        >
          <div v-for="group in groups" :key="group.name" role="group" :aria-label="group.name" class="pb-1">
            <div class="px-3 pt-2 pb-1 text-micro font-semibold tracking-[0.06em] text-mute uppercase">
              {{ group.name }}
            </div>
            <div
              v-for="{ result, index } in group.items"
              :id="`admin-search-${index}`"
              :key="result.id"
              role="option"
              :aria-selected="index === active"
              class="flex min-h-12 cursor-pointer items-center gap-3 rounded-2xl px-3 py-2 aria-selected:bg-tile"
              @mousemove="active = index"
              @click="go(result)"
            >
              <Avatar v-if="result.avatar !== undefined" :src="result.avatar" :name="result.label" :size="32" />
              <img
                v-else-if="result.thumb"
                :src="result.thumb"
                alt=""
                class="size-8 shrink-0 rounded-lg bg-tile object-cover"
              />
              <span v-else class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-tile">
                <AppIcon :name="result.icon ?? 'document-text-outline'" :size="18" />
              </span>
              <span class="flex min-w-0 flex-1 flex-col">
                <span class="truncate text-[15px] font-semibold">
                  <EmojiText :text="result.label" :emojis="result.emojis" />
                </span>
                <span v-if="result.sub" class="truncate text-caption text-mute">{{ result.sub }}</span>
              </span>
            </div>
          </div>
          <p v-if="searching && !remote.length" class="px-3 py-4 text-small text-mute">
            {{ t('webui.common.searching') }}
          </p>
          <p v-if="empty" class="px-3 py-4 text-small text-mute">
            {{ t('webui.admin.admin_search.no_match', { term: term.trim() }) }}
          </p>
        </div>

        <div class="flex shrink-0 flex-wrap gap-x-4 gap-y-1 border-t border-line px-5 py-3 text-caption text-mute">
          <span>{{ t('webui.admin.admin_search.hint_move') }}</span>
          <span>{{ t('webui.admin.admin_search.hint_open') }}</span>
          <span>{{ t('webui.admin.admin_search.hint_close') }}</span>
          <span class="sm:ml-auto">{{ t('webui.admin.admin_search.hint_lookup') }}</span>
        </div>
      </div>
    </div>
  </Teleport>
</template>
