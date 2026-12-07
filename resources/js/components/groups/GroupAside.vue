<script setup lang="ts">
import { computed } from 'vue'
import Avatar from '@/components/Avatar.vue'
import { useGroupStaff } from '@/composables/useGroups'
import type { Group, GroupTopic } from '@/types/groups'
import { formatCount, pluralize } from '@/utils/format'
import { groupRoute, groupTopicRoute, membershipLabel, roleLabel } from '@/utils/groups'

const props = defineProps<{
  group: Group
  topics: GroupTopic[]
}>()

const staff = useGroupStaff(() => props.group.id)
const people = computed(() => staff.data.value ?? [])
const staffTitle = computed(() => (props.group.remote ? 'Moderators' : 'Run by'))

const aboutMeta = computed(() =>
  [
    membershipLabel(props.group.membership),
    props.group.remote ? `Hosted on ${props.group.remote.host}` : props.group.category?.name,
    props.group.founder && !people.value.length ? `Created by ${props.group.founder.acct}` : null,
  ]
    .filter(Boolean)
    .join(' · '),
)

const preview = computed(() => props.group.members_preview)

const membersLine = computed(() => {
  const data = preview.value
  if (!data || data.accounts.length === 0) {
    return pluralize(props.group.member_count, 'member', 'members')
  }
  const names = data.accounts.slice(0, Math.min(2, data.followed_count)).map((account) => account.username)
  if (names.length === 1) {
    return `${names[0]} is a member`
  }
  if (names.length === 2) {
    const others = data.followed_count - 2
    return others > 0
      ? `${names.join(', ')} and ${pluralize(others, 'other', 'others')} you follow are members`
      : `${names.join(' and ')} are members`
  }
  return pluralize(props.group.member_count, 'member', 'members')
})

const card = 'flex flex-col gap-2.5 rounded-tile bg-tile p-5'
const heading = 'font-display text-[18px] font-bold tracking-[-0.03em]'
</script>

<template>
  <aside class="flex-col gap-4">
    <section :class="card" aria-labelledby="group-aside-about">
      <h2 id="group-aside-about" :class="heading">About</h2>
      <p v-if="group.description" class="line-clamp-6 text-[14px] whitespace-pre-line text-ink-soft">
        {{ group.description }}
      </p>
      <span class="text-small text-mute">{{ aboutMeta }}</span>
    </section>

    <section v-if="people.length" :class="card" aria-labelledby="group-aside-staff" data-group-staff>
      <h2 id="group-aside-staff" :class="heading">{{ staffTitle }}</h2>
      <RouterLink
        v-for="person in people.slice(0, 3)"
        :key="person.account.id"
        :to="{ name: 'profile', params: { username: person.account.acct } }"
        class="group/staff flex items-center gap-2.5"
      >
        <Avatar :src="person.account.avatar" :name="person.account.username" :size="36" />
        <span class="flex min-w-0 flex-col leading-[1.25]">
          <span class="truncate text-[14px] font-semibold group-hover/staff:underline">{{ person.account.acct }}</span>
          <span class="text-caption text-mute">{{ roleLabel(person.role) }}</span>
        </span>
      </RouterLink>
      <RouterLink
        v-if="people.length > 3"
        :to="groupRoute(group.id, 'about')"
        class="self-start text-small font-semibold text-accent hover:underline"
      >
        See all {{ people.length }}
      </RouterLink>
    </section>

    <section v-if="topics.length" :class="card" aria-labelledby="group-aside-topics">
      <h2 id="group-aside-topics" :class="heading">Topics</h2>
      <RouterLink
        v-for="topic in topics.slice(0, 5)"
        :key="topic.name"
        :to="groupTopicRoute(group.id, topic.name)"
        class="flex justify-between gap-3 text-[14px] font-semibold hover:underline"
      >
        <span class="truncate">#{{ topic.name }}</span>
        <span class="shrink-0 font-normal text-mute">{{ formatCount(topic.count) }}</span>
      </RouterLink>
    </section>

    <RouterLink
      :to="groupRoute(group.id, 'members')"
      :class="[card, 'hover:bg-screen']"
      aria-labelledby="group-aside-members"
    >
      <h2 id="group-aside-members" :class="heading">Members</h2>
      <span v-if="preview?.accounts.length" class="flex items-center">
        <Avatar
          v-for="(account, index) in preview.accounts.slice(0, 5)"
          :key="account.id"
          :src="account.avatar"
          :name="account.username"
          :size="30"
          class="ring-2 ring-tile"
          :class="index > 0 ? '-ml-2' : ''"
        />
      </span>
      <span class="text-small text-mute">{{ membersLine }}</span>
    </RouterLink>
  </aside>
</template>
