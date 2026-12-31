<script setup lang="ts">
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import SettingsRules from '@/components/admin/SettingsRules.vue'
import FormField from '@/components/FormField.vue'
import { useSettingsForm } from '@/composables/useSettingsForm'
import { inputClass, selectClass, textareaClass } from '@/utils/form'

const { form, options } = useSettingsForm()
</script>

<template>
  <section aria-labelledby="settings-title" class="flex flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
    <p class="text-small text-mute">
      The server name, logo and colors are in
      <RouterLink :to="{ name: 'adminSettings', params: { section: 'branding' } }" class="font-semibold text-accent">
        Branding
      </RouterLink>
      .
    </p>
    <FormField label="Short description" for="st-short" :count="form.general.short_description.length" :max="500">
      <textarea
        id="st-short"
        v-model="form.general.short_description"
        rows="3"
        maxlength="500"
        :class="textareaClass"
        class="resize-y bg-surface"
      />
    </FormField>
    <p class="-mt-2 text-small text-mute">Shown on the landing page and in server directories.</p>
    <FormField label="About page" for="st-about" :count="form.general.description.length" :max="10000">
      <textarea
        id="st-about"
        v-model="form.general.description"
        rows="5"
        maxlength="10000"
        :class="textareaClass"
        class="resize-y bg-surface"
      />
    </FormField>
    <div class="grid gap-3.5 sm:grid-cols-2">
      <FormField label="Contact email" for="st-email">
        <input
          id="st-email"
          v-model="form.general.contact_email"
          type="email"
          placeholder="admin@example.com"
          :class="inputClass"
          class="bg-surface"
        />
      </FormField>
      <FormField label="Admin account" for="st-admin">
        <select id="st-admin" v-model="form.general.admin" :class="selectClass" class="bg-surface">
          <option :value="null">Nobody listed</option>
          <option v-for="admin in options.admins" :key="admin.profile_id" :value="admin.profile_id">
            @{{ admin.username }}
          </option>
        </select>
      </FormField>
    </div>
    <div class="flex flex-col">
      <AdminSwitchRow
        v-model="form.general.restricted"
        label="Require an account to see anything"
        hint="People who are signed out only get the sign in, sign up and legal pages, and other servers have to sign their requests. Photos and videos stay reachable by their direct links."
      />
      <AdminSwitchRow
        v-model="form.general.show_directory"
        label="Show the people directory"
        hint="On the landing page for people who are signed out"
      />
    </div>
    <div class="flex flex-col gap-2.5 border-t border-line pt-4">
      <div class="flex flex-col">
        <h3 class="text-body-lg font-semibold">Rules</h3>
        <span class="text-small text-mute">Up to {{ options.max_rules }}, in the order people see them</span>
      </div>
      <SettingsRules v-model="form.general.rules" :max="options.max_rules" :suggestions="options.suggested_rules" />
    </div>
  </section>
</template>
