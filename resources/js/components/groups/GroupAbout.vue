<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AccountRow from '@/components/AccountRow.vue'
import AppIcon from '@/components/AppIcon.vue'
import { useGroupStaff } from '@/composables/useGroups'
import type { Group } from '@/types/groups'
import type { IconName } from '@/utils/ionicons'
import { formatCount, formatDate } from '@/utils/format'
import { membershipHint, membershipIcon, membershipLabel, roleHint, roleLabel } from '@/utils/groups'

const props = defineProps<{
  group: Group
}>()

const { t } = useI18n()
const staff = useGroupStaff(() => props.group.id)
const people = computed(() => staff.data.value ?? [])

const facts = computed(() => {
  const rows: { icon: IconName; title: string; text: string }[] = []
  if (props.group.remote) {
    rows.push({
      icon: 'globe-outline',
      title: t('webui.groups.group_about.hosted_on', { host: props.group.remote.host }),
      text: props.group.remote.software
        ? t('webui.groups.group_about.remote_software_hint', { software: props.group.remote.software })
        : t('webui.groups.group_about.remote_hint'),
    })
  }
  rows.push(
    {
      icon: membershipIcon(props.group.membership),
      title: membershipLabel(props.group.membership),
      text: membershipHint(props.group.membership),
    },
    {
      icon: 'people-outline',
      title: t(
        'webui.groups.group_about.member_count',
        { count: formatCount(props.group.member_count) },
        props.group.member_count,
      ),
      text: props.group.last_active_at
        ? t('webui.groups.group_about.last_active', { date: formatDate(props.group.last_active_at) })
        : t('webui.groups.group_about.no_posts'),
    },
  )
  if (props.group.membership !== 'private') {
    rows.push(
      props.group.signed_in_only
        ? {
            icon: 'log-in-outline',
            title: t('webui.groups.group_about.signed_in_only'),
            text: t('webui.groups.group_about.signed_in_only_hint'),
          }
        : {
            icon: 'eye-outline',
            title: t('webui.groups.group_about.open_to_everyone'),
            text: t('webui.groups.group_about.open_to_everyone_hint'),
          },
    )
  }
  if (props.group.members_hidden) {
    rows.push({
      icon: 'people-circle-outline',
      title: t('webui.groups.group_about.members_hidden'),
      text: t('webui.groups.group_about.members_hidden_hint'),
    })
  }
  if (props.group.category) {
    rows.push({ icon: 'pricetag-outline', title: props.group.category.name, text: t('webui.common.category') })
  }
  if (props.group.created_at && !props.group.remote) {
    rows.push({
      icon: 'time-outline',
      title: formatDate(props.group.created_at),
      text: t('webui.groups.group_about.created'),
    })
  }
  if (props.group.sensitive) {
    rows.push({
      icon: 'eye-off-outline',
      title: t('webui.common.sensitive_content'),
      text: t('webui.groups.group_about.sensitive_hint'),
    })
  }
  return rows
})
</script>

<template>
  <div class="flex max-w-[640px] flex-col gap-8">
    <section v-if="group.description" class="flex flex-col gap-2" aria-labelledby="group-about-description">
      <h2 id="group-about-description" class="font-display text-title-sm">
        {{ t('webui.groups.group_about.about_title') }}
      </h2>
      <p class="text-[15px] leading-[1.5] text-pretty wrap-anywhere whitespace-pre-line">{{ group.description }}</p>
    </section>

    <ul class="flex flex-col rounded-tile bg-tile px-5 py-1">
      <li
        v-for="(row, index) in facts"
        :key="row.title"
        class="flex min-h-16 items-center gap-3.5 py-2"
        :class="index > 0 ? 'border-t border-line' : ''"
      >
        <AppIcon :name="row.icon" :size="22" class="text-ink-soft" />
        <span class="flex min-w-0 flex-col leading-[1.3]">
          <span class="font-semibold">{{ row.title }}</span>
          <span class="text-small text-mute">{{ row.text }}</span>
        </span>
      </li>
    </ul>

    <section
      v-if="people.length"
      class="flex flex-col gap-2"
      aria-labelledby="group-about-staff"
      data-group-about-staff
    >
      <h2 id="group-about-staff" class="font-display text-title-sm">
        {{
          group.remote ? t('webui.groups.group_about.staff_title_remote') : t('webui.groups.group_about.staff_title')
        }}
      </h2>
      <p v-if="group.remote" class="text-small text-mute">
        {{ t('webui.groups.group_about.remote_staff_hint', { host: group.remote.host }) }}
      </p>
      <ul class="flex flex-col rounded-tile bg-tile px-5 py-1">
        <li
          v-for="(person, index) in people"
          :key="person.account.id"
          class="py-1.5"
          :class="index > 0 ? 'border-t border-line' : ''"
        >
          <AccountRow
            :name="person.account.acct"
            :avatar="person.account.avatar"
            :sub="roleHint(person.role)"
            :to="{ name: 'profile', params: { username: person.account.acct } }"
            :size="44"
          >
            <span class="shrink-0 rounded-full bg-screen px-2.5 py-1 text-caption font-semibold ring-1 ring-line">
              {{ roleLabel(person.role) }}
            </span>
          </AccountRow>
        </li>
      </ul>
    </section>

    <section v-else-if="group.founder" class="flex flex-col gap-2" aria-labelledby="group-about-founder">
      <h2 id="group-about-founder" class="font-display text-title-sm">{{ t('webui.groups.group_about.founder') }}</h2>
      <AccountRow
        :name="group.founder.acct"
        :avatar="group.founder.avatar"
        :sub="group.founder.display_name"
        :emojis="group.founder.emojis"
        :to="{ name: 'profile', params: { username: group.founder.acct } }"
        :size="44"
      />
    </section>
  </div>
</template>
