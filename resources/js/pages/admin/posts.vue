<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import AdminMediaPreview from '@/components/admin/AdminMediaPreview.vue'
import BlockedMediaModal from '@/components/admin/BlockedMediaModal.vue'
import FormField from '@/components/FormField.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { usePost, usePostAction, usePosts } from '@/composables/useAdminContent'
import { useBlockPostMedia } from '@/composables/useAdminTools'
import { getErrorMessage } from '@/lib/http'
import type { AdminPostTile, PostAction, PostFilter } from '@/types/admin'
import { compactNumber } from '@/utils/admin'
import { secondaryButton, textareaClass, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'
const { t } = useI18n()

const FILTERS = computed<{ key: PostFilter; label: string }[]>(() => [
  { key: 'all', label: t('webui.common.all') },
  { key: 'local', label: t('webui.admin.posts.filter_local') },
  { key: 'remote', label: t('webui.admin.posts.filter_remote') },
  { key: 'photos', label: t('webui.common.photos') },
  { key: 'videos', label: t('webui.admin.posts.filter_videos') },
  { key: 'sensitive', label: t('webui.admin.posts.filter_sensitive') },
])

const VISIBILITY = computed<Record<string, string>>(() => ({
  public: t('webui.common.public'),
  unlisted: t('webui.admin.posts.visibility_unlisted'),
  private: t('webui.admin.posts.visibility_private'),
  direct: t('webui.admin.posts.visibility_direct'),
}))

const route = useRoute()
const router = useRouter()
const { can } = useAdminSession()

const filter = computed<PostFilter>(() => {
  const value = route.query.filter
  return typeof value === 'string' && FILTERS.value.some((f) => f.key === value) ? (value as PostFilter) : 'all'
})
const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''))

const list = usePosts(filter, q)
const act = usePostAction()

const tiles = computed<AdminPostTile[]>(() => list.data.value?.pages.flatMap((page) => page.data) ?? [])
const first = computed(() => list.data.value?.pages[0] ?? null)
const stats = computed(() => first.value?.stats ?? null)
const searchLabel = computed(() => first.value?.meta.search ?? null)
const requestedId = computed(() => (typeof route.query.id === 'string' ? route.query.id : null))
const selectedId = computed(() => requestedId.value ?? tiles.value[0]?.id ?? null)
const detail = usePost(selectedId)
const post = computed(() => (detail.data.value?.id === selectedId.value ? detail.data.value : null))

const search = ref(q.value)
const notice = ref('')
const actionError = ref('')
const removing = ref(false)
const removeError = ref('')
const asideEl = ref<HTMLElement | null>(null)
let searchTimer: ReturnType<typeof setTimeout> | undefined
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const canAct = computed(() => can('posts'))
const blockMedia = useBlockPostMedia()
const blockedOpen = ref(route.query.blocked === '1')
const blocking = ref(false)
const blockNote = ref('')
const blockError = ref('')
const canBlock = computed(() => {
  const p = post.value
  return !!p && canAct.value && !p.protected && p.media_hashes.total > p.media_hashes.blocked
})
const allBlocked = computed(() => {
  const p = post.value
  return !!p && p.media_hashes.total > 0 && p.media_hashes.blocked >= p.media_hashes.total
})

const statTiles = computed(() => {
  const s = stats.value
  if (!s) {
    return []
  }
  return [
    { label: t('webui.admin.posts.tile_local'), value: compactNumber(s.local), dark: true },
    { label: t('webui.admin.posts.tile_today'), value: compactNumber(s.today) },
    {
      label: t('webui.admin.posts.tile_remote'),
      value:
        s.remote == null
          ? t('webui.admin.posts.unknown')
          : t('webui.admin.posts.tile_remote_about', { count: compactNumber(s.remote) }),
    },
    {
      label: t('webui.admin.posts.tile_sensitive'),
      value: s.sensitive_share == null ? t('webui.admin.posts.tile_sensitive_none') : `${s.sensitive_share}%`,
      hint: t('webui.admin.posts.tile_sensitive_hint'),
    },
  ]
})

