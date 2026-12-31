<script setup lang="ts">
import { RouterLink } from 'vue-router'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import SettingsTranslation from '@/components/admin/SettingsTranslation.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useSettingsForm } from '@/composables/useSettingsForm'
import { textButton } from '@/utils/form'

const { can } = useAdminSession()
const { data, form } = useSettingsForm()
</script>

<template>
  <section aria-labelledby="settings-title" class="flex flex-col gap-2 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
    <AdminSwitchRow
      v-model="form.federation.activitypub"
      label="Federation"
      hint="Follow and be followed by people on other servers. Off makes this server stand alone."
    />
    <AdminSwitchRow
      v-model="form.federation.authorized_fetch"
      label="Only answer signed requests"
      hint="Other servers must sign requests to read posts, collections and full profiles, so blocks apply to them too. A few older servers can't fetch from here. When off, people can still turn it on for their own account."
    />
    <AdminSwitchRow
      v-model="form.federation.backfill_replies"
      label="Fetch missing replies"
      hint="When someone opens a post from another server, check that server for replies we haven't seen yet"
    />
    <AdminSwitchRow
      v-model="form.federation.backfill_profiles"
      label="Fetch recent posts"
      hint="When someone opens or follows a profile from another server, load its latest posts from that server"
    />
    <AdminSwitchRow
      v-model="form.federation.migration"
      label="Account moves"
      hint="Let people move their account here from another server, and away from here"
    />
    <AdminSwitchRow
      v-model="form.federation.alt_text"
      label="Send alt text added later"
      hint="When someone adds alt text to a post from the last year, send it to other servers. Mastodon shows those posts as edited and tells people who boosted them."
    />
    <SettingsTranslation
      v-model:enabled="form.federation.translation"
      v-model:source="form.federation.translation_source"
    />
    <p class="flex flex-col gap-0.5 border-t border-line pt-3 text-small" data-island-note>
      <span class="font-semibold">Island mode is {{ data?.federation.island ? 'on' : 'off' }}</span>
      <span class="text-mute">
        {{
          data?.federation.island
            ? 'Only allowed servers can federate with this server, and every server has to sign its requests.'
            : 'Turn it on from the Servers page to only federate with servers you allow.'
        }}
      </span>
    </p>
    <div class="flex flex-wrap gap-x-5 gap-y-1 border-t border-line pt-3">
      <RouterLink v-if="can('delivery')" :to="{ name: 'adminDelivery' }" :class="textButton">
        Delivery settings
      </RouterLink>
      <RouterLink v-if="can('servers')" :to="{ name: 'adminServers' }" :class="textButton">
        Servers and Island mode
      </RouterLink>
      <RouterLink v-if="can('emoji')" :to="{ name: 'adminEmoji' }" :class="textButton">
        Custom emoji from other servers
      </RouterLink>
      <RouterLink v-if="can('stories')" :to="{ name: 'adminStories' }" :class="textButton">Stories</RouterLink>
    </div>
  </section>
</template>
