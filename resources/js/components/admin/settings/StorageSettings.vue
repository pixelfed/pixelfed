<script setup lang="ts">
import { computed } from 'vue'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import FormField from '@/components/FormField.vue'
import { numberProxy, useSettingsForm } from '@/composables/useSettingsForm'
import { inputClass, selectClass, textButton } from '@/utils/form'

const { base, data, form } = useSettingsForm()

const leaving = computed(() => form.value.storage.source !== base.value.storage.source)
const note = computed(() => {
  if (leaving.value) {
    return 'Save to go back to the S3 settings in .env.'
  }
  if (base.value.storage.source === 'env') {
    return 'These come from .env. Save a change here and uploads use these settings instead. They are checked with a test upload first.'
  }
  if (base.value.storage.source === 'settings' && data.value.storage.env_ready) {
    return 'Uploads use the settings saved here. The ones in .env are ignored.'
  }
  return 'The credentials are checked with a test upload before they are saved.'
})

function useEnv() {
  form.value.storage.cloud = { ...base.value.storage.cloud }
  form.value.storage.source = 'env'
}

const storageGb = numberProxy(
  () => Math.round(form.value.storage.max_account_size / 10000) / 100,
  (value) => (form.value.storage.max_account_size = Math.round(value * 1000000)),
)
</script>

<template>
  <section aria-labelledby="settings-title" class="flex flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
    <div class="flex flex-col gap-2">
      <span id="st-primary" class="text-small font-semibold text-mute">New uploads go to</span>
      <div role="radiogroup" aria-labelledby="st-primary" class="flex gap-1 self-start rounded-full bg-surface p-1">
        <button
          v-for="where in ['local', 'cloud'] as const"
          :key="where"
          type="button"
          role="radio"
          :aria-checked="form.storage.primary === where"
          class="h-10 rounded-full px-4 text-small font-semibold disabled:opacity-40"
          :class="form.storage.primary === where ? 'bg-primary text-on-primary' : 'text-ink-soft hover:bg-tile'"
          :disabled="where === 'cloud' && !data.storage.cloud_ready && !form.storage.cloud.key"
          @click="form.storage.primary = where"
        >
          {{ where === 'local' ? 'This server' : 'Cloud storage' }}
        </button>
      </div>
      <span class="text-small text-mute">
        {{
          form.storage.primary === 'cloud'
            ? 'Media is copied to your bucket after upload.'
            : "Media stays on this server's disk."
        }}
      </span>
    </div>
    <fieldset class="m-0 flex flex-col gap-3 rounded-[20px] bg-surface p-4" data-storage-cloud>
      <legend class="sr-only">Cloud storage</legend>
      <div class="flex flex-col items-start">
        <span class="font-semibold">Cloud storage ({{ data.storage.cloud_disk === 'spaces' ? 'Spaces' : 'S3' }})</span>
        <span class="text-small text-mute">{{ note }}</span>
        <button
          v-if="!leaving && base.storage.source === 'settings' && data.storage.env_ready"
          type="button"
          :class="textButton"
          @click="useEnv"
        >
          Use .env instead
        </button>
      </div>
      <div class="grid gap-3 sm:grid-cols-2" :inert="leaving" :class="leaving ? 'opacity-40' : ''">
        <FormField label="Access key" for="st-s3-key">
          <input id="st-s3-key" v-model="form.storage.cloud.key" autocomplete="off" :class="inputClass" />
        </FormField>
        <FormField label="Secret key" for="st-s3-secret">
          <input id="st-s3-secret" v-model="form.storage.cloud.secret" autocomplete="off" :class="inputClass" />
        </FormField>
        <FormField label="Bucket" for="st-s3-bucket">
          <input id="st-s3-bucket" v-model="form.storage.cloud.bucket" :class="inputClass" />
        </FormField>
        <FormField label="Region" for="st-s3-region">
          <input id="st-s3-region" v-model="form.storage.cloud.region" placeholder="us-east-1" :class="inputClass" />
        </FormField>
        <FormField label="Endpoint" for="st-s3-endpoint">
          <input
            id="st-s3-endpoint"
            v-model="form.storage.cloud.endpoint"
            type="url"
            placeholder="https://s3.us-east-1.amazonaws.com"
            :class="inputClass"
          />
        </FormField>
        <FormField label="Public address, optional" for="st-s3-url">
          <input
            id="st-s3-url"
            v-model="form.storage.cloud.url"
            type="url"
            placeholder="https://media.example.com"
            :class="inputClass"
          />
        </FormField>
        <FormField label="Visibility" for="st-s3-visibility">
          <select id="st-s3-visibility" v-model="form.storage.cloud.visibility" :class="selectClass">
            <option value="public">Public</option>
            <option value="private">Private</option>
          </select>
        </FormField>
      </div>
      <AdminSwitchRow
        v-model="form.storage.cloud.path_style"
        label="Path style addresses"
        hint="Needed by MinIO and some other S3 compatible services"
      />
    </fieldset>
    <AdminSwitchRow
      v-model="form.storage.enforce_limit"
      label="Limit storage per account"
      hint="Uploads stop when someone reaches the limit"
    >
      <label v-if="form.storage.enforce_limit" class="mt-2 flex items-center gap-2 text-small font-semibold">
        Limit
        <input
          v-model.number="storageGb"
          aria-label="Storage limit in GB"
          type="number"
          min="0.05"
          step="0.05"
          class="h-10 w-[96px] rounded-xl border border-edge bg-surface px-3 text-[15px] font-normal tabular-nums"
        />
        <span class="font-normal text-mute">GB</span>
      </label>
    </AdminSwitchRow>
  </section>
</template>
