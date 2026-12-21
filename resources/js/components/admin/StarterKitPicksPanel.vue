<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import { useStarterKitPicks, useStarterKits } from '@/composables/useAdminContent'
import { getErrorMessage } from '@/lib/http'
import type { AdminStarterKit, StarterKitPick } from '@/types/admin'
import { formatCount } from '@/utils/format'

const MAX = 5

const props = defineProps<{
  picks: StarterKitPick[]
}>()

const { t } = useI18n()
const save = useStarterKitPicks()
const adding = ref(false)
const term = ref('')
const error = ref('')

const search = useStarterKits('all', () => term.value.trim(), 1)
const ids = computed(() => props.picks.map((pick) => pick.id))
const results = computed(() => (search.data.value?.data ?? []).filter((kit) => !ids.value.includes(kit.id)).slice(0, 6))

function blocked(kit: AdminStarterKit): string | null {
  if (kit.hidden) {
    return t('webui.admin.starter_kit_picks_panel.blocked_hidden')
  }
  if (kit.sensitive) {
    return t('webui.common.sensitive')
  }
  if (!kit.discoverable) {
    return t('webui.admin.starter_kit_picks_panel.blocked_unlisted')
  }
  if (kit.people === 0) {
    return t('webui.admin.starter_kit_picks_panel.blocked_empty')
  }
  return null
}

function store(next: string[]) {
  error.value = ''
  save.mutate(next, {
    onError: (failure) => {
      error.value = getErrorMessage(failure, t('webui.admin.starter_kit_picks_panel.save_failed'))
    },
  })
}

function move(index: number, by: number) {
  const next = [...ids.value]
  const [item] = next.splice(index, 1)
  next.splice(index + by, 0, item)
  store(next)
}

function remove(id: string) {
  store(ids.value.filter((item) => item !== id))
}

function add(kit: AdminStarterKit) {
  if (blocked(kit) || ids.value.length >= MAX) {
    return
  }
  store([...ids.value, kit.id])
  adding.value = false
  term.value = ''
}
</script>

<template>
  <section
    class="flex flex-col rounded-[28px] bg-tile p-[22px]"
    aria-labelledby="kit-picks-title"
    data-kit-picks
    :aria-busy="save.isPending.value"
  >
    <h2 id="kit-picks-title" class="text-title">{{ t('webui.admin.starter_kit_picks_panel.title') }}</h2>
    <p class="mt-1 mb-2.5 text-small text-mute">{{ t('webui.admin.starter_kit_picks_panel.intro', { max: MAX }) }}</p>

    <ol class="flex flex-col">
      <li
        v-for="(pick, index) in picks"
        :key="pick.id"
        class="flex items-center gap-2 border-t border-line py-2"
        :data-kit-pick="pick.id"
      >
        <span class="w-5 shrink-0 text-center text-small font-semibold text-mute">{{ index + 1 }}</span>
        <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
          <RouterLink
            :to="{ name: 'starterKit', params: { id: pick.id } }"
            class="truncate text-[14px] font-semibold hover:underline"
          >
            {{ pick.name }}
          </RouterLink>
          <span v-if="pick.blocked" class="text-caption text-like" data-kit-pick-blocked>
            {{ t('webui.admin.starter_kit_picks_panel.not_shown', { reason: pick.blocked }) }}
          </span>
          <span v-else class="truncate text-caption text-mute">
            {{
              pick.owner
                ? t('webui.admin.starter_kit_picks_panel.by_owner_people', {
                    owner: pick.owner,
                    people: t(
                      'webui.admin.starter_kit_picks_panel.people_count',
                      { count: formatCount(pick.people) },
                      pick.people,
                    ),
                  })
                : t(
                    'webui.admin.starter_kit_picks_panel.people_count',
                    { count: formatCount(pick.people) },
                    pick.people,
                  )
            }}
          </span>
        </span>
        <IconButton
          icon="chevron-up"
          :label="t('webui.admin.starter_kit_picks_panel.move_up', { name: pick.name })"
          :size="16"
          :disabled="index === 0 || save.isPending.value"
          class="size-8! disabled:opacity-30"
          @click="move(index, -1)"
        />
        <IconButton
          icon="chevron-down"
          :label="t('webui.admin.starter_kit_picks_panel.move_down', { name: pick.name })"
          :size="16"
          :disabled="index === picks.length - 1 || save.isPending.value"
          class="size-8! disabled:opacity-30"
          @click="move(index, 1)"
        />
        <IconButton
          icon="close"
          :label="t('webui.admin.starter_kit_picks_panel.stop_showing', { name: pick.name })"
          :size="16"
          :disabled="save.isPending.value"
          class="size-8!"
          @click="remove(pick.id)"
        />
      </li>
    </ol>

    <p v-if="!picks.length" class="border-t border-line py-3 text-small text-mute">
      {{ t('webui.admin.starter_kit_picks_panel.empty') }}
    </p>

    <div v-if="adding" class="flex flex-col gap-1.5 border-t border-line pt-3" data-kit-pick-search>
      <label class="flex h-10 items-center gap-2 rounded-full border border-ink bg-surface px-3.5 text-mute">
        <AppIcon name="search-outline" :size="16" />
        <span class="sr-only">{{ t('webui.admin.starter_kit_picks_panel.search_label') }}</span>
        <input
          v-model="term"
          type="text"
          autocomplete="off"
          :placeholder="t('webui.admin.starter_kit_picks_panel.search_placeholder')"
          class="min-w-0 flex-1 bg-transparent text-[14px] text-ink outline-none placeholder:text-mute"
        />
        <IconButton
          icon="close"
          :label="t('webui.admin.starter_kit_picks_panel.stop_adding')"
          :size="15"
          class="-mr-2 size-8!"
          @click="adding = false"
        />
      </label>
      <button
        v-for="kit in results"
        :key="kit.id"
        type="button"
        class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-left hover:bg-hover disabled:cursor-default disabled:opacity-50 disabled:hover:bg-transparent"
        :disabled="!!blocked(kit) || save.isPending.value"
        :data-kit-pick-option="kit.id"
        @click="add(kit)"
      >
        <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
          <span class="truncate text-[14px] font-semibold">{{ kit.name }}</span>
          <span class="truncate text-caption text-mute">
            {{
              t('webui.admin.starter_kit_picks_panel.by_owner_people', {
                owner: kit.owner?.acct ?? t('webui.admin.starter_kit_picks_panel.unknown_owner'),
                people: t(
                  'webui.admin.starter_kit_picks_panel.people_count',
                  { count: formatCount(kit.people) },
                  kit.people,
                ),
              })
            }}
          </span>
        </span>
        <span v-if="blocked(kit)" class="shrink-0 text-caption font-semibold text-mute">{{ blocked(kit) }}</span>
        <AppIcon v-else name="add" :size="18" class="shrink-0" />
      </button>
      <p v-if="search.isFetched.value && !results.length" class="px-2.5 py-2 text-small text-mute">
        {{ t('webui.admin.starter_kit_picks_panel.no_match') }}
      </p>
    </div>

    <button
      v-else-if="picks.length < MAX"
      type="button"
      class="flex items-center gap-1.5 self-start border-t border-line pt-3 text-[14px] font-semibold text-accent"
      :class="picks.length ? '' : 'border-t-0 pt-1'"
      data-kit-pick-add
      @click="adding = true"
    >
      <AppIcon name="add" :size="16" />
      {{ t('webui.admin.starter_kit_picks_panel.add_kit') }}
    </button>

    <p v-if="error" class="pt-2 text-small text-like" role="alert">{{ error }}</p>
  </section>
</template>
