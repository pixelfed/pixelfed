<script setup lang="ts">
import { ref } from 'vue'
import { RouterLink } from 'vue-router'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useSettingsForm } from '@/composables/useSettingsForm'
import { numberClass, textButton } from '@/utils/form'

const { can } = useAdminSession()
const { form, options } = useSettingsForm()

const autofollowDraft = ref('')

function addAutofollow() {
  const name = autofollowDraft.value.trim().replace(/^@/, '')
  if (!name || form.value.moderation.autofollow_accounts.length >= options.value.max_autofollow) {
    return
  }
  if (!form.value.moderation.autofollow_accounts.some((item) => item.toLowerCase() === name.toLowerCase())) {
    form.value.moderation.autofollow_accounts = [...form.value.moderation.autofollow_accounts, name]
  }
  autofollowDraft.value = ''
}

function removeAutofollow(name: string) {
  form.value.moderation.autofollow_accounts = form.value.moderation.autofollow_accounts.filter((item) => item !== name)
}
</script>

<template>
  <section aria-labelledby="settings-title" class="flex flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
    <div class="grid gap-3.5 sm:grid-cols-3">
      <label class="flex flex-col gap-1.5 text-small font-semibold">
        Blocks per person
        <input v-model.number="form.moderation.max_user_blocks" type="number" min="0" max="5000" :class="numberClass" />
      </label>
      <label class="flex flex-col gap-1.5 text-small font-semibold">
        Mutes per person
        <input v-model.number="form.moderation.max_user_mutes" type="number" min="0" max="5000" :class="numberClass" />
      </label>
      <label class="flex flex-col gap-1.5 text-small font-semibold">
        Blocked servers per person
        <input
          v-model.number="form.moderation.max_domain_blocks"
          type="number"
          min="0"
          max="5000"
          :class="numberClass"
        />
      </label>
    </div>
    <div class="flex flex-col">
      <AdminSwitchRow
        v-model="form.moderation.autofollow"
        label="Follow accounts on sign up"
        :hint="`New people follow up to ${options.max_autofollow} accounts you pick, like a news or help account`"
      />
      <div class="flex flex-col gap-2 pb-1">
        <div v-if="form.moderation.autofollow_accounts.length" class="flex flex-wrap gap-1.5">
          <span
            v-for="name in form.moderation.autofollow_accounts"
            :key="name"
            class="inline-flex h-9 items-center gap-1 rounded-full bg-surface pr-1 pl-3 text-small font-semibold"
          >
            @{{ name }}
            <button
              type="button"
              class="flex size-7 items-center justify-center rounded-full text-mute hover:bg-tile"
              :aria-label="`Stop following @${name} on sign up`"
              @click="removeAutofollow(name)"
            >
              ×
            </button>
          </span>
        </div>
        <form
          v-if="form.moderation.autofollow_accounts.length < options.max_autofollow"
          class="flex gap-2"
          @submit.prevent="addAutofollow"
        >
          <label for="st-autofollow" class="sr-only">Username to follow on sign up</label>
          <input
            id="st-autofollow"
            v-model="autofollowDraft"
            type="text"
            autocomplete="off"
            autocapitalize="off"
            placeholder="@username"
            class="h-11 min-w-0 flex-1 rounded-xl border border-edge bg-surface px-3.5 text-[15px] outline-none focus-visible:border-ink sm:max-w-[280px]"
          />
          <button
            type="submit"
            class="inline-flex h-11 items-center rounded-full bg-surface px-4 text-small font-semibold disabled:opacity-40"
            :disabled="!autofollowDraft.trim()"
          >
            Add
          </button>
        </form>
      </div>
    </div>
    <div class="flex flex-wrap gap-x-5 gap-y-1 border-t border-line pt-3">
      <RouterLink v-if="can('autospam')" :to="{ name: 'adminAutospam' }" :class="textButton">
        Autospam settings
      </RouterLink>
      <RouterLink v-if="can('signups')" :to="{ name: 'adminSignups' }" :class="textButton">
        Signup protection
      </RouterLink>
    </div>
  </section>
</template>
