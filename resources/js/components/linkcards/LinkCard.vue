<script setup lang="ts">
import { computed, ref } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import CollectionCover from '@/components/CollectionCover.vue'
import EmojiText from '@/components/EmojiText.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupCover from '@/components/groups/GroupCover.vue'
import KitFaces from '@/components/KitFaces.vue'
import KitPhotoStrip from '@/components/KitPhotoStrip.vue'
import LinkCardFollow from '@/components/linkcards/LinkCardFollow.vue'
import LinkCardJoin from '@/components/linkcards/LinkCardJoin.vue'
import LinkCardWeb from '@/components/linkcards/LinkCardWeb.vue'
import { useFeedSettings } from '@/composables/useFeedSettings'
import { appConfig } from '@/lib/config'
import type { LinkCard } from '@/types/direct'
import type { Group } from '@/types/groups'
import { formatCount, timeAgo } from '@/utils/format'
import { cardRoute, groupMeta } from '@/utils/linkCards'
import { isGif, isVideo } from '@/utils/media'

const props = defineProps<{
  card: LinkCard
}>()

const { t } = useI18n()
const { settings } = useFeedSettings()
const revealed = ref(false)

const route = computed(() => cardRoute(props.card))
const status = computed(() => (props.card.type === 'status' ? props.card.data : null))
const media = computed(() => status.value?.media_attachments?.[0] ?? null)
const covered = computed(
  () =>
    !revealed.value &&
    !!status.value?.sensitive &&
    (settings.value.blurSensitive || !!status.value.spoiler_text) &&
    !!media.value,
)
const label = computed(() => {
  const card = props.card
  if (!card.data) {
    return ''
  }
  switch (card.type) {
    case 'link':
      return card.data.title ?? card.data.host
    case 'status':
      return t('webui.linkcards.label_post', { account: card.data.account.acct })
    case 'group':
      return t('webui.linkcards.label_group', { name: card.data.name })
    case 'group_post':
      return t('webui.linkcards.label_group_post', {
        account: card.data.post.account.acct,
        group: card.data.group.name,
      })
    case 'collection':
      return card.data.title?.trim()
        ? t('webui.linkcards.label_collection', { title: card.data.title.trim() })
        : t('webui.common.collection')
    case 'starter_kit':
      return t('webui.linkcards.label_starter_kit', { name: card.data.name })
    case 'account':
      return t('webui.linkcards.label_account', { account: card.data.acct })
    default:
      return ''
  }
})

function host(group: Group): string {
  return group.remote?.host ?? appConfig.domain
}
</script>

