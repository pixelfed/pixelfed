<script setup lang="ts">
import { computed } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import GroupResultRow from '@/components/groups/GroupResultRow.vue'
import { useDebounced } from '@/composables/useDebounced'
import { useGroupSearch } from '@/composables/useGroups'
import { appConfig } from '@/lib/config'
const { t } = useI18n()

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
      <span class="sr-only">{{ t('webui.groups.group_search.search_label') }}</span>
      <input
        v-model="model"
        type="search"
        :placeholder="
          federation
            ? t('webui.groups.group_search.search_placeholder_federated')
            : t('webui.groups.group_search.search_label')
        "
        autocomplete="off"
        class="h-full min-w-0 flex-1 bg-transparent text-[15px] outline-none placeholder:text-mute [&::-webkit-search-cancel-button]:hidden"
        data-group-search
      />
      <button
        v-if="model"
        type="button"
        class="flex size-8 shrink-0 items-center justify-center rounded-full text-mute hover:bg-screen hover:text-ink"
        :aria-label="t('webui.common.clear_search')"
        @click="model = ''"
      >
        <AppIcon name="close" :size="16" />
      </button>
      <button
        v-else-if="federation"
        type="button"
        class="-mr-2 flex h-9 shrink-0 items-center gap-1.5 rounded-full px-2.5 text-small font-semibold text-ink-soft hover:bg-screen hover:text-ink"
        :aria-label="t('webui.groups.group_search.join_label')"
        data-group-remote-join-open
        @click="emit('join')"
      >
        <AppIcon name="globe-outline" :size="16" />
        <span class="dock:hidden" aria-hidden="true">{{ t('webui.groups.group_search.join_text') }}</span>
      </button>
    </label>

    <div v-if="active" class="flex flex-col gap-5" aria-live="polite" data-group-search-results>
      <p v-if="loading" class="text-small text-mute">{{ t('webui.common.searching') }}</p>

      <template v-else>
        <section v-if="remote" class="flex flex-col gap-2.5" aria-labelledby="group-search-remote">
          <h2 id="group-search-remote" class="text-caption font-bold tracking-[0.02em] text-mute uppercase">
            {{
              remote.remote
                ? t('webui.groups.group_search.on_other_server')
                : t('webui.groups.group_search.on_domain', { domain: appConfig.domain })
            }}
          </h2>
          <div class="rounded-[20px] p-3.5 ring-1 ring-line ring-inset">
            <GroupResultRow :group="remote" join />
          </div>
        </section>

        <section v-if="groups.length" class="flex flex-col gap-2" aria-labelledby="group-search-local">
          <h2 id="group-search-local" class="text-caption font-bold tracking-[0.02em] text-mute uppercase">
            {{
              remote
                ? t('webui.groups.group_search.more_on_domain', { domain: appConfig.domain })
                : t('webui.groups.group_search.on_domain', { domain: appConfig.domain })
            }}
          </h2>
          <ul class="flex flex-col gap-1">
            <li v-for="group in groups" :key="group.id" class="py-1.5">
              <GroupResultRow :group="group" />
            </li>
          </ul>
        </section>

        <p v-if="empty && looksRemote" class="text-[15px] text-ink-soft" data-group-search-missing>
          {{ t('webui.groups.group_search.not_found', { term }) }}
        </p>
        <p v-else-if="empty" class="text-[15px] text-ink-soft">{{ t('webui.groups.group_search.no_match') }}</p>

        <I18nT
          v-if="federation && !looksRemote"
          keypath="webui.groups.group_search.remote_hint"
          tag="p"
          scope="global"
          class="text-small text-pretty text-mute"
          data-group-search-hint
        >
          <template #handle>
            <strong class="font-semibold text-ink">!fediverse@lemmy.world</strong>
          </template>
        </I18nT>
      </template>
    </div>
  </div>
</template>
