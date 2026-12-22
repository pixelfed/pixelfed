<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { hostOf, type PortfolioViewModel } from '../model'

const props = withDefaults(
  defineProps<{
    model: PortfolioViewModel
    padded?: string
  }>(),
  {
    padded: 'mx-auto max-w-[1120px] px-6',
  },
)

const { t } = useI18n()
const host = computed(() => hostOf(props.model.urls.app))
</script>

<template>
  <footer
    class="flex w-full flex-wrap justify-between gap-3 border-t border-(--pf-line) pt-6 pb-12 text-[13px] text-(--pf-mute)"
    :class="padded"
  >
    <a
      v-if="model.settings.show_profile_button && model.urls.profile"
      :href="model.urls.profile"
      class="hover:text-(--pf-ink)"
    >
      {{ t('webui.portfolio.portfolio_footer.profile_link', { username: model.account.username, host }) }}
    </a>
    <span v-else>{{ model.account.username }}</span>
    <a href="https://pixelfed.org" class="hover:text-(--pf-ink)">
      {{ t('webui.portfolio.portfolio_footer.made_with') }}
    </a>
  </footer>
</template>
