<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import ChoiceChips from '@/components/ChoiceChips.vue'
import CollectionList from '@/components/CollectionList.vue'
import ProfileHeader from '@/components/ProfileHeader.vue'
import ProfilePinnedCollections from '@/components/ProfilePinnedCollections.vue'
import ProfilePosts from '@/components/ProfilePosts.vue'
import ProfileTabs, { type ProfileTab } from '@/components/ProfileTabs.vue'
import ProfileViewSwitch from '@/components/ProfileViewSwitch.vue'
import { useProfile } from '@/composables/useAccount'
import { useSelfCollections } from '@/composables/useCollections'
import { useSession } from '@/composables/useSession'
import type { PinnedCollection, ProfileDisplay, ProfileLayout } from '@/types/pixelfed'

const props = defineProps<{
  layout: ProfileLayout
  display: ProfileDisplay
}>()

type Device = 'computer' | 'phone'

const { t } = useI18n()
const DEVICES = computed<{ value: Device; label: string }[]>(() => [
  { value: 'computer', label: t('webui.settings.profile_layout_preview.computer') },
  { value: 'phone', label: t('webui.settings.profile_layout_preview.phone') },
])

const { user } = useSession()
const device = ref<Device>('computer')
const tab = ref<ProfileTab>(props.display.start)

const profile = useProfile(() => user.value?.username ?? '')
const page = computed(() =>
  profile.data.value ? { ...profile.data.value, layout: props.layout, display: props.display } : null,
)
const pinned = computed(() => page.value?.pinned ?? [])
const pinnedIds = computed(() => pinned.value.map((status) => status.id))
const posts = computed(() => {
  const skip = new Set(pinnedIds.value)
  return [...pinned.value, ...(page.value?.posts ?? []).filter((status) => !skip.has(status.id))]
})
const mine = useSelfCollections()
const pinnedCollections = computed<PinnedCollection[]>(() => {
  const resolved = new Map((profile.data.value?.pinned_collections ?? []).map((item) => [item.id, item]))
  const own = new Map((mine.data.value ?? []).map((item) => [item.id, item]))
  return props.display.pinned_collections.flatMap((id): PinnedCollection[] => {
    const known = resolved.get(id)
    const item = known ?? own.get(id)
    if (!item || item.visibility !== 'public' || item.post_count < 1) {
      return []
    }
    return [known ?? { ...item, previews: [] }]
  })
})
const phone = computed(() => device.value === 'phone')
const frame = ref<HTMLElement | null>(null)
const frameWidth = ref(0)
const contentWidth = computed(() => (phone.value ? 390 : 1000))
const zoom = computed(() =>
  frameWidth.value ? Math.min(phone.value ? 0.9 : 0.75, frameWidth.value / contentWidth.value) : 0.6,
)
let observer: ResizeObserver | null = null

onMounted(() => {
  observer = new ResizeObserver((entries) => {
    frameWidth.value = entries[0]?.contentRect.width ?? 0
  })
  watch(
    frame,
    (element, previous) => {
      if (previous) {
        observer?.unobserve(previous)
      }
      if (element) {
        observer?.observe(element)
      }
    },
    { immediate: true },
  )
})
onBeforeUnmount(() => observer?.disconnect())

watch(
  () => props.display.start,
  (start) => {
    tab.value = start
  },
)

watch(
  () => props.display.shares,
  (shares) => {
    if (!shares && tab.value === 'shares') {
      tab.value = 'posts'
    }
  },
)
</script>

<template>
  <div class="flex flex-col gap-4 rounded-tile bg-tile p-4 sm:p-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <p class="text-caption font-semibold tracking-[0.04em] text-mute uppercase">
        {{ t('webui.settings.profile_layout_preview.visitor_title') }}
      </p>
      <ChoiceChips v-model="device" :options="DEVICES" :label="t('webui.settings.profile_layout_preview.size')" />
    </div>

    <div v-if="!page" class="h-[520px] animate-pulse rounded-2xl bg-bg motion-reduce:animate-none" aria-hidden="true" />

    <div v-else ref="frame" class="w-full">
      <div
        class="mx-auto max-h-[calc(100dvh-10rem)] max-w-full overflow-x-hidden overflow-y-auto rounded-2xl bg-bg"
        :style="{ width: `${Math.floor(contentWidth * zoom)}px` }"
      >
        <div
          inert
          aria-hidden="true"
          data-profile-preview
          :data-device="device"
          class="flex flex-col gap-6 pb-6"
          :class="phone ? 'w-[390px]' : 'w-[1000px] px-8 pt-8'"
          :style="{ zoom }"
        >
          <div :class="phone ? 'px-4 pt-4' : ''">
            <ProfileHeader :profile="page" :variant="phone ? 'dock' : 'rail'" :statuses="posts" />
          </div>
          <ProfilePinnedCollections
            v-if="pinnedCollections.length"
            :collections="pinnedCollections"
            :kind="display.collection_style"
            :compact="phone"
            :see-all="false"
            :class="phone ? 'px-4' : '-mb-2'"
          />
          <div class="flex flex-col" :class="phone ? 'gap-3' : ''">
            <div class="relative flex flex-col" :class="phone ? 'gap-3' : ''">
              <ProfileTabs v-model="tab" :shares="display.shares" />
              <ProfileViewSwitch
                v-if="display.switch && tab !== 'collections'"
                :model-value="'layout'"
                :kind="display.posts"
                :variant="phone ? 'dock' : 'rail'"
                :class="phone ? 'mr-4 self-end' : 'absolute top-1 right-0'"
              />
            </div>
            <CollectionList
              v-if="tab === 'collections' && page.account"
              :account-id="page.account.id"
              :variant="phone ? 'dock' : 'rail'"
              public-only
            />
            <ProfilePosts v-else :statuses="posts" :pinned="pinnedIds" :display="display" :compact="phone" />
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
