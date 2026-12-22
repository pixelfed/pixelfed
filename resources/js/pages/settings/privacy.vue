<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { keys } from '@/api/keys'
import { fetchPrivacySettings, makeAccountPrivate, updatePrivacySettings } from '@/api/settings'
import ChoiceChips from '@/components/Settings/ChoiceChips.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import RadioList from '@/components/Settings/RadioList.vue'
import SelectInput from '@/components/Settings/SelectInput.vue'
import SettingsLinkRow from '@/components/Settings/SettingsLinkRow.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useProtectedCommentsAvailable } from '@/composables/useProtectedComments'
import { useSettingsResource } from '@/composables/useSettings'
import { getErrorMessage } from '@/lib/http'
import type { InteractionPolicy, PrivacySettings, PrivateMode } from '@/types/settings'

const { t } = useI18n()

const protectedAvailable = useProtectedCommentsAvailable()

const POLICY_OPTIONS = computed<{ key: InteractionPolicy; label: string }[]>(() => [
  { key: 'everyone', label: t('webui.settings.privacy.policy_everyone') },
  { key: 'followers', label: t('webui.common.followers') },
  { key: 'nobody', label: t('webui.settings.privacy.policy_nobody') },
])

const MODE_OPTIONS = computed<{ value: PrivateMode; label: string; hint: string }[]>(() => [
  {
    value: 'keep-all',
    label: t('webui.settings.privacy.mode_keep_all'),
    hint: t('webui.settings.privacy.mode_keep_all_hint'),
  },
  {
    value: 'mutual-only',
    label: t('webui.settings.privacy.mode_mutual_only'),
    hint: t('webui.settings.privacy.mode_mutual_only_hint'),
  },
  {
    value: 'only-followers',
    label: t('webui.settings.privacy.mode_only_followers'),
    hint: t('webui.settings.privacy.mode_only_followers_hint'),
  },
  {
    value: 'remove-all',
    label: t('webui.settings.privacy.mode_remove_all'),
    hint: t('webui.settings.privacy.mode_remove_all_hint'),
  },
])

const DURATION_OPTIONS = computed(() => [
  { value: '60', label: t('webui.settings.privacy.duration_hour') },
  { value: '1440', label: t('webui.settings.privacy.duration_day') },
  { value: '10080', label: t('webui.settings.privacy.duration_week') },
  { value: '43200', label: t('webui.settings.privacy.duration_month') },
  { value: '525600', label: t('webui.settings.privacy.duration_year') },
])

const queryClient = useQueryClient()
const privacy = useSettingsResource({
  section: 'privacy',
  fetch: fetchPrivacySettings,
  update: updatePrivacySettings,
  invalidateSession: true,
  onSaved: () => queryClient.invalidateQueries({ queryKey: keys.profiles() }),
})

const privateOpen = ref(false)
const publicOpen = ref(false)
const mode = ref<PrivateMode | null>('keep-all')
const duration = ref('1440')

const goPrivate = useMutation({
  mutationFn: makeAccountPrivate,
  onSuccess: (data: PrivacySettings) => {
    queryClient.setQueryData(keys.settings('privacy'), data)
    queryClient.invalidateQueries({ queryKey: keys.session() })
    privateOpen.value = false
  },
})

const settings = computed(() => privacy.data.value)
const isPrivate = computed(() => !!settings.value?.is_private)

function onPrivateToggle(value: boolean) {
  if (value) {
    mode.value = 'keep-all'
    goPrivate.reset()
    privateOpen.value = true
  } else {
    publicOpen.value = true
  }
}

function confirmPrivate({ password }: { password: string }) {
  if (!mode.value) {
    return
  }
  goPrivate.mutate({
    mode: mode.value,
    password,
    ...(mode.value === 'only-followers' ? { duration: Number(duration.value) } : {}),
  })
}

function confirmPublic() {
  privacy.save({ is_private: false })
  publicOpen.value = false
}

function setPolicy(field: 'can_feature' | 'can_quote' | 'can_collect', value: InteractionPolicy) {
  if (settings.value && settings.value[field] !== value) {
    privacy.save({ [field]: value })
  }
}
</script>

