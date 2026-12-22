<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupDiscoverRow from '@/components/groups/GroupDiscoverRow.vue'
import GroupJoinButton from '@/components/groups/GroupJoinButton.vue'
import GroupTopicTiles from '@/components/groups/GroupTopicTiles.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useElementWidth } from '@/composables/useElementWidth'
import { useDiscoverTopics, useGrowingGroups, useRecentGroups } from '@/composables/useGroups'
import { useGroupsPrefs } from '@/composables/useGroupsPrefs'
import { useLayout } from '@/composables/useLayout'
import { appConfig } from '@/lib/config'
import type { Group, GroupRanking, GroupScope } from '@/types/groups'
import { formatCount, timeAgo } from '@/utils/format'
import { groupRoute } from '@/utils/groups'
import { growingRoute } from '@/utils/groupTopics'

const CHART_SIZE = 5

const props = withDefaults(
  defineProps<{
    canCreate?: boolean
  }>(),
  {
    canCreate: false,
  },
)

const { t } = useI18n()
const guest = appConfig.guest
const { isCompact } = useLayout()
const { hideJoined, setHideJoined } = useGroupsPrefs()
const root = ref<HTMLElement | null>(null)
const width = useElementWidth(root)
const wide = computed(() => (width.value ? width.value >= 760 : !isCompact.value))

const topics = useDiscoverTopics()
const by = ref<GroupRanking>('posts')
const scope = ref<GroupScope>('here')
const here = useGrowingGroups('here', by, CHART_SIZE)
const elsewhere = useGrowingGroups('elsewhere', by, CHART_SIZE)
const recent = useRecentGroups(3)

const topicList = computed(() => topics.data.value ?? [])
const hereList = computed(() => (here.data.value?.pages[0]?.data ?? []).slice(0, CHART_SIZE))
const elsewhereList = computed(() => (elsewhere.data.value?.pages[0]?.data ?? []).slice(0, CHART_SIZE))
const recentList = computed(() => (recent.data.value?.pages[0]?.data ?? []).slice(0, 3))
const hasElsewhere = computed(() => elsewhereList.value.length > 0)
const nothing = computed(
  () =>
    topics.isSuccess.value &&
    here.isSuccess.value &&
    recent.isSuccess.value &&
    !elsewhere.isPending.value &&
    topicList.value.length === 0 &&
    hereList.value.length === 0 &&
    recentList.value.length === 0 &&
    !hasElsewhere.value,
)

const charts = computed(() => {
  const out: { key: GroupScope; title: string; items: Group[]; pending: boolean }[] = [
    {
      key: 'here',
      title: t('webui.groups.group_discover.on_domain', { domain: appConfig.domain }),
      items: hereList.value,
      pending: here.isPending.value,
    },
  ]
  if (elsewhere.isPending.value || hasElsewhere.value) {
    out.push({
      key: 'elsewhere',
      title: t('webui.groups.group_discover.across_fediverse'),
      items: elsewhereList.value,
      pending: elsewhere.isPending.value,
    })
  }
  return out
})
const shownChart = computed(() => charts.value.find((chart) => chart.key === scope.value) ?? charts.value[0])
const visibleCharts = computed(() => (wide.value ? charts.value : [shownChart.value]))

const rankings = computed<{ key: GroupRanking; label: string }[]>(() => [
  { key: 'posts', label: t('webui.common.posts') },
  {
    key: 'members',
    label: wide.value ? t('webui.groups.group_discover.new_members') : t('webui.groups.group_discover.members'),
  },
])
const scopes = computed<{ key: GroupScope; label: string }[]>(() => [
  { key: 'here', label: t('webui.groups.group_discover.on_domain', { domain: appConfig.domain }) },
  { key: 'elsewhere', label: t('webui.groups.group_discover.fediverse') },
])

const segment = 'inline-flex gap-0.5 rounded-full bg-tile p-1'
const segmentButton = (on: boolean) =>
  [
    'h-8 shrink-0 rounded-full px-3.5 text-small font-semibold whitespace-nowrap',
    on ? 'bg-surface text-ink shadow-[0_1px_3px_rgb(0_0_0/0.08)] dark:bg-screen' : 'text-mute hover:text-ink',
  ].join(' ')
