<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import KitFaces from '@/components/KitFaces.vue'
import KitMosaic from '@/components/KitMosaic.vue'
import KitPhotoStrip from '@/components/KitPhotoStrip.vue'
import StarterKitEditor from '@/components/StarterKitEditor.vue'
import { useAccountStarterKits } from '@/composables/useStarterKits'
import type { StarterKit, StarterKitSummary } from '@/types/pixelfed'
import { pluralize } from '@/utils/format'
import { KIT_DEFAULT_MAX_ITEMS } from '@/utils/starterKits'

const props = withDefaults(
  defineProps<{
    accountId: string
    variant?: 'rail' | 'dock'
    isSelf?: boolean
  }>(),
  {
    variant: 'rail',
    isSelf: false,
  },
)

const route = useRoute()
const router = useRouter()
const creating = ref(false)
const query = useAccountStarterKits(() => props.accountId)

const kits = computed(() => query.data.value?.data ?? [])
const style = computed(() => query.data.value?.meta.kit_style ?? 'covers')
const canCreate = computed(() => props.isSelf && query.data.value?.meta.can_create !== false)
const maxItems = computed(() => query.data.value?.meta.max_items ?? KIT_DEFAULT_MAX_ITEMS)
const createNote = computed(() => query.data.value?.meta.create_note ?? null)
const dock = computed(() => props.variant === 'dock')

watch(
  () => props.isSelf,
  (self) => {
    if (route.query.create !== 'kit') {
      return
    }
    creating.value = self
    router.replace({ query: { ...route.query, create: undefined } })
  },
  { immediate: true },
)

function to(kit: StarterKit) {
  return { name: 'starterKit', params: { id: kit.id } }
}

function sub(kit: StarterKitSummary, withTopic: boolean): string {
  const count = pluralize(kit.item_count, 'account', 'accounts')
  const base = withTopic && kit.tag ? `${count} · #${kit.tag.name}` : count
  return kit.hidden_by_staff ? `${base} · Hidden by staff` : base
}

function hideCovers(kit: StarterKitSummary): boolean {
  return kit.sensitive && !props.isSelf
}

function onCreated(kit: StarterKit) {
  creating.value = false
  router.push(to(kit))
}
</script>