<template>
  <SettingsPage page="Privacy" :title="t('webui.common.privacy')" :status="privacy.status.value">
    <SettingsSkeleton v-if="privacy.query.isPending.value" :rows="6" />
    <SettingsLoadError v-else-if="privacy.query.isError.value" @retry="privacy.query.refetch()" />

    <template v-else-if="settings">
      <SettingsSection :title="t('webui.settings.privacy.account_privacy')">
        <SwitchRow
          :model-value="settings.is_private"
          :label="t('webui.settings.privacy.private_account')"
          :hint="t('webui.settings.privacy.private_account_hint')"
          @update:model-value="onPrivateToggle"
        />
      </SettingsSection>

      <SettingsSection :title="t('webui.settings.privacy.discoverability')">
        <SwitchRow
          :model-value="settings.crawlable && !isPrivate"
          :label="t('webui.settings.privacy.search_indexing')"
          :hint="
            isPrivate
              ? t('webui.settings.privacy.unavailable_private')
              : t('webui.settings.privacy.search_indexing_hint')
          "
          :disabled="isPrivate"
          @update:model-value="(value) => privacy.save({ crawlable: value })"
        />
        <SwitchRow
          :model-value="settings.indexable"
          :label="t('webui.settings.privacy.show_in_search')"
          :hint="t('webui.settings.privacy.show_in_search_hint')"
          @update:model-value="(value) => privacy.save({ indexable: value })"
        />
        <SwitchRow
          :model-value="settings.is_suggestable && !isPrivate"
          :label="t('webui.settings.privacy.suggest_account')"
          :hint="
            isPrivate
              ? 'Not available while your account is private.'
              : t('webui.settings.privacy.suggest_account_hint')
          "
          :disabled="isPrivate"
          @update:model-value="(value) => privacy.save({ is_suggestable: value })"
        />
      </SettingsSection>

      <SettingsSection :title="t('webui.settings.privacy.messages')">
        <SwitchRow
          :model-value="settings.public_dm"
          :label="t('webui.settings.privacy.messages_from_anyone')"
          :hint="t('webui.settings.privacy.messages_from_anyone_hint')"
          @update:model-value="(value) => privacy.save({ public_dm: value })"
        />
      </SettingsSection>

      <SettingsSection :title="t('webui.common.profile')">
        <SwitchRow
          :model-value="settings.show_profile_follower_count"
          :label="t('webui.settings.privacy.show_followers')"
          :hint="t('webui.settings.privacy.show_followers_hint')"
          @update:model-value="(value) => privacy.save({ show_profile_follower_count: value })"
        />
        <SwitchRow
          :model-value="settings.show_profile_following_count"
          :label="t('webui.settings.privacy.show_following')"
          :hint="t('webui.settings.privacy.show_following_hint')"
          @update:model-value="(value) => privacy.save({ show_profile_following_count: value })"
        />
        <div
          v-if="!settings.show_profile_follower_count || !settings.show_profile_following_count"
          class="ml-0.5 border-l-2 border-line pl-4"
          data-counts-to-self
        >
          <SwitchRow
            :model-value="settings.show_counts_to_self"
            :label="t('webui.settings.privacy.show_to_self')"
            :hint="t('webui.settings.privacy.show_to_self_hint')"
            @update:model-value="(value) => privacy.save({ show_counts_to_self: value })"
          />
        </div>
      </SettingsSection>

      <SettingsSection :title="t('webui.settings.shared.sharing')">
        <SwitchRow
          :model-value="!settings.disable_embeds"
          :label="t('webui.settings.privacy.allow_embeds')"
          :hint="t('webui.settings.privacy.allow_embeds_hint')"
          @update:model-value="(value) => privacy.save({ disable_embeds: !value })"
        />
        <SwitchRow
          :model-value="settings.allow_story_shares"
          :label="t('webui.settings.privacy.story_shares')"
          :hint="t('webui.settings.privacy.story_shares_hint')"
          @update:model-value="(value) => privacy.save({ allow_story_shares: value })"
        />
        <template v-if="!isPrivate">
          <SwitchRow
            :model-value="settings.show_atom"
            :label="t('webui.settings.privacy.atom_feed')"
            :hint="t('webui.settings.privacy.atom_feed_hint')"
            @update:model-value="(value) => privacy.save({ show_atom: value })"
          />
          <a
            v-if="settings.show_atom && settings.atom_url"
            :href="settings.atom_url"
            target="_blank"
            rel="noopener noreferrer"
            class="flex min-h-touch items-center truncate text-small font-semibold text-accent"
          >
            {{ settings.atom_url }}
          </a>
        </template>
      </SettingsSection>

      <SettingsSection v-if="settings.signed_fetch_available" :title="t('webui.settings.privacy.other_servers')">
        <SwitchRow
          :model-value="settings.signed_fetch_server || settings.require_signed_fetch"
          :label="t('webui.settings.privacy.signed_requests')"
          :hint="
            settings.signed_fetch_server
              ? t('webui.settings.privacy.signed_requests_hint_server')
              : 'Other servers have to identify themselves to load your profile and posts, and servers you block can\'t. A few older servers may not be able to show your posts.'
          "
          :disabled="settings.signed_fetch_server"
          @update:model-value="(value) => privacy.save({ require_signed_fetch: value })"
        />
      </SettingsSection>

      <section :aria-label="t('webui.settings.privacy.interactions')" class="flex flex-col gap-5">
        <h3 class="-mb-3 text-small font-semibold text-mute">{{ t('webui.settings.privacy.interactions') }}</h3>

        <div class="flex flex-col gap-2.5">
          <div class="flex flex-col gap-0.5">
            <span class="text-[15px]">{{ t('webui.settings.privacy.who_can_feature') }}</span>
            <span class="text-caption text-pretty text-mute">
              {{ t('webui.settings.privacy.who_can_feature_hint') }}
            </span>
          </div>
          <ChoiceChips
            :model-value="settings.can_feature"
            :options="POLICY_OPTIONS"
            :label="t('webui.settings.privacy.who_can_feature')"
            @update:model-value="(value) => setPolicy('can_feature', value)"
          />
        </div>

        <div class="flex flex-col gap-2.5">
          <div class="flex flex-col gap-0.5">
            <span class="text-[15px]">{{ t('webui.settings.privacy.who_can_quote') }}</span>
            <span class="text-caption text-pretty text-mute">
              {{ t('webui.settings.privacy.who_can_quote_hint') }}
            </span>
          </div>
          <ChoiceChips
            :model-value="settings.can_quote"
            :options="POLICY_OPTIONS"
            :label="t('webui.settings.privacy.who_can_quote')"
            @update:model-value="(value) => setPolicy('can_quote', value)"
          />
        </div>

        <div class="flex flex-col gap-2.5">
          <div class="flex flex-col gap-0.5">
            <span class="text-[15px]">{{ t('webui.settings.privacy.who_can_collect') }}</span>
            <span class="text-caption text-pretty text-mute">
              {{ t('webui.settings.privacy.who_can_collect_hint') }}
            </span>
          </div>
          <ChoiceChips
            :model-value="settings.can_collect"
            :options="POLICY_OPTIONS"
            :label="t('webui.settings.privacy.who_can_collect')"
            @update:model-value="(value) => setPolicy('can_collect', value)"
          />
        </div>
      </section>

      <SettingsSection :title="t('webui.settings.privacy.manage')">
        <SettingsLinkRow :label="t('webui.settings.shared.featured_collections')" :to="{ name: 'settingsFeatured' }" />
        <SettingsLinkRow :label="t('webui.settings.shared.quotes_of_your_posts')" :to="{ name: 'settingsQuotes' }" />
        <SettingsLinkRow
          v-if="protectedAvailable"
          :label="t('webui.settings.shared.blocked_from_commenting')"
          :to="{ name: 'settingsCommentBlocks' }"
        />
      </SettingsSection>
    </template>
  </SettingsPage>

  <ConfirmModal
    v-if="privateOpen"
    :title="t('webui.settings.privacy.make_private_title')"
    :body="t('webui.settings.privacy.make_private_body')"
    :confirm-label="t('webui.settings.privacy.make_private')"
    :pending-label="t('webui.common.saving')"
    require-password
    :pending="goPrivate.isPending.value"
    :error="goPrivate.isError.value ? getErrorMessage(goPrivate.error.value) : ''"
    @confirm="confirmPrivate"
    @close="privateOpen = false"
  >
    <RadioList
      v-model="mode"
      name="private-mode"
      :options="MODE_OPTIONS"
      :legend="t('webui.settings.privacy.existing_followers')"
    />
    <div v-if="mode === 'only-followers'" class="flex flex-col gap-1.5">
      <label for="private-duration" class="text-small font-semibold text-mute">
        {{ t('webui.settings.privacy.remove_followers_from') }}
      </label>
      <SelectInput id="private-duration" v-model="duration" :options="DURATION_OPTIONS" />
    </div>
  </ConfirmModal>

  <ConfirmModal
    v-if="publicOpen"
    :title="t('webui.settings.privacy.make_public_title')"
    :body="t('webui.settings.privacy.make_public_body')"
    :confirm-label="t('webui.settings.privacy.make_public')"
    @confirm="confirmPublic"
    @close="publicOpen = false"
  />
</template>