const facts = computed(() => {
  const p = post.value
  if (!p) {
    return []
  }
  const media = p.video
    ? p.media.length > 1
      ? t('webui.admin.posts.media_with_video', { count: formatCount(p.media.length) })
      : t('webui.common.video')
    : t('webui.admin.posts.media_photos', { count: formatCount(p.media.length) }, p.media.length)
  const out = [
    {
      label: t('webui.admin.posts.fact_posted'),
      value: p.created_at ? timeAgo(p.created_at) : t('webui.admin.posts.unknown'),
    },
    { label: t('webui.admin.posts.fact_visibility'), value: VISIBILITY.value[p.visibility] ?? p.visibility },
    { label: t('webui.common.likes'), value: formatCount(p.likes) },
    { label: t('webui.common.comments'), value: formatCount(p.comments) },
    { label: t('webui.admin.posts.fact_shares'), value: formatCount(p.shares) },
    { label: t('webui.admin.posts.fact_media'), value: media },
  ]
  if (p.reports) {
    out.push({ label: t('webui.admin.posts.fact_reports'), value: formatCount(p.reports) })
  }
  return out
})

const removeCopy = computed(() => {
  const p = post.value
  if (!p) {
    return ''
  }
  return p.local
    ? t('webui.admin.posts.remove_body_local')
    : t('webui.admin.posts.remove_body_remote', { server: p.server ?? t('webui.admin.posts.its_own_server') })
})

function setQuery(patch: Record<string, string | null>) {
  const query: Record<string, string> = {}
  for (const [key, value] of Object.entries({ ...route.query, ...patch })) {
    if (typeof value === 'string' && value !== '') {
      query[key] = value
    }
  }
  router.replace({ query })
}

function openBlock() {
  blockNote.value = ''
  blockError.value = ''
  blocking.value = true
}

function confirmBlock() {
  const p = post.value
  if (!p || blockMedia.isPending.value) {
    return
  }
  blockError.value = ''
  blockMedia.mutate(
    { id: p.id, note: blockNote.value.trim() || null },
    {
      onSuccess: (result) => {
        blocking.value = false
        showNotice(t('webui.admin.posts.notice_blocked', { count: formatCount(result.blocked) }, result.blocked))
      },
      onError: (error) => (blockError.value = getErrorMessage(error, t('webui.admin.posts.block_failed'))),
    },
  )
}

function closeBlocked() {
  blockedOpen.value = false
  const url = new URL(window.location.href)
  if (url.searchParams.has('blocked')) {
    url.searchParams.delete('blocked')
    window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash)
  }
}

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function select(tile: AdminPostTile) {
  setQuery({ id: tile.id })
  if (window.matchMedia('(max-width: 1023px)').matches) {
    nextTick(() => asideEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' }))
  }
}

function badges(tile: AdminPostTile): string[] {
  const out: string[] = []
  if (tile.media_count > 1) {
    out.push(String(tile.media_count))
  }
  if (tile.video) {
    out.push(t('webui.common.video'))
  }
  if (tile.sensitive) {
    out.push(t('webui.admin.posts.badge_cw'))
  }
  return out
}

function tileLabel(tile: AdminPostTile): string {
  const acct = tile.acct ?? t('webui.admin.posts.acct_unknown')
  const count = tile.media_count
  if (tile.video) {
    return t(tile.sensitive ? 'webui.admin.posts.tile_video_cw' : 'webui.admin.posts.tile_video', { acct })
  }
  if (count > 1) {
    return t(tile.sensitive ? 'webui.admin.posts.tile_album_cw' : 'webui.admin.posts.tile_album', { count, acct })
  }
  return t(tile.sensitive ? 'webui.admin.posts.tile_photo_cw' : 'webui.admin.posts.tile_photo', { acct })
}

function run(action: PostAction) {
  const p = post.value
  if (!p || act.isPending.value) {
    return
  }
  actionError.value = ''
  removeError.value = ''
  const index = tiles.value.findIndex((tile) => tile.id === p.id)
  const next = tiles.value[index + 1]?.id ?? tiles.value[index - 1]?.id ?? null
  act.mutate(
    { id: p.id, action },
    {
      onSuccess: () => {
        if (action === 'delete') {
          removing.value = false
          showNotice(p.local ? t('webui.admin.posts.notice_removed') : t('webui.admin.posts.notice_removed_remote'))
          setQuery({ id: next })
        } else {
          showNotice(
            action === 'cw' ? t('webui.admin.posts.notice_cw_added') : t('webui.admin.posts.notice_cw_removed'),
          )
        }
      },
      onError: (error) => {
        const message = getErrorMessage(error, t('webui.admin.posts.action_failed'))
        if (action === 'delete') {
          removeError.value = message
        } else {
          actionError.value = message
        }
      },
    },
  )
}

watch(search, (value) => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => setQuery({ q: value.trim() || null, id: null }), 400)
})

