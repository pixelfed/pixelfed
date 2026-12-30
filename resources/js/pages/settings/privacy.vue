<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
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

const POLICY_OPTIONS: { key: InteractionPolicy; label: string }[] = [
  { key: 'everyone', label: 'Everyone' },
  { key: 'followers', label: 'Followers' },
  { key: 'nobody', label: 'Nobody' },
]

const protectedAvailable = useProtectedCommentsAvailable()

const MODE_OPTIONS: { value: PrivateMode; label: string; hint: string }[] = [
  { value: 'keep-all', label: 'Keep all followers', hint: 'Everyone who follows you now keeps seeing your posts.' },
  { value: 'mutual-only', label: 'Keep people you follow back', hint: 'Remove followers you do not follow.' },
  {
    value: 'only-followers',
    label: 'Remove recent followers',
    hint: 'Remove anyone who followed you in the time you pick.',
  },
  { value: 'remove-all', label: 'Remove all followers', hint: 'Everyone will need to request to follow you again.' },
]

const DURATION_OPTIONS = [
  { value: '60', label: 'The last hour' },
  { value: '1440', label: 'The last day' },
  { value: '10080', label: 'The last week' },
  { value: '43200', label: 'The last month' },
  { value: '525600', label: 'The last year' },
]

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
  <SettingsPage page="Privacy" title="Privacy" :status="privacy.status.value">
    <SettingsSkeleton v-if="privacy.query.isPending.value" :rows="6" />
    <SettingsLoadError v-else-if="privacy.query.isError.value" @retry="privacy.query.refetch()" />

    <template v-else-if="settings">
      <SettingsSection title="Account privacy">
        <SwitchRow
          :model-value="settings.is_private"
          label="Private account"
          hint="New followers need your approval, and only followers see your posts."
          @update:model-value="onPrivateToggle"
        />
      </SettingsSection>

      <SettingsSection title="Discoverability">
        <SwitchRow
          :model-value="settings.crawlable && !isPrivate"
          label="Search engine indexing"
          :hint="
            isPrivate
              ? 'Not available while your account is private.'
              : 'Let search engines like Google list your profile.'
          "
          :disabled="isPrivate"
          @update:model-value="(value) => privacy.save({ crawlable: value })"
        />
        <SwitchRow
          :model-value="settings.indexable"
          label="Show posts in search"
          hint="Your public posts can appear in search results on Pixelfed and other servers."
          @update:model-value="(value) => privacy.save({ indexable: value })"
        />
        <SwitchRow
          :model-value="settings.is_suggestable && !isPrivate"
          label="Suggest my account"
          :hint="
            isPrivate
              ? 'Not available while your account is private.'
              : 'Show your profile in the directory and in suggestions to others.'
          "
          :disabled="isPrivate"
          @update:model-value="(value) => privacy.save({ is_suggestable: value })"
        />
      </SettingsSection>

      <SettingsSection title="Messages">
        <SwitchRow
          :model-value="settings.public_dm"
          label="Messages from anyone"
          hint="When off, messages from people you don't follow go to Requests, and you don't get a notification."
          @update:model-value="(value) => privacy.save({ public_dm: value })"
        />
      </SettingsSection>

      <SettingsSection title="Profile">
        <SwitchRow
          :model-value="settings.show_profile_follower_count"
          label="Show followers"
          hint="Your follower count and list on your profile."
          @update:model-value="(value) => privacy.save({ show_profile_follower_count: value })"
        />
        <SwitchRow
          :model-value="settings.show_profile_following_count"
          label="Show following"
          hint="The count and list of accounts you follow."
          @update:model-value="(value) => privacy.save({ show_profile_following_count: value })"
        />
        <div
          v-if="!settings.show_profile_follower_count || !settings.show_profile_following_count"
          class="ml-0.5 border-l-2 border-line pl-4"
          data-counts-to-self
        >
          <SwitchRow
            :model-value="settings.show_counts_to_self"
            label="Still show them to me"
            hint="When hidden, you still see your own counts and lists."
            @update:model-value="(value) => privacy.save({ show_counts_to_self: value })"
          />
        </div>
      </SettingsSection>

      <SettingsSection title="Sharing">
        <SwitchRow
          :model-value="!settings.disable_embeds"
          label="Allow embeds"
          hint="Other websites can embed your posts and profile."
          @update:model-value="(value) => privacy.save({ disable_embeds: !value })"
        />
        <SwitchRow
          :model-value="settings.allow_story_shares"
          label="Let people add my posts to their stories"
          hint="Public posts only. You get a notification each time."
          @update:model-value="(value) => privacy.save({ allow_story_shares: value })"
        />
        <template v-if="!isPrivate">
          <SwitchRow
            :model-value="settings.show_atom"
            label="Atom feed"
            hint="Publish your public posts as a feed people can follow in a feed reader."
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

      <SettingsSection v-if="settings.signed_fetch_available" title="Other servers">
        <SwitchRow
          :model-value="settings.signed_fetch_server || settings.require_signed_fetch"
          label="Require signed requests"
          :hint="
            settings.signed_fetch_server
              ? 'This server requires it for everyone. Other servers have to identify themselves to load your profile and posts.'
              : 'Other servers have to identify themselves to load your profile and posts, and servers you block can\'t. A few older servers may not be able to show your posts.'
          "
          :disabled="settings.signed_fetch_server"
          @update:model-value="(value) => privacy.save({ require_signed_fetch: value })"
        />
      </SettingsSection>

      <section aria-label="Interactions" class="flex flex-col gap-5">
        <h3 class="-mb-3 text-small font-semibold text-mute">Interactions</h3>

        <div class="flex flex-col gap-2.5">
          <div class="flex flex-col gap-0.5">
            <span class="text-[15px]">Who can feature you</span>
            <span class="text-caption text-pretty text-mute">
              People on other servers can add you to featured collections, sometimes called starter packs.
            </span>
          </div>
          <ChoiceChips
            :model-value="settings.can_feature"
            :options="POLICY_OPTIONS"
            label="Who can feature you"
            @update:model-value="(value) => setPolicy('can_feature', value)"
          />
        </div>

        <div class="flex flex-col gap-2.5">
          <div class="flex flex-col gap-0.5">
            <span class="text-[15px]">Who can quote your posts</span>
            <span class="text-caption text-pretty text-mute">
              The default for public and unlisted posts. Followers-only posts can never be quoted.
            </span>
          </div>
          <ChoiceChips
            :model-value="settings.can_quote"
            :options="POLICY_OPTIONS"
            label="Who can quote your posts"
            @update:model-value="(value) => setPolicy('can_quote', value)"
          />
        </div>

        <div class="flex flex-col gap-2.5">
          <div class="flex flex-col gap-0.5">
            <span class="text-[15px]">Who can add your posts to collections</span>
            <span class="text-caption text-pretty text-mute">
              Also applies to posts already collected. Unlisted and followers-only posts are never collectable.
            </span>
          </div>
          <ChoiceChips
            :model-value="settings.can_collect"
            :options="POLICY_OPTIONS"
            label="Who can add your posts to collections"
            @update:model-value="(value) => setPolicy('can_collect', value)"
          />
        </div>
      </section>

      <SettingsSection title="Manage">
        <SettingsLinkRow label="Featured collections" :to="{ name: 'settingsFeatured' }" />
        <SettingsLinkRow label="Quotes of your posts" :to="{ name: 'settingsQuotes' }" />
        <SettingsLinkRow
          v-if="protectedAvailable"
          label="Blocked from commenting"
          :to="{ name: 'settingsCommentBlocks' }"
        />
      </SettingsSection>
    </template>
  </SettingsPage>

  <ConfirmModal
    v-if="privateOpen"
    title="Make account private"
    body="Only approved followers will see your posts. What should happen to people who already follow you?"
    confirm-label="Make private"
    pending-label="Saving"
    require-password
    :pending="goPrivate.isPending.value"
    :error="goPrivate.isError.value ? getErrorMessage(goPrivate.error.value) : ''"
    @confirm="confirmPrivate"
    @close="privateOpen = false"
  >
    <RadioList v-model="mode" name="private-mode" :options="MODE_OPTIONS" legend="Existing followers" />
    <div v-if="mode === 'only-followers'" class="flex flex-col gap-1.5">
      <label for="private-duration" class="text-small font-semibold text-mute">Remove followers from</label>
      <SelectInput id="private-duration" v-model="duration" :options="DURATION_OPTIONS" />
    </div>
  </ConfirmModal>

  <ConfirmModal
    v-if="publicOpen"
    title="Make account public"
    body="Anyone will be able to see your posts and follow you without approval."
    confirm-label="Make public"
    @confirm="confirmPublic"
    @close="publicOpen = false"
  />
</template>