</script>

<template>
  <div ref="root" class="flex flex-col gap-9" data-groups-discover>
    <div v-if="!guest" class="-mb-4 rounded-2xl bg-tile px-4" data-groups-hide-joined>
      <SwitchRow
        :model-value="hideJoined"
        :label="t('webui.groups.group_discover.hide_joined')"
        :hint="t('webui.groups.group_discover.hide_joined_hint')"
        @update:model-value="setHideJoined"
      />
    </div>

    <section
      v-if="topics.isPending.value || topicList.length"
      class="flex flex-col gap-3.5"
      aria-labelledby="groups-topics-heading"
    >
      <h2 id="groups-topics-heading" class="font-display text-title">
        {{ t('webui.groups.group_discover.browse_topics') }}
      </h2>
      <GroupTopicTiles :topics="topicList" :loading="topics.isPending.value" />
    </section>

    <section v-if="!nothing" class="flex flex-col gap-4" aria-labelledby="groups-growing-heading" data-groups-growing>
      <div class="flex items-end justify-between gap-4">
        <div class="flex min-w-0 flex-col gap-0.5">
          <h2 id="groups-growing-heading" class="font-display text-title">
            {{ t('webui.groups.group_discover.growing') }}
          </h2>
          <p v-if="wide" class="text-small text-mute">
            {{
              guest || !hideJoined
                ? by === 'posts'
                  ? t('webui.groups.group_discover.ranked_posts')
                  : t('webui.groups.group_discover.ranked_members')
                : by === 'posts'
                  ? t('webui.groups.group_discover.unjoined_posts')
                  : t('webui.groups.group_discover.unjoined_members')
            }}
          </p>
        </div>
        <div
          role="radiogroup"
          :aria-label="t('webui.groups.group_discover.rank_by')"
          :class="segment"
          data-groups-ranking
        >
          <button
            v-for="option in rankings"
            :key="option.key"
            type="button"
            role="radio"
            :aria-checked="by === option.key"
            :class="segmentButton(by === option.key)"
            @click="by = option.key"
          >
            {{ option.label }}
          </button>
        </div>
      </div>

      <div
        v-if="!wide && hasElsewhere"
        role="radiogroup"
        :aria-label="t('webui.groups.group_discover.where')"
        :class="[segment, 'self-start']"
      >
        <button
          v-for="option in scopes"
          :key="option.key"
          type="button"
          role="radio"
          :aria-checked="scope === option.key"
          :class="segmentButton(scope === option.key)"
          :data-groups-scope="option.key"
          @click="scope = option.key"
        >
          {{ option.label }}
        </button>
      </div>

      <div class="grid items-start gap-9" :class="wide && charts.length > 1 ? 'grid-cols-2' : 'grid-cols-1'">
        <section
          v-for="chart in visibleCharts"
          :key="chart.key"
          class="flex min-w-0 flex-col"
          :aria-label="chart.title"
          :data-groups-chart="chart.key"
        >
          <div v-if="wide" class="flex items-center justify-between gap-3 pb-1">
            <h3 class="text-[17px] font-bold">{{ chart.title }}</h3>
            <RouterLink
              :to="growingRoute(chart.key, by)"
              class="text-small font-semibold text-ink-soft hover:underline"
              :aria-label="
                chart.key === 'here'
                  ? t('webui.groups.group_discover.see_all_here', { domain: appConfig.domain })
                  : t('webui.groups.group_discover.see_all_elsewhere')
              "
            >
              {{ t('webui.common.see_all') }}
            </RouterLink>
          </div>
          <div v-if="chart.pending" class="flex flex-col" aria-busy="true">
            <div v-for="index in 3" :key="index" class="flex items-center gap-3 py-3">
              <span class="w-[22px]" />
              <span class="size-[46px] rounded-[13px] bg-tile" />
              <span class="flex flex-1 flex-col gap-2">
                <span class="h-3 w-1/2 rounded-full bg-tile" />
                <span class="h-2.5 w-1/3 rounded-full bg-tile" />
              </span>
            </div>
          </div>
          <p v-else-if="chart.items.length === 0" class="py-6 text-[15px] text-mute">
            {{
              guest || !hideJoined
                ? t('webui.groups.group_discover.empty_here')
                : t('webui.groups.group_discover.empty_unjoined')
            }}
          </p>
          <ol v-else class="flex flex-col">
            <li v-for="(group, index) in chart.items" :key="group.id">
              <GroupDiscoverRow :group="group" :rank="index + 1" :by="by" />
            </li>
          </ol>
          <RouterLink
            v-if="!wide && chart.items.length"
            :to="growingRoute(chart.key, by)"
            class="self-start pt-2 text-small font-semibold text-ink-soft hover:underline"
          >
            {{ t('webui.common.see_all') }}
          </RouterLink>
        </section>
      </div>
    </section>

    <section
      v-if="recentList.length"
      class="flex flex-col gap-3.5"
      aria-labelledby="groups-recent-heading"
      data-groups-recent
    >
      <div class="flex items-end justify-between gap-4">
        <div class="flex flex-col gap-0.5">
          <h2 id="groups-recent-heading" class="font-display text-title">
            {{ t('webui.groups.group_discover.just_started') }}
          </h2>
          <p class="text-small text-mute">
            {{ t('webui.groups.group_discover.new_on_domain', { domain: appConfig.domain }) }}
          </p>
        </div>
        <RouterLink :to="{ name: 'groupsRecent' }" class="text-small font-semibold text-ink-soft hover:underline">
          {{ t('webui.common.see_all') }}
        </RouterLink>
      </div>
      <div v-if="wide" class="grid grid-cols-3 gap-3.5">
        <article
          v-for="group in recentList"
          :key="group.id"
          class="flex min-w-0 flex-col gap-2.5 rounded-[22px] p-4 ring-1 ring-line ring-inset"
          :data-discover-group="group.id"
        >
          <RouterLink :to="groupRoute(group.id)" class="flex min-w-0 items-center gap-2.5">
            <span class="relative shrink-0">
              <GroupAvatar :src="group.avatar" :name="group.name" :size="40" />
              <span
                v-if="group.self?.is_member"
                class="absolute -right-1 -bottom-1 flex size-5 items-center justify-center rounded-full bg-accent text-on-accent ring-2 ring-bg"
                data-discover-joined
              >
                <AppIcon name="checkmark" :size="13" />
              </span>
            </span>
            <span class="flex min-w-0 flex-col leading-[1.3]">
              <span class="truncate text-[14.5px] font-semibold">{{ group.name }}</span>
              <span class="truncate text-caption text-mute">
                <template v-if="group.self?.is_member">{{ t('webui.groups.group_discover.youre_in') }} ·</template>
                {{ t('webui.groups.group_discover.started', { time: timeAgo(group.created_at) }) }} ·
                {{
                  t(
                    'webui.groups.group_discover.member_count',
                    { count: formatCount(group.member_count) },
                    group.member_count,
                  )
                }}
              </span>
            </span>
          </RouterLink>
          <p v-if="group.description" class="line-clamp-2 text-small text-ink-soft">{{ group.description }}</p>
          <div v-if="!guest" class="mt-auto flex">
            <RouterLink
              v-if="group.self?.is_member"
              :to="groupRoute(group.id)"
              :aria-label="t('webui.groups.group_discover.open_named', { name: group.name })"
              class="inline-flex h-9 shrink-0 items-center rounded-full bg-tile px-4 text-[14px] font-semibold hover:bg-hover"
              data-discover-open
            >
              {{ t('webui.common.open') }}
            </RouterLink>
            <GroupJoinButton v-else :group="group" size="sm" tone="outline" :menu="false" />
          </div>
        </article>
      </div>
      <div v-else class="flex flex-col">
        <GroupDiscoverRow v-for="group in recentList" :key="group.id" :group="group" describe />
      </div>
    </section>

    <div v-if="nothing" class="flex flex-col items-center gap-2 py-12 text-center" data-groups-discover-empty>
      <AppIcon name="people-outline" :size="32" class="text-mute" />
      <p class="font-semibold">{{ t('webui.groups.group_discover.empty') }}</p>
      <RouterLink v-if="props.canCreate" :to="{ name: 'groupsCreate' }" class="text-small font-semibold text-accent">
        {{ t('webui.groups.group_discover.start_one') }}
      </RouterLink>
    </div>
  </div>
</template>