watch(q, (value) => {
  if (value !== search.value.trim()) {
    search.value = value
  }
})

watch(selectedId, () => {
  actionError.value = ''
})

onBeforeUnmount(() => {
  clearTimeout(searchTimer)
  clearTimeout(noticeTimer)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-4">
      <div class="flex min-w-0 flex-1 flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          {{ t('webui.common.posts') }}
        </h1>
        <p class="text-body-lg text-ink-soft">{{ t('webui.admin.posts.subtitle') }}</p>
      </div>
      <button v-if="canAct" type="button" :class="secondaryButton" @click="blockedOpen = true">
        {{ t('webui.admin.posts.blocked_images') }}
      </button>
    </div>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" :aria-busy="!stats">
      <template v-if="stats">
        <section
          v-for="tile in statTiles"
          :key="tile.label"
          :aria-label="tile.label"
          class="flex flex-col gap-1.5 rounded-[28px] px-[22px] py-5"
          :class="tile.dark ? 'bg-ink text-bg' : 'bg-tile'"
        >
          <span class="text-small font-semibold opacity-75">{{ tile.label }}</span>
          <span class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
            {{ tile.value }}
          </span>
          <span v-if="tile.hint" class="text-caption opacity-60">{{ tile.hint }}</span>
        </section>
      </template>
      <template v-else>
        <div v-for="n in 4" :key="n" class="h-[92px] rounded-[28px] bg-tile" />
      </template>
    </div>

    <div class="flex flex-col gap-2">
      <div class="flex flex-wrap items-center gap-2.5">
        <label
          class="flex h-11 w-full items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink sm:w-[360px]"
        >
          <AppIcon name="search-outline" :size="18" />
          <span class="sr-only">{{ t('webui.admin.posts.search_label') }}</span>
          <input
            v-model="search"
            type="text"
            autocomplete="off"
            spellcheck="false"
            :placeholder="t('webui.admin.posts.search_placeholder')"
            class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
          />
        </label>
        <div role="group" :aria-label="t('webui.admin.posts.filter_label')" class="flex flex-1 flex-wrap gap-1.5">
          <button
            v-for="f in FILTERS"
            :key="f.key"
            type="button"
            :aria-pressed="filter === f.key"
            class="inline-flex h-9 items-center rounded-full px-3.5 text-small font-semibold"
            :class="filter === f.key ? 'bg-ink text-bg' : 'border border-edge text-ink-soft hover:bg-tile'"
            @click="setQuery({ filter: f.key === 'all' ? null : f.key, id: null })"
          >
            {{ f.label }}
          </button>
        </div>
      </div>
      <p v-if="searchLabel" class="flex flex-wrap items-center gap-x-3 text-small text-ink-soft">
        <span class="font-semibold">{{ searchLabel.text }}</span>
        <button type="button" class="font-semibold text-accent" @click="search = ''">
          {{ t('webui.common.clear_search') }}
        </button>
      </p>
      <p v-else-if="!q" class="text-small text-mute">
        {{ t('webui.admin.posts.search_hint', { count: stats?.caption_days ?? 7 }) }}
      </p>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="list.isError.value && !tiles.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.posts.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else class="flex flex-wrap items-start gap-5">
      <div class="flex min-w-0 flex-[2_1_560px] flex-col gap-3">
        <div
          v-if="list.isPending.value"
          class="grid grid-cols-3 gap-1.5 sm:grid-cols-[repeat(auto-fill,minmax(140px,1fr))]"
          aria-busy="true"
        >
          <div v-for="n in 20" :key="n" class="aspect-square rounded-[14px] bg-tile" />
        </div>
        <div v-else-if="!tiles.length" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
          <span class="font-display text-title">{{ t('webui.admin.posts.empty_title') }}</span>
          <span class="text-body text-mute">
            {{ q || filter !== 'all' ? t('webui.admin.posts.empty_filtered') : t('webui.admin.posts.empty_body') }}
          </span>
        </div>
        <ul
          v-else
          :aria-label="t('webui.common.posts')"
          class="m-0 grid list-none grid-cols-3 gap-1.5 p-0 sm:grid-cols-[repeat(auto-fill,minmax(140px,1fr))]"
          :aria-busy="list.isFetching.value"
        >
          <li v-for="tile in tiles" :key="tile.id">
            <button
              type="button"
              class="relative block aspect-square w-full overflow-hidden rounded-[14px] bg-tile"
              :class="tile.id === selectedId ? 'ring-3 ring-ink ring-offset-3 ring-offset-bg' : ''"
              :aria-pressed="tile.id === selectedId"
              :aria-label="tileLabel(tile)"
              @click="select(tile)"
            >
              <img
                v-if="tile.preview"
                :src="tile.preview"
                alt=""
                loading="lazy"
                class="size-full object-cover"
                :class="tile.sensitive ? 'scale-110 blur-xl' : ''"
              />
              <span class="absolute top-2 right-2 flex flex-wrap justify-end gap-1">
                <span
                  v-for="badge in badges(tile)"
                  :key="badge"
                  class="inline-flex h-[22px] items-center rounded-full bg-white px-2 text-[11px] font-bold text-[#111113]"
                >
                  {{ badge }}
                </span>
              </span>
              <span
                v-if="!tile.local"
                class="absolute bottom-2 left-2 max-w-[calc(100%-16px)] truncate rounded-full bg-white/85 px-2 py-0.5 text-[11px] font-semibold text-[#111113]"
              >
                {{ tile.acct?.split('@')[1] ?? t('webui.admin.posts.filter_remote') }}
              </span>
            </button>
          </li>
        </ul>
        <button
          v-if="list.hasNextPage.value"
          type="button"
          :class="textButton"
          class="self-center"
          :disabled="list.isFetchingNextPage.value"
          @click="list.fetchNextPage()"
        >
          {{ list.isFetchingNextPage.value ? t('webui.common.loading') : t('webui.common.show_more') }}
        </button>
      </div>

      <aside
        ref="asideEl"
        aria-labelledby="post-account"
        class="flex w-full min-w-0 scroll-mt-4 flex-col gap-4 rounded-[32px] bg-tile p-5 lg:sticky lg:top-4 lg:flex-[1_1_320px]"
      >
        <template v-if="post">
          <AdminMediaPreview :media="post.media" :sensitive="post.sensitive" aspect="aspect-square" />
          <div class="flex items-center gap-2.5">
            <Avatar :src="post.account?.avatar ?? null" :name="post.account?.acct ?? ''" :size="36" />
            <span class="flex min-w-0 flex-col leading-[1.3]">
              <RouterLink
                v-if="post.user_id && can('users.view')"
                id="post-account"
                :to="{ name: 'adminUser', params: { id: post.user_id } }"
                class="truncate font-semibold"
              >
                @{{ post.account?.acct }}
              </RouterLink>
              <a
                v-else
                id="post-account"
                :href="post.account?.url ?? undefined"
                target="_blank"
                rel="noopener"
                class="truncate font-semibold"
              >
                @{{ post.account?.acct ?? t('webui.admin.posts.acct_unknown') }}
              </a>
              <span class="text-small text-mute">
                {{
                  post.local
                    ? t('webui.admin.posts.account_local')
                    : t('webui.admin.posts.account_from', { server: post.server })
                }}
              </span>
            </span>
          </div>
          <p v-if="post.spoiler_text" class="m-0 rounded-[14px] bg-surface px-3.5 py-2.5 text-small font-semibold">
            {{ t('webui.admin.posts.cw_prefix') }}
            <EmojiText :text="post.spoiler_text" :emojis="post.emojis" />
          </p>
          <p v-if="post.text" class="m-0 text-[15px] break-words whitespace-pre-line">
            <EmojiText :text="post.text" :emojis="post.emojis" />
          </p>
          <p v-else class="m-0 text-[15px] text-mute">{{ t('webui.admin.posts.no_caption') }}</p>
          <dl class="m-0 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-[14px]">
            <template v-for="fact in facts" :key="fact.label">
              <dt class="text-mute">{{ fact.label }}</dt>
              <dd class="m-0 text-right font-semibold">{{ fact.value }}</dd>
            </template>
          </dl>
          <p v-if="post.protected" class="m-0 rounded-[14px] bg-surface px-3.5 py-2.5 text-small text-ink-soft">
            {{ post.protected }}
          </p>
          <div v-else-if="canAct" class="flex flex-wrap gap-2">
            <button
              type="button"
              class="h-11 flex-auto rounded-full bg-surface px-[18px] font-semibold hover:bg-screen disabled:opacity-40"
              :disabled="act.isPending.value"
              @click="run(post.sensitive ? 'uncw' : 'cw')"
            >
              {{ post.sensitive ? t('webui.admin.posts.remove_warning') : t('webui.admin.posts.add_warning') }}
            </button>
            <button
              type="button"
              class="h-11 flex-auto rounded-full bg-ink px-[18px] font-semibold text-bg disabled:opacity-40"
              :disabled="act.isPending.value"
              @click="((removeError = ''), (removing = true))"
            >
              {{ t('webui.admin.posts.remove_post') }}
            </button>
          </div>
          <p v-if="actionError" class="-mt-2 text-small text-like" role="alert">{{ actionError }}</p>
          <p v-if="allBlocked" class="m-0 -mt-1 text-center text-small text-mute">
            {{
              post.media_hashes.total === 1
                ? t('webui.admin.posts.all_blocked_one')
                : t('webui.admin.posts.all_blocked_many')
            }}
          </p>
          <div class="flex flex-wrap justify-center gap-x-5">
            <button v-if="canBlock" type="button" :class="textButton" @click="openBlock">
              {{ post.media_hashes.total === 1 ? t('webui.admin.posts.block_one') : t('webui.admin.posts.block_many') }}
            </button>
            <a v-if="post.url" :href="post.url" target="_blank" rel="noopener" :class="textButton">
              {{ t('webui.common.open_post') }}
            </a>
            <RouterLink v-if="post.reports && can('reports')" :to="{ name: 'adminReports' }" :class="textButton">
              {{ t('webui.admin.posts.fact_reports') }}
            </RouterLink>
          </div>
        </template>
        <div v-else-if="detail.isError.value" class="flex flex-col gap-1 p-2">
          <p class="font-semibold">{{ t('webui.admin.posts.detail_failed') }}</p>
          <p class="text-body text-mute">{{ getErrorMessage(detail.error.value) }}</p>
          <button type="button" :class="textButton" class="self-start" @click="setQuery({ id: null })">
            {{ t('webui.admin.posts.back_to_newest') }}
          </button>
        </div>
        <div v-else-if="selectedId" class="flex flex-col gap-4" aria-busy="true">
          <div class="aspect-square rounded-[20px] bg-screen" />
          <div class="h-9 w-40 rounded-full bg-screen" />
          <div class="h-24 rounded-[14px] bg-screen" />
        </div>
        <p v-else id="post-account" class="p-2 text-body text-mute">{{ t('webui.admin.posts.pick_prompt') }}</p>
      </aside>
    </div>

    <ConfirmModal
      v-if="removing && post"
      :title="post.local ? t('webui.admin.posts.remove_title_local') : t('webui.admin.posts.remove_title_remote')"
      :body="removeCopy"
      :confirm-label="t('webui.common.remove')"
      :pending-label="t('webui.common.removing')"
      tone="danger"
      :pending="act.isPending.value"
      :error="removeError"
      @confirm="run('delete')"
      @close="removing = false"
    />
    <ConfirmModal
      v-if="blocking && post"
      :title="post.media_hashes.total === 1 ? t('webui.admin.posts.block_one') : t('webui.admin.posts.block_many')"
      :body="
        post.media_hashes.total === 1 ? t('webui.admin.posts.block_body_one') : t('webui.admin.posts.block_body_many')
      "
      :confirm-label="t('webui.common.block')"
      :pending-label="t('webui.common.blocking')"
      tone="danger"
      :pending="blockMedia.isPending.value"
      :error="blockError"
      @confirm="confirmBlock"
      @close="blocking = false"
    >
      <FormField :label="t('webui.admin.posts.block_note_label')" for="block-note">
        <textarea id="block-note" v-model="blockNote" rows="2" maxlength="500" :class="textareaClass" />
      </FormField>
    </ConfirmModal>
    <BlockedMediaModal v-if="blockedOpen" @close="closeBlocked" />
  </div>
</template>
