<script setup lang="ts">
import { useId } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import { CAMERA_MAX_TEXT, type CameraForm } from '@/utils/camera'
import { inputClass, selectClass } from '@/utils/form'

const { t } = useI18n()
withDefaults(
  defineProps<{
    showDate?: boolean
  }>(),
  {
    showDate: false,
  },
)

const form = defineModel<CameraForm>('form', { required: true })
const id = useId()

const label = 'text-small font-semibold text-mute'
const unit = 'pointer-events-none absolute top-1/2 -translate-y-1/2 text-small text-mute'
</script>

<template>
  <div data-camera-fields class="@container">
    <div class="grid grid-cols-2 gap-x-2.5 gap-y-3 @lg:grid-cols-4">
      <div class="col-span-2 flex flex-col gap-1.5">
        <label :for="`${id}-camera`" :class="label">{{ t('webui.camera.camera') }}</label>
        <input
          :id="`${id}-camera`"
          v-model="form.camera"
          type="text"
          autocomplete="off"
          :maxlength="CAMERA_MAX_TEXT"
          placeholder="Pentax K1000"
          :class="inputClass"
        />
      </div>
      <div class="col-span-2 flex flex-col gap-1.5">
        <label :for="`${id}-lens`" :class="label">{{ t('webui.camera.lens') }}</label>
        <input
          :id="`${id}-lens`"
          v-model="form.lens"
          type="text"
          autocomplete="off"
          :maxlength="CAMERA_MAX_TEXT"
          placeholder="SMC 50mm F2"
          :class="inputClass"
        />
      </div>
      <div class="flex flex-col gap-1.5">
        <label :for="`${id}-focal`" :class="label">{{ t('webui.camera.focal_length') }}</label>
        <div class="relative">
          <input
            :id="`${id}-focal`"
            v-model="form.focal_length"
            type="text"
            inputmode="decimal"
            autocomplete="off"
            placeholder="50"
            :class="[inputClass, 'pr-11']"
          />
          <span :class="[unit, 'right-3.5']">mm</span>
        </div>
      </div>
      <div class="flex flex-col gap-1.5">
        <label :for="`${id}-aperture`" :class="label">{{ t('webui.camera.aperture') }}</label>
        <div class="relative">
          <span :class="[unit, 'left-3.5']">ƒ/</span>
          <input
            :id="`${id}-aperture`"
            v-model="form.aperture"
            type="text"
            inputmode="decimal"
            autocomplete="off"
            placeholder="8"
            :class="[inputClass, 'pl-8']"
          />
        </div>
      </div>
      <div class="flex flex-col gap-1.5">
        <label :for="`${id}-shutter`" :class="label">{{ t('webui.camera.shutter') }}</label>
        <div class="relative">
          <input
            :id="`${id}-shutter`"
            v-model="form.shutter"
            type="text"
            autocomplete="off"
            placeholder="1/125"
            :class="[inputClass, 'pr-8']"
          />
          <span :class="[unit, 'right-3.5']">s</span>
        </div>
      </div>
      <div class="flex flex-col gap-1.5">
        <label :for="`${id}-iso`" :class="label">ISO</label>
        <input
          :id="`${id}-iso`"
          v-model="form.iso"
          type="text"
          inputmode="numeric"
          autocomplete="off"
          placeholder="400"
          :class="inputClass"
        />
      </div>
      <div class="flex flex-col gap-1.5">
        <label :for="`${id}-bias`" :class="label">{{ t('webui.camera.exposure') }}</label>
        <div class="relative">
          <input
            :id="`${id}-bias`"
            v-model="form.exposure_bias"
            type="text"
            inputmode="decimal"
            autocomplete="off"
            placeholder="0"
            :class="[inputClass, 'pr-11']"
          />
          <span :class="[unit, 'right-3.5']">EV</span>
        </div>
      </div>
      <div class="flex flex-col gap-1.5">
        <label :for="`${id}-flash`" :class="label">{{ t('webui.camera.flash') }}</label>
        <div class="relative">
          <select :id="`${id}-flash`" v-model="form.flash" :class="selectClass">
            <option value="">{{ t('webui.camera.not_set') }}</option>
            <option value="on">{{ t('webui.common.on') }}</option>
            <option value="off">{{ t('webui.common.off') }}</option>
          </select>
          <AppIcon
            name="chevron-down"
            :size="16"
            class="pointer-events-none absolute top-1/2 right-3.5 -translate-y-1/2"
          />
        </div>
      </div>
      <div class="col-span-2 flex flex-col gap-1.5">
        <label :for="`${id}-software`" :class="label">{{ t('webui.camera.editing_app') }}</label>
        <input
          :id="`${id}-software`"
          v-model="form.software"
          type="text"
          autocomplete="off"
          :maxlength="CAMERA_MAX_TEXT"
          :placeholder="t('webui.common.none')"
          :class="inputClass"
        />
      </div>
      <div v-if="showDate" class="col-span-2 flex flex-col gap-1.5">
        <label :for="`${id}-taken`" :class="label">{{ t('webui.camera.date_taken') }}</label>
        <input :id="`${id}-taken`" v-model="form.taken_at" type="datetime-local" :class="inputClass" />
      </div>
    </div>
  </div>
</template>
