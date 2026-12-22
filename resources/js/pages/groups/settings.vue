<script setup lang="ts">
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupPills from '@/components/groups/GroupPills.vue'
import GroupUnavailable from '@/components/groups/GroupUnavailable.vue'
import SettingsPanel from '@/components/groups/settings/SettingsPanel.vue'
import { useGroupAdminSummary } from '@/composables/useGroupAdmin'
import { useGroup } from '@/composables/useGroups'
import { useLayout } from '@/composables/useLayout'
import { groupRoute, groupSettingsRoute, type GroupSettingsSection } from '@/utils/groups'
const { t } = useI18n()

const props = withDefaults(
  defineProps<{
    id: string
    section?: GroupSettingsSection
  }>(),
  {
    section: 'general',
  },
)

const router = useRouter()
const { active } = useLayout()
const query = useGroup(() => props.id)

const group = computed(() => query.data.value)
const self = computed(() => group.value?.self ?? null)
const canModerate = computed(() => !!self.value?.can_moderate)
const canManage = computed(() => !!self.value?.can_manage)
const isFounder = computed(() => self.value?.role === 'founder')
const summary = useGroupAdminSummary(() => props.id, canModerate)

type Access = 'manage' | 'moderate' | 'founder'

const SECTIONS: { key: GroupSettingsSection; label: string; access: Access; heading?: string }[] = [
  { key: 'general', label: 'webui.groups.settings_page.section_general', access: 'manage' },
  { key: 'membership', label: 'webui.groups.settings_page.section_membership', access: 'manage' },
  { key: 'members', label: 'webui.groups.settings_page.section_members', access: 'manage' },
  {
    key: 'reports',
    label: 'webui.groups.settings_page.section_reports',
    access: 'moderate',
    heading: 'webui.groups.settings_page.heading_moderation',
  },
  { key: 'blocked', label: 'webui.groups.settings_page.section_blocked', access: 'manage' },
  { key: 'limits', label: 'webui.groups.settings_page.section_limits', access: 'manage' },
  { key: 'activity', label: 'webui.groups.settings_page.section_activity', access: 'manage' },
  {
    key: 'delete',
    label: 'webui.groups.settings_page.section_delete',
    access: 'founder',
    heading: 'webui.common.danger_zone',
  },
]

function allowed(access: Access): boolean {
  if (access === 'founder') {
    return isFounder.value
  }
  return access === 'manage' ? canManage.value : canModerate.value
}

function badge(key: GroupSettingsSection): number {
  if (key === 'members') {
    return summary.data.value?.requests ?? 0
  }
  if (key === 'reports') {
    return summary.data.value?.reports ?? 0
  }
  return 0
}

const sections = computed(() => SECTIONS.filter((item) => allowed(item.access)))
const current = computed(() => sections.value.find((item) => item.key === props.section) ?? null)
const pills = computed(() =>
  sections.value.map((item) => ({
    key: item.key,
    label: t(item.label),
    to: groupSettingsRoute(props.id, item.key),
    active: item.key === props.section,
    badge: badge(item.key),
  })),
)

watch(
  [group, () => props.section],
  () => {
    if (group.value && canModerate.value && !current.value && sections.value.length) {
      router.replace(groupSettingsRoute(props.id, sections.value[0].key))
    }
  },
  { immediate: true },
)

const navLink =
  'flex h-10 items-center gap-2 rounded-xl px-3 text-[14px] font-semibold text-ink-soft hover:bg-tile aria-[current=page]:bg-tile aria-[current=page]:text-ink'
</script>

<template>
  <div
    v-if="query.isPending.value"
    class="h-96 rounded-tile bg-tile"
    aria-busy="true"
    :class="active === 'rail' ? 'mt-7' : ''"
  />

  <GroupUnavailable v-else-if="query.isError.value || !group" :error="query.error.value" />

  <GroupUnavailable v-else-if="!canModerate" :title="t('webui.groups.settings_page.forbidden_title')" />

  <div v-else-if="active === 'dock'" class="flex flex-col gap-5">
    <RouterLink :to="groupRoute(group.id)" class="flex min-h-touch items-center gap-2.5 self-start pr-3">
      <AppIcon name="chevron-back" :size="18" class="text-mute" data-page-back />
      <GroupAvatar :src="group.avatar" :name="group.name" :size="32" />
      <span class="truncate font-semibold">{{ group.name }}</span>
    </RouterLink>
    <GroupPills :label="t('webui.common.settings_sections')" :items="pills" />
    <h1 v-if="current" class="font-display text-[26px] leading-[1.1] font-bold tracking-[-0.035em]">
      {{ t(current.label) }}
    </h1>
    <SettingsPanel v-if="current" :group="group" :section="current.key" />
  </div>

  <div v-else class="flex items-start gap-12 pt-7">
    <aside
      class="sticky top-[calc(var(--pin-top,0px)+1.75rem)] flex w-[220px] shrink-0 flex-col gap-1"
      :aria-label="t('webui.groups.settings_page.sidebar_label')"
    >
      <RouterLink :to="groupRoute(group.id)" class="mb-3.5 flex items-center gap-2.5 rounded-xl py-1 hover:underline">
        <GroupAvatar :src="group.avatar" :name="group.name" :size="40" />
        <span class="flex min-w-0 flex-col leading-[1.25]">
          <span class="truncate font-semibold">{{ group.name }}</span>
          <span class="text-caption text-mute">{{ t('webui.groups.settings_page.back_to_group') }}</span>
        </span>
      </RouterLink>
      <template v-for="item in sections" :key="item.key">
        <span v-if="item.heading" class="px-3 pt-3.5 pb-1 text-caption font-semibold text-mute">
          {{ t(item.heading) }}
        </span>
        <RouterLink
          :to="groupSettingsRoute(group.id, item.key)"
          :aria-current="item.key === section ? 'page' : undefined"
          :class="[navLink, item.key === 'delete' ? 'text-like aria-[current=page]:text-like' : '']"
        >
          <span class="flex-1">{{ t(item.label) }}</span>
          <span
            v-if="badge(item.key)"
            class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-like px-1.5 text-micro font-bold text-white"
          >
            {{ badge(item.key) > 99 ? '99+' : badge(item.key) }}
          </span>
        </RouterLink>
      </template>
    </aside>

    <section v-if="current" class="flex min-w-0 flex-1 flex-col gap-5 pb-16" :aria-label="t(current.label)">
      <h1 class="font-display text-[28px] leading-[1.1] font-bold tracking-[-0.035em]">{{ t(current.label) }}</h1>
      <SettingsPanel :group="group" :section="current.key" />
    </section>
  </div>
</template>
