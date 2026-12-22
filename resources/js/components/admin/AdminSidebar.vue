<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import markUrl from '@/assets/pixelfed-mark.png'
import AppIcon from '@/components/AppIcon.vue'
import { useAdminCounts, useAdminSession } from '@/composables/useAdmin'
import { useAdminSidebar } from '@/composables/useAdminSidebar'
import { appConfig } from '@/lib/config'
import { resolveNav, type ResolvedNavItem } from '@/utils/admin'

const props = withDefaults(
  defineProps<{
    mode?: 'rail' | 'sheet'
  }>(),
  {
    mode: 'rail',
  },
)

const emit = defineEmits<{
  navigate: []
}>()

const { t } = useI18n()
const route = useRoute()
const { session } = useAdminSession()
const counts = useAdminCounts()
const sidebar = useAdminSidebar()

const expanded = computed(() => props.mode === 'sheet' || sidebar.open.value)
const sections = computed(() => (session.value ? resolveNav(session.value) : []))
const pinLabel = computed(() =>
  sidebar.pinned.value ? t('webui.admin.admin_sidebar.collapse') : t('webui.admin.admin_sidebar.keep_open'),
)

function count(item: ResolvedNavItem): number {
  return item.count ? (counts.data.value?.[item.count] ?? 0) : 0
}

function isActive(item: ResolvedNavItem): boolean {
  return !!item.route && (route.name === item.route || route.meta.adminNav === item.key)
}

function itemLabel(item: ResolvedNavItem): string {
  const n = count(item)
  return n ? t('webui.admin.admin_sidebar.item_waiting', { label: item.label, count: n }) : item.label
}

function itemClass(item: ResolvedNavItem): string[] {
  return [
    'relative flex h-9 shrink-0 items-center gap-3 rounded-xl text-label hover:bg-tile',
    expanded.value ? 'px-3' : 'w-12 justify-center',
    isActive(item) ? 'bg-tile text-ink' : 'text-ink-soft',
  ]
}
</script>

<template>
  <nav :aria-label="t('webui.common.admin')" class="flex h-full flex-col overflow-x-hidden overflow-y-auto px-3.5 py-5">
    <div class="mb-2 flex h-11 shrink-0 items-center gap-2.5" :class="expanded ? 'pl-[7px]' : 'w-12 justify-center'">
      <img :src="markUrl" alt="" class="size-[34px] shrink-0 dark:invert" />
      <template v-if="expanded">
        <span class="flex min-w-0 flex-1 flex-col leading-tight whitespace-nowrap">
          <span class="truncate font-semibold">{{ appConfig.domain }}</span>
          <span class="text-caption text-mute">{{ t('webui.common.admin') }}</span>
        </span>
        <button
          v-if="mode === 'rail'"
          type="button"
          :aria-label="pinLabel"
          :aria-pressed="sidebar.pinned.value"
          :title="t('webui.admin.admin_sidebar.pin_title', { label: pinLabel })"
          class="flex size-9 shrink-0 items-center justify-center rounded-full hover:bg-tile aria-pressed:bg-tile aria-pressed:text-ink"
          :class="sidebar.pinned.value ? '' : 'text-mute'"
          @click="sidebar.togglePin()"
        >
          <AppIcon name="sidebar-outline" :size="20" />
        </button>
      </template>
    </div>

    <template v-for="(section, index) in sections" :key="section.label || index">
      <template v-if="section.label">
        <h2
          v-if="expanded"
          class="flex h-8 shrink-0 items-end px-3 pb-1 text-micro font-semibold tracking-[0.06em] whitespace-nowrap text-mute uppercase"
        >
          {{ section.label }}
        </h2>
        <span v-else aria-hidden="true" class="flex h-8 shrink-0 items-center px-2.5">
          <span class="block h-px w-7 bg-line" />
        </span>
      </template>
      <ul class="flex flex-col" :aria-label="section.label || undefined">
        <li v-for="item in section.items" :key="item.key">
          <RouterLink
            v-if="item.route"
            :to="{ name: item.route }"
            :aria-label="expanded ? undefined : itemLabel(item)"
            :title="expanded ? undefined : item.label"
            :aria-current="isActive(item) ? 'page' : undefined"
            :class="itemClass(item)"
            @click="emit('navigate')"
          >
            <AppIcon :name="item.icon" :size="22" />
            <span v-if="expanded" class="flex-1 truncate">{{ item.label }}</span>
            <span
              v-if="count(item) && expanded"
              class="inline-flex h-5 min-w-[22px] items-center justify-center rounded-full bg-accent px-[7px] text-caption font-bold text-on-accent"
              :aria-label="t('webui.admin.admin_sidebar.count_waiting', { count: count(item) })"
            >
              {{ count(item) }}
            </span>
            <span
              v-else-if="count(item)"
              aria-hidden="true"
              class="absolute top-[5px] right-[9px] size-2 rounded-full bg-accent ring-2 ring-bg"
            />
          </RouterLink>
          <a
            v-else
            :href="item.href ?? undefined"
            :aria-label="expanded ? undefined : itemLabel(item)"
            :title="expanded ? undefined : item.label"
            :class="itemClass(item)"
          >
            <AppIcon :name="item.icon" :size="22" />
            <span v-if="expanded" class="flex-1 truncate">{{ item.label }}</span>
            <span
              v-if="count(item) && expanded"
              class="inline-flex h-5 min-w-[22px] items-center justify-center rounded-full bg-accent px-[7px] text-caption font-bold text-on-accent"
              :aria-label="t('webui.admin.admin_sidebar.count_waiting', { count: count(item) })"
            >
              {{ count(item) }}
            </span>
            <span
              v-else-if="count(item)"
              aria-hidden="true"
              class="absolute top-[5px] right-[9px] size-2 rounded-full bg-accent ring-2 ring-bg"
            />
          </a>
        </li>
      </ul>
    </template>

    <RouterLink
      to="/"
      :aria-label="expanded ? undefined : t('webui.admin.admin_sidebar.back')"
      :title="expanded ? undefined : t('webui.admin.admin_sidebar.back')"
      class="mt-auto flex h-9 shrink-0 items-center gap-3 rounded-xl text-label text-mute hover:bg-tile hover:text-ink"
      :class="expanded ? 'px-3' : 'w-12 justify-center'"
    >
      <AppIcon name="chevron-back" :size="22" />
      <span v-if="expanded" class="whitespace-nowrap">{{ t('webui.admin.admin_sidebar.back') }}</span>
    </RouterLink>
  </nav>
</template>
