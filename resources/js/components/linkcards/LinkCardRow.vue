<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import CollectionCover from '@/components/CollectionCover.vue'
import EmojiText from '@/components/EmojiText.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import KitFaces from '@/components/KitFaces.vue'
import LinkCardFollow from '@/components/linkcards/LinkCardFollow.vue'
import LinkCardJoin from '@/components/linkcards/LinkCardJoin.vue'
import { useFeedSettings } from '@/composables/useFeedSettings'
import type { LinkCard } from '@/types/direct'
import { blurhashUrl } from '@/utils/blurhash'
import { formatCount } from '@/utils/format'
import type { IconName } from '@/utils/ionicons'
import { cardRoute, groupMeta, unavailableTitle } from '@/utils/linkCards'

const props = withDefaults(
  defineProps<{
    card: LinkCard
    surface?: 'tile' | 'bg'
    removable?: boolean
    wide?: boolean
  }>(),
  {
    surface: 'tile',
    removable: false,
    wide: false,
  },
)

const emit = defineEmits<{
  remove: []
}>()

const { t } = useI18n()
const { settings } = useFeedSettings()

const ICONS: Record<LinkCard['type'], IconName> = {
  link: 'globe-outline',
  status: 'image-outline',
  group: 'people-outline',
  group_post: 'people-outline',
  collection: 'albums-outline',
  starter_kit: 'people-outline',
  account: 'person-outline',
}

const route = computed(() => (props.removable ? null : cardRoute(props.card)))
const external = computed(() => (props.card.type === 'link' && !props.removable ? props.card.url : null))
const thumb = computed(() => {
  if (props.card.type === 'link') {
    const image = props.card.data.image
    return image ? { src: image.url, hidden: false, veil: blurhashUrl(image.blurhash) } : null
  }
  if (props.card.type !== 'status' || !props.card.data) {
    return null
  }
  const media = props.card.data.media_attachments?.[0]
  return media
    ? {
        src: media.preview_url || media.url,
        hidden: !!props.card.data.sensitive && settings.value.blurSensitive,
        veil: null,
      }
    : null
})
const text = computed(() => {
  const card = props.card
  if (!card.data) {
    return { title: unavailableTitle(card.type, t), sub: t('webui.linkcards.unavailable_sub') }
  }
  switch (card.type) {
    case 'link':
      return { title: card.data.title || card.data.host, sub: card.data.host }
    case 'status':
      return {
        title: card.data.account.acct,
        sub: card.data.sensitive && card.data.spoiler_text ? card.data.spoiler_text : (card.data.content_text ?? ''),
      }
    case 'group':
      return { title: card.data.name, sub: groupMeta(card.data, t) }
    case 'group_post':
      return {
        title: card.data.post.title || card.data.post.account.acct,
        sub: t('webui.linkcards.group_post_sub', { group: card.data.group.name, text: card.data.post.content_text }),
      }
    case 'collection':
      return {
        title: card.data.title?.trim() || t('webui.common.untitled'),
        sub: t(
          'webui.linkcards.collection_row_sub',
          { account: card.data.account.acct, count: formatCount(card.data.post_count) },
          card.data.post_count,
        ),
      }
    case 'starter_kit':
      return {
        title: card.data.name,
        sub: card.data.account?.acct
          ? t(
              'webui.linkcards.kit_row_sub_owner',
              { account: card.data.account.acct, count: formatCount(card.data.item_count) },
              card.data.item_count,
            )
          : t('webui.linkcards.kit_row_sub', { count: formatCount(card.data.item_count) }, card.data.item_count),
      }
    case 'account':
      return { title: card.data.display_name || card.data.username, sub: `@${card.data.acct}` }
    default:
      return { title: '', sub: '' }
  }
})
const label = computed(() => (props.card.data ? `${text.value.title}, ${text.value.sub}` : text.value.title))
</script>

