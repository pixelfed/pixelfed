<script setup lang="ts">
import { ref } from 'vue'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import FormField from '@/components/FormField.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useSettingsForm } from '@/composables/useSettingsForm'
import { textareaClass } from '@/utils/form'

const { base, form } = useSettingsForm()

const confirmOauth = ref(false)

function setOauth(value: boolean) {
  if (!value && base.value.advanced.oauth) {
    confirmOauth.value = true
    return
  }
  form.value.advanced.oauth = value
}
</script>

<template>
  <section aria-labelledby="settings-title" class="flex flex-col gap-2 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
    <AdminSwitchRow
      :model-value="form.advanced.oauth"
      label="Apps and the API"
      hint="Needed for the Pixelfed apps and third party apps"
      @update:model-value="setOauth"
    />
    <AdminSwitchRow
      v-model="form.advanced.instagram_import"
      label="Instagram import"
      hint="Let people bring their posts over from an Instagram export"
    />
    <AdminSwitchRow
      v-model="form.advanced.year_review"
      label="Every Color"
      hint="Let people see their year in photos, from December to March 1"
    />
    <AdminSwitchRow
      v-model="form.advanced.show_custom_css"
      label="Custom CSS"
      hint="Applies to the sign in, sign up and other classic pages, not the new web app"
    />
    <FormField label="CSS" for="st-css" :count="form.advanced.custom_css.length" :max="5000">
      <textarea
        id="st-css"
        v-model="form.advanced.custom_css"
        rows="6"
        maxlength="5000"
        spellcheck="false"
        :class="textareaClass"
        class="resize-y bg-surface font-mono text-[13px]"
      />
    </FormField>
  </section>

  <ConfirmModal
    v-if="confirmOauth"
    title="Turn off apps and the API"
    body="Everyone is signed out of the Pixelfed apps and third party apps, and nobody can sign in to one until you turn this back on. It takes effect when you save."
    confirm-label="Turn off"
    tone="danger"
    @confirm="((confirmOauth = false), (form.advanced.oauth = false))"
    @close="confirmOauth = false"
  />
</template>
