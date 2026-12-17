<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import GroupResultRow from '@/components/groups/GroupResultRow.vue'
import { useDebounced } from '@/composables/useDebounced'
import { useGroupSearch } from '@/composables/useGroups'
import { appConfig } from '@/lib/config'

withDefaults(
  defineProps<{
    federation?: boolean
  }>(),
  {
    federation: false,
  },
)

const model = defineModel<string>({ required: true })

const emit = defineEmits<{
  join: []
}>()

const debounced = useDebounced(model, 350)
const search = useGroupSearch(debounced)

const term = computed(() => debounced.value.trim())
const active = computed(() => model.value.trim().length >= 2)
const looksRemote = computed(
  () => /^[!@]?[\w.-]+@[\w-]+(\.[\w-]+)+$/.test(term.value) || /^https:\/\//i.test(term.value),
)
const remote = computed(() => search.data.value?.remote ?? null)
const groups = computed(() => search.data.value?.groups ?? [])
const loading = computed(() => active.value && (search.isFetching.value || term.value !== model.value.trim()))
const empty = computed(() => !loading.value && !remote.value && groups.value.length === 0)
</script>

<template>
  <div class="flex flex-col gap-4">
    <label
      class="flex h-12 items-center gap-2.5 rounded-full bg-tile px-4 has-[:focus-visible]:ring-[1.5px] has-[:focus-visible]:ring-ink"
    >
      <AppIcon name="search-outline" :size="18" class="shrink-0 text-ink-soft" />
      <span class="sr-only">Search groups</span>
      <input
        v-model="model"
        type="search"
        :placeholder="federation ? 'Search groups, or paste a handle or link' : 'Search groups'"
        autocomplete="off"
        class="h-full min-w-0 flex-1 bg-transparent text-[15px] outline-none placeholder:text-mute [&::-webkit-search-cancel-button]:hidden"
        data-group-search
      />
      <button
        v-if="model"
        type="button"
        class="flex size-8 shrink-0 items-center justify-center rounded-full text-mute hover:bg-screen hover:text-ink"
        aria-label="Clear search"
        @click="model = ''"
      >
        <AppIcon name="close" :size="16" />
      </button>
      <button
        v-else-if="federation"
        type="button"
        class="-mr-2 flex h-9 shrink-0 items-center gap-1.5 rounded-full px-2.5 text-small font-semibold text-ink-soft hover:bg-screen hover:text-ink"
        aria-label="Join a group on another server"
        data-group-remote-join-open
        @click="emit('join')"
      >
        <AppIcon name="globe-outline" :size="16" />
        <span class="dock:hidden" aria-hidden="true">Join from another server</span>
      </button>
    </label>

    <div v-if="active" class="flex flex-col gap-5" aria-live="polite" data-group-search-results>
      <p v-if="loading" class="text-small text-mute">Searching</p>

      <template v-else>
        <section v-if="remote" class="flex flex-col gap-2.5" aria-labelledby="group-search-remote">
          <h2 id="group-search-remote" class="text-caption font-bold tracking-[0.02em] text-mute uppercase">
            {{ remote.remote ? 'On another server' : `On ${appConfig.domain}` }}
          </h2>
          <div class="rounded-[20px] p-3.5 ring-1 ring-line ring-inset">
            <GroupResultRow :group="remote" join />
          </div>
        </section>

        <section v-if="groups.length" class="flex flex-col gap-2" aria-labelledby="group-search-local">
          <h2 id="group-search-local" class="text-caption font-bold tracking-[0.02em] text-mute uppercase">
            {{ remote ? `More on ${appConfig.domain}` : `On ${appConfig.domain}` }}
          </h2>
          <ul class="flex flex-col gap-1">
            <li v-for="group in groups" :key="group.id" class="py-1.5">
              <GroupResultRow :group="group" />
            </li>
          </ul>
        </section>

        <p v-if="empty && looksRemote" class="text-[15px] text-ink-soft" data-group-search-missing>
          We could not find a group at {{ term }}. Check the handle, or try a link to the group.
        </p>
        <p v-else-if="empty" class="text-[15px] text-ink-soft">No groups match that search.</p>

        <p v-if="federation && !looksRemote" class="text-small text-pretty text-mute" data-group-search-hint>
          Looking for a group on Lemmy, PieFed, Smithereen, Friendica or another Pixelfed server? Search for its handle,
          like
          <strong class="font-semibold text-ink">!fediverse@lemmy.world</strong>
          , or paste a link to it.
        </p>
      </template>
    </div>
  </div>
</template>
