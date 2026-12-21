<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import GroupAbout from '@/components/groups/GroupAbout.vue'
import GroupDiscussion from '@/components/groups/GroupDiscussion.vue'
import GroupGate from '@/components/groups/GroupGate.vue'
import GroupHeader from '@/components/groups/GroupHeader.vue'
import GroupMediaGrid from '@/components/groups/GroupMediaGrid.vue'
import GroupMembers from '@/components/groups/GroupMembers.vue'
import GroupTopics from '@/components/groups/GroupTopics.vue'
import GroupUnavailable from '@/components/groups/GroupUnavailable.vue'
import { useDocumentTitle } from '@/composables/useDocumentTitle'
import { useGroup } from '@/composables/useGroups'
import { useLayout } from '@/composables/useLayout'
import { useSession } from '@/composables/useSession'
import type { GroupTab } from '@/utils/groups'
const { t } = useI18n()

const props = withDefaults(
  defineProps<{
    id: string
    tab?: GroupTab
    tag?: string | null
  }>(),
  {
    tab: 'discussion',
    tag: null,
  },
)

const { active } = useLayout()
const { user } = useSession()
const query = useGroup(() => props.id)

const group = computed(() => query.data.value)

useDocumentTitle(() => group.value?.name)

const gate = computed<'private' | 'signed-in' | null>(() => {
  const value = group.value
  if (!value || props.tab === 'about') {
    return null
  }
  if (value.membership === 'private' && !value.self?.is_member && !user.value?.is_admin) {
    return 'private'
  }
  return !user.value && value.signed_in_only ? 'signed-in' : null
})
</script>

<template>
  <div class="flex flex-col" :class="active === 'dock' ? 'gap-5' : 'gap-6 pt-6'">
    <div
      v-if="query.isPending.value"
      class="flex flex-col gap-[18px]"
      aria-busy="true"
      :aria-label="t('webui.groups.show_page.loading_label')"
    >
      <div class="h-40 rounded-tile bg-tile" />
      <div class="flex items-center gap-4">
        <span class="size-16 rounded-[18px] bg-tile" />
        <span class="flex flex-col gap-2">
          <span class="h-6 w-56 rounded-full bg-tile" />
          <span class="h-4 w-36 rounded-full bg-tile" />
        </span>
      </div>
    </div>

    <GroupUnavailable v-else-if="query.isError.value || !group" :error="query.error.value" />

    <template v-else>
      <GroupHeader :group="group" :tab="tab" />

      <GroupGate v-if="gate" :group="group" :reason="gate" />
      <GroupDiscussion v-else-if="tab === 'discussion'" :group="group" />
      <GroupMediaGrid v-else-if="tab === 'media'" :group-id="group.id" />
      <GroupTopics v-else-if="tab === 'topics'" :group="group" :tag="tag" class="@container" />
      <GroupMembers v-else-if="tab === 'members'" :group="group" />
      <GroupAbout v-else :group="group" />
    </template>
  </div>
</template>
