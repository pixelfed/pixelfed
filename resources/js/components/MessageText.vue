<script setup lang="ts">
import { computed } from 'vue'
import EmojiText from '@/components/EmojiText.vue'
import GroupMention from '@/components/groups/GroupMention.vue'
import type { DirectMessageGroup } from '@/types/direct'
import type { CustomEmoji } from '@/types/pixelfed'
import { groupRoute } from '@/utils/groups'
import { splitLinks, splitGroups, type LinkPart } from '@/utils/linkCards'

const props = defineProps<{
  text: string
  emojis?: CustomEmoji[] | null
  groups?: DirectMessageGroup[] | null
}>()

type Part = LinkPart | { type: 'group'; text: string; group: DirectMessageGroup }

const parts = computed<Part[]>(() =>
  splitLinks(props.text).flatMap<Part>((part) =>
    part.type === 'text' && props.groups?.length ? splitGroups(part.text, props.groups) : [part],
  ),
)

const linkClass = 'underline decoration-current/40 underline-offset-2 hover:decoration-current'
</script>

<template>
  <template v-for="(part, index) in parts" :key="index">
    <GroupMention
      v-if="part.type === 'group'"
      :text="part.text"
      :to="groupRoute(part.group.id)"
      :acct="part.group.acct"
      :group-id="part.group.id"
      :link-class="linkClass"
    />
    <RouterLink v-else-if="part.type === 'link' && part.path" :to="part.path" :class="linkClass" data-message-link>
      {{ part.text }}
    </RouterLink>
    <a
      v-else-if="part.type === 'link'"
      :href="part.url"
      target="_blank"
      rel="noopener noreferrer nofollow"
      :class="linkClass"
      data-message-link
    >
      {{ part.text }}
    </a>
    <EmojiText v-else :text="part.text" :emojis="emojis" />
  </template>
</template>
