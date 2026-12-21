<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { keys } from '@/api/keys'
import FollowButton from '@/components/FollowButton.vue'
import ProfileMenu from '@/components/profile/ProfileMenu.vue'
import { usePortfolioLink } from '@/composables/usePortfolio'
import { appConfig } from '@/lib/config'
import type { Account } from '@/types/pixelfed'

const props = withDefaults(
  defineProps<{
    account: Account
    isSelf?: boolean
    grow?: boolean
    bordered?: boolean
    message?: boolean
    placement?: 'bottom-end' | 'bottom-center'
  }>(),
  {
    isSelf: false,
    grow: false,
    bordered: false,
    message: true,
    placement: 'bottom-end',
  },
)

const { t } = useI18n()
const guest = appConfig.guest
const portfolio = usePortfolioLink(() => props.account)
const showsMessage = computed(() => !props.isSelf && !guest && props.message)
const portfolioInRow = computed(() => !!portfolio.data.value && (!props.grow || props.isSelf || !showsMessage.value))
const portfolioInMenu = computed(() => (portfolio.data.value && !portfolioInRow.value ? portfolio.data.value : null))
const queryClient = useQueryClient()

function remember() {
  queryClient.setQueryData(keys.account(props.account.id), props.account)
}

const secondary =
  'inline-flex h-touch items-center justify-center rounded-full border-[1.5px] border-ink px-[18px] text-[15px] font-semibold'
</script>

<template>
  <div class="flex items-center gap-2" :class="grow ? 'w-full' : 'flex-wrap'">
    <RouterLink v-if="isSelf" to="/settings/profile/edit" :class="[secondary, grow ? 'flex-1' : '']">
      {{ t('webui.profile.actions.edit_profile') }}
    </RouterLink>
    <template v-else>
      <FollowButton :account="account" variant="pill" :class="grow ? 'flex-1' : ''" />
      <RouterLink
        v-if="!guest && message"
        :to="{ name: 'messages', query: { to: account.id } }"
        data-profile-message
        :class="[secondary, grow ? 'flex-1' : '']"
        @click="remember"
      >
        {{ t('webui.common.message') }}
      </RouterLink>
    </template>
    <a
      v-if="portfolioInRow"
      :href="portfolio.data.value ?? ''"
      :class="[secondary, grow ? 'flex-1' : '']"
      data-profile-portfolio
    >
      {{ t('webui.profile.portfolio') }}
    </a>
    <div class="relative shrink-0">
      <ProfileMenu
        :account="account"
        :is-self="isSelf"
        :bordered="bordered"
        :placement="placement"
        :portfolio="portfolioInMenu"
      />
    </div>
  </div>
</template>
