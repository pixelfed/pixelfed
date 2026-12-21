<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useAdminNetworks, useNetworkCountries } from '@/composables/useAdminPeople'
import { formatCount } from '@/utils/format'

interface Option {
  value: string
  title: string
  label: string
  count: number | null
}

const props = defineProps<{
  kind: 'network' | 'country'
}>()

const emit = defineEmits<{
  pick: [value: string]
  close: []
}>()

const { t } = useI18n()
const input = ref<HTMLInputElement | null>(null)
const term = ref('')
const query = ref('')
let timer: ReturnType<typeof setTimeout> | undefined

const isNetwork = computed(() => props.kind === 'network')
const networks = useAdminNetworks(() => ({ range: 'all', q: query.value, page: 1, limit: 8 }), isNetwork)
const countries = useNetworkCountries(query, () => !isNetwork.value)

const typedAsn = computed(() => {
  const match = term.value.trim().match(/^(?:as)?\s*(\d{1,10})$/i)
  return match ? String(Number(match[1])) : null
})

const typedCountry = computed(() => {
  const value = term.value.trim()
  return /^[a-z]{2}$/i.test(value) ? value.toUpperCase() : null
})

const options = computed<Option[]>(() => {
  if (isNetwork.value) {
    const rows: Option[] = (networks.data.value?.data ?? []).map((row) => ({
      value: String(row.asn),
      title: `AS${row.asn}`,
      label: row.label ?? t('webui.admin.user_filter_picker.unknown_organization'),
      count: row.total,
    }))
    const asn = typedAsn.value
    if (asn && Number(asn) > 0 && !rows.some((row) => row.value === asn)) {
      rows.unshift({
        value: asn,
        title: `AS${asn}`,
        label: t('webui.admin.user_filter_picker.no_accounts_network'),
        count: null,
      })
    }
    return rows
  }
  const rows: Option[] = (countries.data.value?.data ?? []).map((row) => ({
    value: row.code,
    title: row.code,
    label: row.name ?? row.code,
    count: row.total,
  }))
  const code = typedCountry.value
  if (code && !rows.some((row) => row.value === code)) {
    rows.unshift({
      value: code,
      title: code,
      label: t('webui.admin.user_filter_picker.no_accounts_country'),
      count: null,
    })
  }
  return rows
})

const title = computed(() =>
  isNetwork.value
    ? t('webui.admin.user_filter_picker.title_network')
    : t('webui.admin.user_filter_picker.title_country'),
)
const loading = computed(() =>
  isNetwork.value ? networks.isPending.value || networks.isFetching.value : countries.isPending.value,
)

watch(term, (value) => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    query.value = value.trim()
  }, 200)
})

onMounted(async () => {
  await nextTick()
  input.value?.focus()
})

onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <ModalShell :label="title" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">
          {{ title }}
        </h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-3 px-5 py-4">
        <label
          class="flex h-11 items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink"
        >
          <AppIcon name="search-outline" :size="18" />
          <span class="sr-only">
            {{
              isNetwork
                ? t('webui.admin.user_filter_picker.search_networks')
                : t('webui.admin.user_filter_picker.search_countries')
            }}
          </span>
          <input
            ref="input"
            v-model="term"
            type="text"
            autocomplete="off"
            spellcheck="false"
            :placeholder="
              isNetwork
                ? t('webui.admin.user_filter_picker.placeholder_network')
                : t('webui.admin.user_filter_picker.placeholder_country')
            "
            class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
            @keydown.enter.prevent="options[0] && emit('pick', options[0].value)"
          />
        </label>
        <ul class="m-0 flex min-h-[120px] list-none flex-col overflow-y-auto p-0" :aria-busy="loading">
          <li v-for="option in options" :key="option.value">
            <button
              type="button"
              class="flex w-full items-center gap-3 rounded-[14px] px-3 py-2.5 text-left hover:bg-tile focus-visible:bg-tile"
              @click="emit('pick', option.value)"
            >
              <span class="w-[84px] shrink-0 font-semibold tabular-nums">{{ option.title }}</span>
              <span class="min-w-0 flex-1 truncate text-ink-soft">{{ option.label }}</span>
              <span v-if="option.count !== null" class="shrink-0 text-small text-mute tabular-nums">
                {{
                  t('webui.admin.user_filter_picker.account_count', { count: formatCount(option.count) }, option.count)
                }}
              </span>
            </button>
          </li>
          <li v-if="!loading && !options.length" class="px-3 py-6 text-center text-body text-mute">
            {{
              term.trim()
                ? t('webui.admin.user_filter_picker.no_match', { term: term.trim() })
                : isNetwork
                  ? t('webui.admin.user_filter_picker.empty_network')
                  : t('webui.admin.user_filter_picker.empty_country')
            }}
          </li>
          <li v-if="loading && !options.length" class="flex flex-col gap-1" aria-hidden="true">
            <span v-for="n in 4" :key="n" class="h-11 rounded-[14px] bg-tile" />
          </li>
        </ul>
        <p class="text-caption text-mute">
          {{
            isNetwork
              ? t('webui.admin.user_filter_picker.order_network')
              : t('webui.admin.user_filter_picker.order_country')
          }}
        </p>
      </div>
    </div>
  </ModalShell>
</template>
