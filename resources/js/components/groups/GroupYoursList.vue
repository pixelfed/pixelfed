<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import { useDebounced } from '@/composables/useDebounced'
import { useMarkGroupsSeen, useYourGroups } from '@/composables/useGroups'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useLayout } from '@/composables/useLayout'
import type { YourGroup } from '@/types/groups'
import { formatCount, timeAgo } from '@/utils/format'
import { groupRoute, membershipLabel, roleLabel } from '@/utils/groups'
const { t } = useI18n()

defineProps<{
  canCreate: boolean
}>()

const { isCompact } = useLayout()
const search = ref('')
const debounced = useDebounced(search, 300)
const term = computed(() => {
  const value = debounced.value.trim()
  return value.length >= 2 ? value : ''
})
const yours = useYourGroups(term)
const markSeen = useMarkGroupsSeen()
const sentinel = ref<HTMLElement | null>(null)

const list = computed(() => yours.data.value?.pages.flatMap((page) => page.data) ?? [])
const fresh = computed(() =>
  list.value
    .filter((group) => group.activity.new_posts > 0)
    .toSorted((a, b) => (b.activity.last_post_at ?? '').localeCompare(a.activity.last_post_at ?? '')),
)
const quiet = computed(() => list.value.filter((group) => group.activity.new_posts === 0))
const avatar = computed(() => (isCompact.value ? 48 : 56))

useInfiniteScroll(sentinel, () => {
  if (yours.hasNextPage.value && !yours.isFetchingNextPage.value) {
    yours.fetchNextPage()
  }
})

function count(group: YourGroup): string {
  return t('webui.groups.group_yours_list.count_new', { count: group.activity.more ? '99+' : group.activity.new_posts })
}

function poster(group: YourGroup): string {
  const account = group.activity.last_account
  const name = account ? account.display_name || account.username : t('webui.groups.group_yours_list.someone')
  return t('webui.groups.group_yours_list.posted_ago', { name, time: timeAgo(group.activity.last_post_at) })
}

function about(group: YourGroup): string {
  const members = t(
    'webui.groups.group_yours_list.member_count',
    { count: formatCount(group.member_count) },
    group.member_count,
  )
  return group.remote
    ? `${group.remote.host} · ${members}`
    : `${t('webui.groups.group_yours_list.membership_group', { membership: membershipLabel(group.membership) })} · ${members}`
}

function active(group: YourGroup): string {
  return group.last_active_at
    ? t('webui.groups.group_yours_list.active_ago', { time: timeAgo(group.last_active_at) })
    : ''
}

function role(group: YourGroup): string {
  return group.self?.role && group.self.role !== 'member' ? roleLabel(group.self.role) : ''
}

const heading = 'font-display text-[17px] font-bold tracking-[-0.02em]'
const row = 'group/row flex items-center gap-3.5 border-b border-line py-3 dock:gap-3 dock:py-2.5'
const chip =
  'inline-flex h-[22px] shrink-0 items-center rounded-full bg-tile px-2 text-[12px] font-semibold text-ink-soft'
</script>