<template>
  <LinkCardWeb v-if="card.type === 'link'" :url="card.url" :data="card.data" />
  <article
    v-else-if="card.data && route"
    class="relative flex w-[300px] max-w-full flex-col overflow-hidden rounded-[18px] border border-line bg-surface text-left text-ink"
    :data-link-card="card.type"
  >
    <RouterLink :to="route" :aria-label="label" class="absolute inset-0 rounded-[18px]" />

    <div class="pointer-events-none relative flex flex-col">
      <template v-if="card.type === 'status'">
        <div v-if="media" class="relative aspect-[4/3] overflow-hidden bg-tile">
          <img
            :src="media.preview_url || media.url"
            :alt="covered ? '' : (media.description ?? '')"
            class="size-full object-cover"
            :class="covered ? 'scale-110 blur-2xl' : ''"
            loading="lazy"
            decoding="async"
          />
          <div
            v-if="covered"
            class="absolute inset-0 flex flex-col items-center justify-center gap-1.5 px-6 text-center text-white"
          >
            <AppIcon name="eye-off-outline" :size="22" />
            <b class="text-[14px]">{{ t('webui.common.sensitive') }}</b>
            <span v-if="card.data.spoiler_text" class="line-clamp-2 text-caption opacity-85">
              {{ card.data.spoiler_text }}
            </span>
            <button
              type="button"
              class="pointer-events-auto mt-1 h-[30px] rounded-full bg-white/25 px-3.5 text-caption font-semibold"
              @click="revealed = true"
            >
              {{ t('webui.common.show') }}
            </button>
          </div>
          <span
            v-else-if="isVideo(media)"
            :aria-label="t('webui.common.video')"
            class="absolute bottom-3 left-3 flex size-[34px] items-center justify-center rounded-full bg-black/55 text-white"
          >
            <AppIcon name="play" :size="16" />
          </span>
          <span
            v-else-if="isGif(media)"
            class="absolute bottom-3 left-3 rounded-md bg-black/55 px-1.5 py-0.5 text-micro font-bold text-white"
          >
            GIF
          </span>
        </div>
        <div class="flex flex-col gap-2 px-3.5 pt-3 pb-3.5">
          <span class="flex min-w-0 items-center gap-2 text-[14px]">
            <Avatar :src="card.data.account.avatar" :name="card.data.account.username" :size="20" />
            <b class="truncate font-semibold">{{ card.data.account.acct }}</b>
            <span class="shrink-0 text-mute">{{ timeAgo(card.data.created_at, 'short') }}</span>
          </span>
          <p
            v-if="card.data.content_text"
            class="text-[14.5px] leading-[1.45] wrap-anywhere"
            :class="media ? 'line-clamp-2' : 'line-clamp-5'"
          >
            <EmojiText :text="card.data.content_text" :emojis="card.data.emojis" />
          </p>
        </div>
      </template>

      <template v-else-if="card.type === 'group'">
        <div class="relative h-[84px] bg-tile">
          <GroupCover :id="card.data.id" :src="card.data.header" class="h-full" />
          <span class="absolute -bottom-[22px] left-3.5 rounded-[14px] ring-[3px] ring-surface">
            <GroupAvatar :src="card.data.avatar" :name="card.data.name" :size="46" />
          </span>
        </div>
        <div class="flex flex-col gap-0.5 px-3.5 pt-[30px]">
          <b class="truncate text-[16px] font-semibold tracking-[-0.01em]">{{ card.data.name }}</b>
          <span class="flex items-center gap-1 text-small text-mute">
            <AppIcon v-if="card.data.membership === 'private'" name="lock-closed-outline" :size="12" />
            {{ groupMeta(card.data, t) }}
          </span>
        </div>
        <div class="flex items-center justify-between gap-2.5 px-3.5 pt-3 pb-3.5">
          <span class="flex min-w-0 items-center gap-1.5 text-caption text-mute">
            <AppIcon name="people-outline" :size="13" />
            <span class="truncate">{{ t('webui.linkcards.group_host', { host: host(card.data) }) }}</span>
          </span>
          <span class="pointer-events-auto">
            <LinkCardJoin :group="card.data" />
          </span>
        </div>
      </template>

      <template v-else-if="card.type === 'group_post'">
        <span class="flex items-center gap-2 bg-tile px-3.5 py-2.5 text-caption text-mute">
          <GroupAvatar :src="card.data.group.avatar" :name="card.data.group.name" :size="20" />
          <span class="truncate">
            <I18nT keypath="webui.linkcards.in_group" scope="global">
              <template #group>
                <b class="font-semibold text-ink">{{ card.data.group.name }}</b>
              </template>
            </I18nT>
          </span>
        </span>
        <div class="flex flex-col gap-2 px-3.5 pt-3 pb-3.5">
          <span class="flex min-w-0 items-center gap-2 text-[14px]">
            <Avatar :src="card.data.post.account.avatar" :name="card.data.post.account.username" :size="20" />
            <b class="truncate font-semibold">{{ card.data.post.account.acct }}</b>
            <span class="shrink-0 text-mute">{{ timeAgo(card.data.post.created_at, 'short') }}</span>
          </span>
          <b v-if="card.data.post.title" class="text-[15px] font-semibold">{{ card.data.post.title }}</b>
          <p class="line-clamp-3 text-[14.5px] leading-[1.45] wrap-anywhere">{{ card.data.post.content_text }}</p>
        </div>
      </template>

      <template v-else-if="card.type === 'collection'">
        <div class="grid grid-cols-4 gap-0.5 bg-tile">
          <span v-for="index in 4" :key="index" class="relative block aspect-square overflow-hidden bg-tile">
            <CollectionCover
              v-if="card.data.previews[index - 1]"
              :thumb="card.data.previews[index - 1] ?? null"
              :hidden="card.data.sensitive || (settings.blurSensitive && !!card.data.previews[index - 1]?.sensitive)"
              :icon-size="16"
            />
          </span>
        </div>
        <div class="flex flex-col gap-1.5 px-3.5 pt-3 pb-3.5">
          <b class="truncate text-[16px] font-semibold tracking-[-0.01em]">
            {{ card.data.title?.trim() || t('webui.common.untitled') }}
          </b>
          <span class="flex min-w-0 items-center gap-1.5 text-small text-mute">
            <Avatar :src="card.data.account.avatar" :name="card.data.account.acct" :size="18" />
            <span class="truncate">
              {{
                t(
                  'webui.linkcards.collection_meta',
                  { account: card.data.account.acct, count: formatCount(card.data.post_count) },
                  card.data.post_count,
                )
              }}
            </span>
          </span>
          <span class="flex items-center gap-1.5 text-caption text-mute">
            <AppIcon name="albums-outline" :size="13" />
            {{ t('webui.common.collection') }}
          </span>
        </div>
      </template>

      <template v-else-if="card.type === 'starter_kit'">
        <KitPhotoStrip
          v-if="card.data.covers.length"
          :previews="card.data.covers"
          :count="3"
          :hidden="card.data.sensitive"
          fill
          class="h-[86px] gap-0.5"
        />
        <div class="flex flex-col gap-1.5 px-3.5 pt-3 pb-3.5">
          <KitFaces
            v-if="card.data.faces.length"
            :faces="card.data.faces"
            :size="26"
            :extra="Math.max(0, card.data.item_count - card.data.faces.length)"
          />
          <b class="truncate text-[16px] font-semibold tracking-[-0.01em]">{{ card.data.name }}</b>
          <span class="truncate text-small text-mute">
            {{
              card.data.account
                ? t(
                    'webui.linkcards.kit_meta_owner',
                    { account: card.data.account.acct, count: formatCount(card.data.item_count) },
                    card.data.item_count,
                  )
                : t('webui.linkcards.kit_meta', { count: formatCount(card.data.item_count) }, card.data.item_count)
            }}
          </span>
          <span class="flex items-center justify-between gap-2.5 pt-1">
            <span class="flex items-center gap-1.5 text-caption text-mute">
              <AppIcon name="people-outline" :size="13" />
              {{ t('webui.linkcards.starter_kit') }}
            </span>
            <RouterLink
              :to="route"
              tabindex="-1"
              class="pointer-events-auto inline-flex h-9 items-center rounded-full bg-tile px-4 text-[14px] font-semibold hover:bg-hover"
            >
              {{ t('webui.common.open') }}
            </RouterLink>
          </span>
        </div>
      </template>

      <template v-else-if="card.type === 'account'">
        <div class="flex flex-col gap-2.5 p-3.5">
          <span class="flex min-w-0 items-center gap-3">
            <Avatar :src="card.data.avatar" :name="card.data.username" :size="52" />
            <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
              <b class="truncate text-[16px] font-semibold">
                <EmojiText :text="card.data.display_name || card.data.username" :emojis="card.data.emojis" />
              </b>
              <span class="truncate text-small text-mute">@{{ card.data.acct }}</span>
            </span>
            <span class="pointer-events-auto">
              <LinkCardFollow :account="card.data" />
            </span>
          </span>
          <p v-if="card.data.note_text" class="line-clamp-2 text-[14px] leading-[1.45] wrap-anywhere">
            <EmojiText :text="card.data.note_text" :emojis="card.data.emojis" />
          </p>
          <span class="text-small text-mute">
            <I18nT keypath="webui.linkcards.followers" scope="global" :plural="card.data.followers_count">
              <template #count>
                <b class="font-semibold text-ink">{{ formatCount(card.data.followers_count) }}</b>
              </template>
            </I18nT>
            ·
            <I18nT keypath="webui.linkcards.posts" scope="global" :plural="card.data.statuses_count">
              <template #count>
                <b class="font-semibold text-ink">{{ formatCount(card.data.statuses_count) }}</b>
              </template>
            </I18nT>
          </span>
        </div>
      </template>
    </div>
  </article>
</template>