<template>
  <div
    class="relative flex max-w-full items-center gap-3 rounded-2xl py-2 pr-3 pl-2 text-left text-ink"
    :class="[surface === 'bg' ? 'bg-bg' : 'bg-tile', wide ? 'w-full' : 'w-[300px]']"
    :data-link-row="card.type"
    :data-unavailable="card.data ? undefined : ''"
  >
    <RouterLink v-if="route" :to="route" :aria-label="label" class="absolute inset-0 rounded-2xl" />
    <a
      v-else-if="external"
      :href="external"
      target="_blank"
      rel="noopener noreferrer nofollow ugc"
      :aria-label="label"
      class="absolute inset-0 rounded-2xl"
    />

    <span class="pointer-events-none relative flex size-14 shrink-0 overflow-hidden rounded-[12px]">
      <template v-if="!card.data">
        <span class="flex size-full items-center justify-center bg-surface text-mute">
          <AppIcon :name="card.type === 'status' ? 'eye-off-outline' : ICONS[card.type]" :size="20" />
        </span>
      </template>
      <span v-else-if="card.type === 'link'" class="flex size-full items-center justify-center bg-surface text-mute">
        <span
          v-if="thumb"
          class="size-full bg-cover bg-center"
          :style="thumb.veil ? { backgroundImage: `url(${thumb.veil})` } : undefined"
        >
          <img :src="thumb.src" alt="" class="size-full object-cover" loading="lazy" decoding="async" />
        </span>
        <AppIcon v-else name="globe-outline" :size="22" />
      </span>
      <template v-else-if="card.type === 'status'">
        <img
          v-if="thumb"
          :src="thumb.src"
          alt=""
          class="size-full object-cover"
          :class="thumb.hidden ? 'scale-125 blur-md' : ''"
          loading="lazy"
          decoding="async"
        />
        <Avatar v-else :src="card.data.account.avatar" :name="card.data.account.username" :size="56" />
      </template>
      <GroupAvatar v-else-if="card.type === 'group'" :src="card.data.avatar" :name="card.data.name" :size="56" />
      <GroupAvatar
        v-else-if="card.type === 'group_post'"
        :src="card.data.group.avatar"
        :name="card.data.group.name"
        :size="56"
      />
      <span v-else-if="card.type === 'collection'" class="grid size-full grid-cols-2 gap-0.5 bg-surface">
        <span v-for="index in 4" :key="index" class="relative block overflow-hidden bg-tile">
          <CollectionCover
            v-if="card.data.previews[index - 1]"
            :thumb="card.data.previews[index - 1] ?? null"
            :hidden="card.data.sensitive || (settings.blurSensitive && !!card.data.previews[index - 1]?.sensitive)"
            :icon-size="10"
          />
        </span>
      </span>
      <span v-else-if="card.type === 'starter_kit'" class="flex size-full items-center justify-center bg-surface">
        <KitFaces :faces="card.data.faces.slice(0, 3)" :size="22" />
      </span>
      <span v-else-if="card.type === 'account'" class="flex size-full overflow-hidden rounded-full">
        <Avatar :src="card.data.avatar" :name="card.data.username" :size="56" />
      </span>
    </span>

    <span class="pointer-events-none relative flex min-w-0 flex-1 flex-col gap-0.5 leading-[1.3]">
      <b class="truncate text-[14.5px] font-semibold">
        <EmojiText v-if="card.type === 'account' && card.data" :text="text.title" :emojis="card.data.emojis" />
        <template v-else>{{ text.title }}</template>
      </b>
      <span class="truncate text-[12.5px] text-mute">{{ text.sub }}</span>
    </span>

    <button
      v-if="removable"
      type="button"
      :aria-label="t('webui.linkcards.remove_preview')"
      class="relative flex size-8 shrink-0 items-center justify-center rounded-full text-mute hover:bg-hover hover:text-ink"
      @click="emit('remove')"
    >
      <AppIcon name="close" :size="16" />
    </button>
    <span v-else-if="card.type === 'group' && card.data && !card.data.self?.is_member" class="relative">
      <LinkCardJoin :group="card.data" />
    </span>
    <span v-else-if="card.type === 'account' && card.data" class="relative">
      <LinkCardFollow :account="card.data" />
    </span>
    <span v-else-if="external" class="pointer-events-none relative text-mute">
      <AppIcon name="open-outline" :size="16" />
    </span>
    <span v-else-if="route" class="pointer-events-none relative text-mute">
      <AppIcon name="chevron-forward" :size="16" />
    </span>
  </div>
</template>
