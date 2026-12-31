<script setup lang="ts">
import SettingsLanding from '@/components/admin/SettingsLanding.vue'
import { inRange, useSettingsForm } from '@/composables/useSettingsForm'

const { form, options } = useSettingsForm()
</script>

<template>
  <section aria-labelledby="settings-title" class="flex flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
    <p v-if="form.general.restricted" class="text-small text-mute">
      Not shown while an account is required. People who are signed out go to the sign in page.
    </p>
    <SettingsLanding
      v-model="form.landing"
      :known="options.creators"
      :max="options.max_creators"
      :mosaic-minimum="options.mosaic_minimum"
      :likes-valid="inRange(form.landing.min_likes, 0, 100000)"
      :admins="options.admins"
      :domain="options.domain"
      :description="form.general.short_description || form.general.description"
    />
  </section>
</template>
