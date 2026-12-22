<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import Avatar from '@/components/Avatar.vue'
import MutualsModal from '@/components/profile/MutualsModal.vue'
import type { Account, ProfileMutuals } from '@/types/pixelfed'

const props = withDefaults(
  defineProps<{
    account: Account
    mutuals: ProfileMutuals | null
    center?: boolean
    ring?: 'bg' | 'surface'
    plain?: boolean
  }>(),
  {
    center: false,
    ring: 'bg',
    plain: false,
  },
)

const { t } = useI18n()
const open = ref(false)

const named = computed(() => (props.mutuals?.accounts ?? []).slice(0, 2))
const others = computed(() => Math.max(0, (props.mutuals?.count ?? 0) - named.value.length))
const sentence = computed(() => {
  if (named.value.length > 1) {
    return others.value > 0 ? 'webui.profile.mutuals.two_others' : 'webui.profile.mutuals.two'
  }
  return others.value > 0 ? 'webui.profile.mutuals.one_others' : 'webui.profile.mutuals.one'
})
const avatars = computed(() => (props.mutuals?.accounts ?? []).slice(0, 3))
</script>

<template>
  <div
    v-if="mutuals && mutuals.count > 0 && named.length"
    class="flex min-w-0 items-center gap-2 text-small text-mute"
    :class="center ? 'justify-center' : ''"
  >
    <span class="flex shrink-0 items-center pl-0.5" aria-hidden="true">
      <span
        v-for="(item, index) in avatars"
        :key="item.id"
        class="relative block rounded-full ring-2"
        :class="[ring === 'surface' ? 'ring-surface' : 'ring-bg', index > 0 ? '-ml-1.5' : '']"
        :style="{ zIndex: avatars.length - index }"
      >
        <Avatar :src="item.avatar" :name="item.username ?? item.acct" :size="20" />
      </span>
    </span>
    <I18nT :keypath="sentence" tag="span" scope="global" class="min-w-0">
      <template #first>
        <RouterLink :to="{ name: 'profile', params: { username: named[0].acct } }" class="font-semibold text-ink">
          {{ named[0].username ?? named[0].acct }}
        </RouterLink>
      </template>
      <template v-if="named.length > 1" #second>
        <RouterLink :to="{ name: 'profile', params: { username: named[1].acct } }" class="font-semibold text-ink">
          {{ named[1].username ?? named[1].acct }}
        </RouterLink>
      </template>
      <template v-if="others > 0" #others>
        <span v-if="plain">{{ t('webui.profile.mutuals.others', others) }}</span>
        <button v-else type="button" class="font-semibold text-ink hover:underline" @click="open = true">
          {{ t('webui.profile.mutuals.others', others) }}
        </button>
      </template>
    </I18nT>
    <MutualsModal v-if="open" :account="account" @close="open = false" />
  </div>
</template>