<template>
  <div class="mx-auto flex w-full max-w-[680px] flex-col gap-5" data-your-groups>
    <label
      class="flex h-12 items-center gap-2.5 rounded-full bg-tile px-4 has-[:focus-visible]:ring-[1.5px] has-[:focus-visible]:ring-ink"
    >
      <AppIcon name="search-outline" :size="18" class="shrink-0 text-ink-soft" />
      <span class="sr-only">{{ t('webui.groups.group_yours_list.search_label') }}</span>
      <input
        v-model="search"
        type="search"
        :placeholder="t('webui.groups.group_yours_list.search_label')"
        autocomplete="off"
        class="h-full min-w-0 flex-1 bg-transparent text-[15px] outline-none placeholder:text-mute [&::-webkit-search-cancel-button]:hidden"
        data-your-groups-search
      />
      <button
        v-if="search"
        type="button"
        class="flex size-8 shrink-0 items-center justify-center rounded-full text-mute hover:bg-screen hover:text-ink"
        :aria-label="t('webui.common.clear_search')"
        @click="search = ''"
      >
        <AppIcon name="close" :size="16" />
      </button>
    </label>

    <div v-if="yours.isPending.value" class="flex flex-col gap-3" aria-busy="true">
      <div v-for="index in 5" :key="index" class="flex items-center gap-3.5">
        <span class="size-14 shrink-0 rounded-[17px] bg-tile" />
        <span class="flex flex-1 flex-col gap-2">
          <span class="h-3.5 w-2/5 rounded bg-tile" />
          <span class="h-3 w-3/5 rounded bg-tile" />
        </span>
      </div>
    </div>

    <p v-else-if="yours.isError.value" class="py-10 text-center text-mute">
      {{ t('webui.groups.group_yours_list.load_failed') }}
    </p>

    <div
      v-else-if="list.length === 0 && term"
      class="flex flex-col items-center gap-2 rounded-tile bg-tile px-6 py-12 text-center"
      data-your-groups-nomatch
    >
      <p class="font-semibold">{{ t('webui.groups.group_yours_list.no_match_title', { term }) }}</p>
      <p class="text-small text-pretty text-mute">{{ t('webui.groups.group_yours_list.no_match_hint') }}</p>
      <RouterLink
        :to="{ name: 'groups', query: { q: term } }"
        class="mt-2 inline-flex h-touch items-center rounded-full bg-surface px-[18px] text-[15px] font-semibold shadow-[inset_0_0_0_1px_var(--color-edge)] dark:bg-screen"
      >
        {{ t('webui.groups.group_yours_list.search_all') }}
      </RouterLink>
    </div>

    <div
      v-else-if="list.length === 0"
      class="flex flex-col items-center gap-2 rounded-tile bg-tile px-6 py-12 text-center"
      data-your-groups-empty
    >
      <AppIcon name="people-outline" :size="32" class="text-mute" />
      <p class="font-semibold">{{ t('webui.groups.group_yours_list.empty_title') }}</p>
      <p class="max-w-[300px] text-small text-pretty text-mute">
        {{ t('webui.groups.group_yours_list.empty_hint') }}
      </p>
      <div class="mt-2 flex gap-2">
        <RouterLink
          :to="{ name: 'groupsDiscover' }"
          class="inline-flex h-touch items-center rounded-full bg-ink px-[18px] text-[15px] font-semibold text-bg"
        >
          {{ t('webui.groups.group_yours_list.discover') }}
        </RouterLink>
        <RouterLink
          v-if="canCreate"
          :to="{ name: 'groupsCreate' }"
          class="inline-flex h-touch items-center rounded-full bg-surface px-[18px] text-[15px] font-semibold shadow-[inset_0_0_0_1px_var(--color-edge)] dark:bg-screen"
        >
          {{ t('webui.groups.group_yours_list.create') }}
        </RouterLink>
      </div>
    </div>

    <template v-else>
      <section v-if="fresh.length" aria-labelledby="your-groups-new" class="flex flex-col" data-your-groups-new>
        <div class="mb-1 flex h-8 items-center justify-between">
          <h2 id="your-groups-new" :class="heading">{{ t('webui.groups.group_yours_list.new_posts') }}</h2>
          <button
            v-if="!term"
            type="button"
            class="h-8 px-1 text-small font-semibold text-accent disabled:opacity-40"
            :disabled="markSeen.isPending.value"
            data-your-groups-seen
            @click="markSeen.mutate()"
          >
            {{ t('webui.groups.group_yours_list.mark_seen') }}
          </button>
        </div>
        <ul class="flex flex-col">
          <li v-for="group in fresh" :key="group.id">
            <RouterLink :to="groupRoute(group.id)" :class="row" :data-your-group="group.id">
              <span class="relative shrink-0">
                <GroupAvatar :src="group.avatar" :name="group.name" :size="avatar" />
                <span
                  aria-hidden="true"
                  class="absolute -top-[3px] -right-[3px] size-3.5 rounded-full border-[3px] border-bg bg-accent"
                />
              </span>
              <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                <span class="flex min-w-0 items-center gap-2">
                  <span class="truncate text-[16px] font-bold group-hover/row:underline dock:text-[15px]">
                    {{ group.name }}
                  </span>
                  <span v-if="role(group) && !isCompact" :class="chip">{{ role(group) }}</span>
                </span>
                <span class="flex min-w-0 items-center gap-1 text-small text-ink-soft">
                  <AppIcon v-if="group.remote" name="globe-outline" :size="12" class="shrink-0" />
                  <span class="truncate">
                    <template v-if="group.remote">{{ group.remote.host }} ·</template>
                    {{ poster(group) }}
                  </span>
                </span>
              </span>
              <span
                class="inline-flex h-7 shrink-0 items-center rounded-full bg-accent px-[11px] text-[13px] font-bold text-on-accent"
                data-your-group-count
              >
                {{ count(group) }}
              </span>
            </RouterLink>
          </li>
        </ul>
      </section>

      <section v-if="quiet.length" aria-labelledby="your-groups-quiet" class="flex flex-col" data-your-groups-quiet>
        <h2 id="your-groups-quiet" :class="[heading, 'mb-1 flex h-8 items-center']">
          {{
            fresh.length || term
              ? t('webui.groups.group_yours_list.caught_up')
              : t('webui.groups.group_yours_list.all_caught_up')
          }}
        </h2>
        <ul class="flex flex-col">
          <li v-for="group in quiet" :key="group.id">
            <RouterLink :to="groupRoute(group.id)" :class="row" :data-your-group="group.id">
              <GroupAvatar :src="group.avatar" :name="group.name" :size="avatar" />
              <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                <span class="flex min-w-0 items-center gap-2">
                  <span class="truncate text-[16px] font-semibold group-hover/row:underline dock:text-[15px]">
                    {{ group.name }}
                  </span>
                  <span v-if="role(group) && !isCompact" :class="chip">{{ role(group) }}</span>
                </span>
                <span class="flex min-w-0 items-center gap-1 text-small text-mute">
                  <AppIcon v-if="group.remote" name="globe-outline" :size="12" class="shrink-0" />
                  <span class="truncate">{{ isCompact ? active(group) || about(group) : about(group) }}</span>
                </span>
              </span>
              <span v-if="!isCompact" class="shrink-0 text-small text-mute">{{ active(group) }}</span>
            </RouterLink>
          </li>
        </ul>
      </section>
    </template>

    <div ref="sentinel" class="h-px" />
  </div>
</template>
