<script setup lang="ts">
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import SettingsBanner from '@/components/admin/SettingsBanner.vue'
import { useSettingsForm } from '@/composables/useSettingsForm'

const { data, form, showNotice } = useSettingsForm()
</script>

<template>
  <section aria-labelledby="settings-title" class="flex flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
    <SettingsBanner :banner="data.banner" @notice="showNotice" />
    <div class="flex flex-col">
      <AdminSwitchRow
        v-model="form.appearance.static_header"
        label="Static header"
        hint="Keeps the top bar in view while scrolling, for signed-out visitors and anyone who hasn't changed it in Appearance. Applies to the Dock and Pill layouts."
      />
      <AdminSwitchRow
        v-model="form.appearance.static_header_locked"
        label="Use it for everyone"
        :hint="
          form.appearance.static_header_locked
            ? `Everyone gets the header ${form.appearance.static_header ? 'pinned' : 'scrolling away'}, and the switch is hidden from Appearance.`
            : 'People can still turn it on or off for themselves in Appearance.'
        "
      />
    </div>
  </section>
</template>