<template>
  <div
    v-if="query.isPending.value"
    class="grid animate-pulse grid-cols-[repeat(auto-fill,minmax(min(260px,100%),1fr))] gap-3 pt-1 motion-reduce:animate-none"
    aria-hidden="true"
  >
    <span v-for="n in 3" :key="n" class="h-32 rounded-[18px] bg-tile" />
  </div>

  <p v-else-if="query.isError.value" class="py-10 text-center text-mute">Starter kits did not load.</p>

  <p
    v-else-if="kits.length === 0 && !isSelf && query.data.value?.meta.syncing"
    class="flex items-center justify-center gap-2 py-10 text-mute"
    role="status"
    data-kits-syncing
  >
    <AppIcon name="refresh-outline" :size="17" class="animate-spin motion-reduce:animate-none" />
    Getting starter kits
  </p>

  <p v-else-if="kits.length === 0 && !isSelf" class="py-10 text-center text-mute">No starter kits yet.</p>

  <div v-else class="flex flex-col gap-4 pt-1" :data-kit-style="style">
    <p v-if="isSelf && kits.length === 0" class="text-pretty text-mute">
      Put together people worth following and share them with one link.
    </p>

    <ul
      v-if="style === 'faces'"
      class="grid gap-3"
      :class="dock ? 'grid-cols-1' : 'grid-cols-[repeat(auto-fill,minmax(min(300px,100%),1fr))]'"
      aria-label="Starter kits"
    >
      <li v-if="canCreate" class="flex">
        <button
          type="button"
          class="flex min-h-[124px] flex-1 flex-col items-center justify-center gap-2 rounded-[18px] border-[1.5px] border-dashed border-edge text-[14px] font-semibold hover:border-ink"
          data-new-kit
          @click="creating = true"
        >
          <AppIcon name="add" :size="22" />
          New starter kit
        </button>
      </li>
      <li v-for="kit in kits" :key="kit.id" class="flex">
        <RouterLink
          :to="to(kit)"
          class="flex min-w-0 flex-1 flex-col gap-3 rounded-[18px] border border-line p-4 hover:border-edge"
          data-kit-card
        >
          <KitFaces :faces="kit.faces" :size="dock ? 36 : 40" :extra="kit.item_count - kit.faces.length" />
          <span class="flex min-w-0 flex-col gap-0.5">
            <span class="flex items-center gap-2">
              <span class="truncate font-semibold" :class="dock ? 'text-[15px]' : 'text-[16px]'">{{ kit.name }}</span>
              <span
                v-if="!kit.discoverable"
                class="shrink-0 rounded-full bg-tile px-2 py-0.5 text-caption font-semibold"
              >
                Unlisted
              </span>
            </span>
            <span class="truncate text-small text-mute">{{ sub(kit, true) }}</span>
          </span>
        </RouterLink>
      </li>
    </ul>

    <ul v-else-if="style === 'rows'" class="mx-auto flex w-full max-w-[620px] flex-col" aria-label="Starter kits">
      <li v-if="canCreate">
        <button
          type="button"
          class="flex min-h-[76px] w-full items-center gap-3.5 border-b border-line text-left"
          data-new-kit
          @click="creating = true"
        >
          <span
            class="flex size-14 shrink-0 items-center justify-center rounded-xl border-[1.5px] border-dashed border-edge"
          >
            <AppIcon name="add" :size="22" />
          </span>
          <span class="text-[15px] font-semibold">New starter kit</span>
        </button>
      </li>
      <li v-for="kit in kits" :key="kit.id">
        <RouterLink :to="to(kit)" class="flex min-h-[76px] items-center gap-3.5 border-b border-line" data-kit-card>
          <KitMosaic :faces="kit.faces" :size="56" />
          <span class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span class="truncate text-[15px] font-semibold">{{ kit.name }}</span>
            <span class="truncate text-small text-mute">
              {{ kit.discoverable ? sub(kit, false) : `${sub(kit, false)} · Unlisted` }}
            </span>
          </span>
          <AppIcon name="chevron-forward" :size="18" class="shrink-0 text-mute" />
        </RouterLink>
      </li>
    </ul>

    <ul
      v-else
      class="grid gap-x-3 gap-y-4"
      :class="
        dock
          ? 'grid-cols-[repeat(auto-fill,minmax(min(150px,100%),1fr))]'
          : 'grid-cols-[repeat(auto-fill,minmax(min(240px,100%),1fr))]'
      "
      aria-label="Starter kits"
    >
      <li v-if="canCreate">
        <button
          type="button"
          class="group flex w-full min-w-0 flex-col gap-2.5 text-left"
          data-new-kit
          @click="creating = true"
        >
          <span
            class="flex aspect-[2/1] items-center justify-center rounded-[14px] border-[1.5px] border-dashed border-edge text-mute group-hover:border-ink group-hover:text-ink"
          >
            <AppIcon name="add" :size="28" />
          </span>
          <span class="flex flex-col gap-0.5 pt-3">
            <span class="truncate text-[15px] font-semibold">New starter kit</span>
            <span class="text-caption text-mute">Up to {{ maxItems }} people</span>
          </span>
        </button>
      </li>
      <li v-for="kit in kits" :key="kit.id">
        <RouterLink :to="to(kit)" class="flex min-w-0 flex-col gap-2.5" data-kit-card>
          <span class="relative block">
            <KitPhotoStrip
              v-if="kit.covers.length"
              :previews="kit.covers"
              :count="3"
              :hidden="hideCovers(kit)"
              fill
              class="aspect-[2/1] gap-0.5 rounded-[14px]"
            />
            <span v-else class="flex aspect-[2/1] items-center justify-center rounded-[14px] bg-tile">
              <KitFaces :faces="kit.faces.slice(0, 4)" :size="dock ? 32 : 40" />
            </span>
            <span v-if="kit.covers.length" class="absolute -bottom-3.5 left-2.5">
              <KitFaces :faces="kit.faces.slice(0, 4)" :size="30" />
            </span>
          </span>
          <span class="flex min-w-0 flex-col gap-0.5 pt-3">
            <span class="truncate font-semibold" :class="dock ? 'text-[14px]' : 'text-[15px]'">{{ kit.name }}</span>
            <span class="truncate text-caption text-mute">
              {{ kit.discoverable ? sub(kit, false) : `${sub(kit, false)} · Unlisted` }}
            </span>
          </span>
        </RouterLink>
      </li>
    </ul>

    <p v-if="isSelf && !canCreate" class="text-caption text-mute">
      {{ createNote ?? "You've made as many starter kits as you can." }}
    </p>
  </div>

  <StarterKitEditor v-if="creating" :max-items="maxItems" @close="creating = false" @saved="onCreated" />
</template>
