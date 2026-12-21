<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import RoleFormModal from '@/components/admin/RoleFormModal.vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import {
  useAddStaffRoleMember,
  useCreateStaffRole,
  useDeleteStaffRole,
  useRemoveStaffRoleMember,
  useStaffRoleMembers,
  useStaffRoles,
  useUpdateStaffRole,
} from '@/composables/useAdmin'
import { useUpdateMemberRole } from '@/composables/useAdminPeople'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { MemberCapability, MemberRole, StaffArea, StaffMember, StaffRole, StaffRoleInput } from '@/types/admin'
import { MEMBER_CAPABILITY_COUNT, MEMBER_CAPABILITY_GROUPS, STAFF_AREA_COUNT, STAFF_AREA_GROUPS } from '@/utils/admin'
import { primaryButton, textButton } from '@/utils/form'
import { formatCount } from '@/utils/format'
const { t } = useI18n()

const ADMIN = 'admin'
const MEMBER_PREFIX = 'member:'

const route = useRoute()
const router = useRouter()
const roles = useStaffRoles()
const updateRole = useUpdateStaffRole()
const createRole = useCreateStaffRole()
const deleteRole = useDeleteStaffRole()
const addMember = useAddStaffRoleMember()
const removeMember = useRemoveStaffRoleMember()

const updateMemberRole = useUpdateMemberRole()

const list = computed<StaffRole[]>(() => roles.data.value?.roles ?? [])
const admins = computed<StaffMember[]>(() => roles.data.value?.admins ?? [])
const memberRoles = computed<MemberRole[]>(() => roles.data.value?.member_roles ?? [])
const selectedId = computed(() => {
  const wanted = typeof route.query.role === 'string' ? route.query.role : ''
  if (
    wanted === ADMIN ||
    list.value.some((role) => role.id === wanted) ||
    memberRoles.value.some((role) => MEMBER_PREFIX + role.slug === wanted)
  ) {
    return wanted
  }
  return list.value[0]?.id ?? ADMIN
})
const isAdmin = computed(() => selectedId.value === ADMIN)
const memberRole = computed(
  () => memberRoles.value.find((role) => MEMBER_PREFIX + role.slug === selectedId.value) ?? null,
)
const selected = computed(() =>
  isAdmin.value || memberRole.value ? null : (list.value.find((role) => role.id === selectedId.value) ?? null),
)
const memberDraft = ref<MemberCapability[]>([])
const memberNote = computed(() => {
  const role = memberRole.value
  if (!role) {
    return ''
  }
  if (role.slug === 'new') {
    return t('webui.admin.roles.member_note_new', { days: roles.data.value?.new_days ?? 7 })
  }
  if (role.slug === 'limited') {
    return t('webui.admin.roles.member_note_limited')
  }
  return t('webui.admin.roles.member_note_default', { domain: appConfig.domain })
})
const members = useStaffRoleMembers(() => selected.value?.id ?? null)
const memberList = computed<StaffMember[]>(() =>
  isAdmin.value ? admins.value : (members.data.value ?? selected.value?.members ?? []),
)

const draft = ref<StaffArea[]>([])
const saveState = ref<'idle' | 'saving' | 'saved'>('idle')
const saveError = ref('')
const adding = ref(false)
const username = ref('')
const memberError = ref('')
const removing = ref<string | null>(null)
const usernameInput = ref<HTMLInputElement | null>(null)
const formMode = ref<'create' | 'rename' | null>(null)
const confirmingDelete = ref(false)
const deleteError = ref('')

watch(
  memberRole,
  (role) => {
    memberDraft.value = role ? [...role.permissions] : []
    saveState.value = 'idle'
    saveError.value = ''
  },
  { immediate: true },
)

watch(
  selected,
  (role) => {
    draft.value = role ? [...role.permissions] : []
    saveState.value = 'idle'
    saveError.value = ''
    adding.value = false
    username.value = ''
    memberError.value = ''
  },
  { immediate: true },
)

const allowedCount = computed(() => (isAdmin.value ? STAFF_AREA_COUNT : draft.value.length))
const countLabel = computed(() =>
  memberRole.value
    ? t('webui.admin.roles.count_allowed', { count: memberDraft.value.length, total: MEMBER_CAPABILITY_COUNT })
    : t('webui.admin.roles.count_areas', { count: allowedCount.value, total: STAFF_AREA_COUNT }),
)
const note = computed(() => (isAdmin.value ? t('webui.admin.roles.note_admin') : t('webui.admin.roles.note_staff')))
const status = computed(() => {
  if (saveError.value) {
    return saveError.value
  }
  if (saveState.value === 'saving') {
    return t('webui.common.saving')
  }
  return saveState.value === 'saved' ? t('webui.common.saved_status') : ''
})

function select(id: string) {
  router.replace({ query: { ...route.query, role: id } })
}

function cardClass(id: string): string {
  return id === selectedId.value ? 'bg-ink text-bg' : 'bg-tile hover:bg-screen'
}

function toggleCapability(capability: MemberCapability, value: boolean) {
  const role = memberRole.value
  if (!role) {
    return
  }
  const previous = [...memberDraft.value]
  memberDraft.value = value
    ? [...previous.filter((key) => key !== capability), capability]
    : previous.filter((key) => key !== capability)
  saveState.value = 'saving'
  saveError.value = ''
  updateMemberRole.mutate(
    { slug: role.slug, permissions: memberDraft.value },
    {
      onSuccess: () => {
        saveState.value = 'saved'
      },
      onError: (error) => {
        memberDraft.value = previous
        saveState.value = 'idle'
        saveError.value = getErrorMessage(error, t('webui.admin.roles.save_failed'))
      },
    },
  )
}

function toggle(area: StaffArea, value: boolean) {
  const role = selected.value
  if (!role) {
    return
  }
  const previous = [...draft.value]
  draft.value = value ? [...previous.filter((key) => key !== area), area] : previous.filter((key) => key !== area)
  saveState.value = 'saving'
  saveError.value = ''
  updateRole.mutate(
    { id: role.id, input: { permissions: draft.value } },
    {
      onSuccess: () => {
        saveState.value = 'saved'
      },
      onError: (error) => {
        draft.value = previous
        saveState.value = 'idle'
        saveError.value = getErrorMessage(error, t('webui.admin.roles.save_failed'))
      },
    },
  )
}

async function startAdding() {
  adding.value = true
  memberError.value = ''
  await nextTick()
  usernameInput.value?.focus()
}

function submitMember() {
  const role = selected.value
  const value = username.value.trim().replace(/^@/, '')
  if (!role || !value || addMember.isPending.value) {
    return
  }
  memberError.value = ''
  addMember.mutate(
    { id: role.id, username: value },
    {
      onSuccess: () => {
        username.value = ''
        adding.value = false
      },
      onError: (error) => {
        memberError.value = getErrorMessage(error, t('webui.admin.roles.add_failed'))
      },
    },
  )
}

function dropMember(member: StaffMember) {
  const role = selected.value
  if (!role) {
    return
  }
  removing.value = member.id
  memberError.value = ''
  removeMember.mutate(
    { id: role.id, userId: member.id },
    {
      onError: (error) => {
        memberError.value = getErrorMessage(error, t('webui.admin.roles.remove_failed'))
      },
      onSettled: () => {
        removing.value = null
      },
    },
  )
}

function submitForm(input: StaffRoleInput) {
  if (formMode.value === 'rename' && selected.value) {
    updateRole.mutate({ id: selected.value.id, input }, { onSuccess: () => (formMode.value = null) })
    return
  }
  createRole.mutate(input, {
    onSuccess: (role) => {
      formMode.value = null
      select(role.id)
    },
  })
}

function openForm(mode: 'create' | 'rename') {
  updateRole.reset()
  createRole.reset()
  formMode.value = mode
}

function confirmDelete() {
  const role = selected.value
  if (!role) {
    return
  }
  deleteError.value = ''
  deleteRole.mutate(role.id, {
    onSuccess: () => {
      confirmingDelete.value = false
      select(list.value.find((entry) => entry.id !== role.id)?.id ?? ADMIN)
    },
    onError: (error) => {
      deleteError.value = getErrorMessage(error, t('webui.admin.roles.delete_failed'))
    },
  })
}
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-3">
      <div class="flex min-w-[min(100%,420px)] flex-1 flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          {{ t('webui.admin.roles.title') }}
        </h1>
        <p class="text-body-lg text-ink-soft">
          {{ t('webui.admin.roles.subtitle') }}
        </p>
      </div>
      <button type="button" :class="primaryButton" :disabled="!roles.data.value" @click="openForm('create')">
        {{ t('webui.admin.roles.new_role') }}
      </button>
    </div>

    <div v-if="roles.isError.value" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.roles.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(roles.error.value) }}</p>
      <button type="button" :class="textButton" @click="roles.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else-if="!roles.data.value" class="flex flex-wrap gap-5" aria-busy="true">
      <div class="flex w-full flex-col gap-2 md:w-[320px]">
        <div v-for="n in 4" :key="n" class="h-[84px] rounded-[22px] bg-tile" />
      </div>
      <div class="h-[600px] min-w-0 flex-1 rounded-[32px] bg-tile" />
    </div>

    <div v-else class="flex flex-col items-start gap-5 md:flex-row">
      <div class="flex w-full shrink-0 flex-col gap-2 md:w-[300px] lg:w-[340px]">
        <h2 class="mx-1 mt-1 mb-0.5 text-micro font-bold tracking-[0.06em] text-mute uppercase">
          {{ t('webui.admin.roles.staff_title') }}
        </h2>
        <button
          type="button"
          class="flex w-full flex-col gap-1 rounded-[22px] px-5 py-4 text-left"
          :class="cardClass(ADMIN)"
          :aria-current="isAdmin ? 'true' : undefined"
          @click="select(ADMIN)"
        >
          <span class="flex items-baseline justify-between gap-3">
            <span class="font-display text-[22px] font-extrabold tracking-[-0.035em]">
              {{ t('webui.common.admin') }}
            </span>
            <span class="shrink-0 text-small font-semibold opacity-70">
              {{ t('webui.admin.roles.person_count', { count: formatCount(admins.length) }, admins.length) }}
            </span>
          </span>
          <span class="text-body opacity-75">{{ t('webui.admin.roles.admin_summary') }}</span>
        </button>
        <button
          v-for="role in list"
          :key="role.id"
          type="button"
          class="flex w-full flex-col gap-1 rounded-[22px] px-5 py-4 text-left"
          :class="cardClass(role.id)"
          :aria-current="role.id === selectedId ? 'true' : undefined"
          @click="select(role.id)"
        >
          <span class="flex items-baseline justify-between gap-3">
            <span class="truncate font-display text-[22px] font-extrabold tracking-[-0.035em]">{{ role.name }}</span>
            <span class="shrink-0 text-small font-semibold opacity-70">
              {{ t('webui.admin.roles.person_count', { count: formatCount(role.member_count) }, role.member_count) }}
            </span>
          </span>
          <span class="text-body opacity-75">
            {{ role.description || t('webui.admin.roles.areas_count', { count: role.permissions.length }) }}
          </span>
        </button>
        <h2 class="mx-1 mt-4 mb-0.5 text-micro font-bold tracking-[0.06em] text-mute uppercase">
          {{ t('webui.admin.roles.members_title') }}
        </h2>
        <button
          v-for="role in memberRoles"
          :key="role.slug"
          type="button"
          class="flex w-full flex-col gap-1 rounded-[22px] px-5 py-4 text-left"
          :class="cardClass(MEMBER_PREFIX + role.slug)"
          :aria-current="MEMBER_PREFIX + role.slug === selectedId ? 'true' : undefined"
          @click="select(MEMBER_PREFIX + role.slug)"
        >
          <span class="flex items-baseline justify-between gap-3">
            <span class="truncate font-display text-[22px] font-extrabold tracking-[-0.035em]">{{ role.name }}</span>
            <span class="shrink-0 text-small font-semibold opacity-70">
              {{ t('webui.admin.roles.person_count', { count: formatCount(role.member_count) }, role.member_count) }}
            </span>
          </span>
          <span class="text-body opacity-75">{{ role.description }}</span>
        </button>
      </div>

      <section
        aria-labelledby="admin-role-name"
        class="flex w-full min-w-0 flex-1 flex-col gap-5 rounded-[32px] bg-tile p-6 sm:p-8"
      >
        <div class="flex flex-wrap items-end gap-x-5 gap-y-3">
          <div class="flex min-w-[min(100%,300px)] flex-1 flex-col gap-1.5">
            <span v-if="memberRole" class="text-label text-mute">
              {{
                t(
                  'webui.admin.roles.person_count',
                  { count: formatCount(memberRole.member_count) },
                  memberRole.member_count,
                )
              }}
              · {{ memberRole.description }}
            </span>
            <span v-else class="text-label text-mute">
              {{ t('webui.admin.roles.person_count', { count: formatCount(memberList.length) }, memberList.length) }} ·
              {{
                isAdmin
                  ? t('webui.admin.roles.admin_summary')
                  : selected?.description || t('webui.admin.roles.staff_role_fallback')
              }}
            </span>
            <h2
              id="admin-role-name"
              class="font-display text-[40px] leading-none font-extrabold tracking-[-0.05em] sm:text-[48px]"
            >
              {{ memberRole ? memberRole.name : isAdmin ? t('webui.common.admin') : selected?.name }}
            </h2>
          </div>
          <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
            <span v-if="status" class="text-small" :class="saveError ? 'text-like' : 'text-mute'" role="status">
              {{ status }}
            </span>
            <span class="text-label text-ink-soft">{{ countLabel }}</span>
            <template v-if="selected">
              <button type="button" :class="textButton" @click="openForm('rename')">
                {{ t('webui.admin.roles.rename') }}
              </button>
              <button
                v-if="!selected.is_system"
                type="button"
                :class="textButton"
                @click="((deleteError = ''), (confirmingDelete = true))"
              >
                {{ t('webui.common.delete') }}
              </button>
            </template>
          </div>
        </div>

        <div v-if="!memberRole" class="flex flex-col gap-2">
          <ul
            class="flex flex-wrap items-center gap-2"
            :aria-label="
              t('webui.admin.roles.people_label', { role: isAdmin ? t('webui.common.admin') : selected?.name })
            "
          >
            <li
              v-for="member in memberList"
              :key="member.id"
              class="inline-flex h-10 items-center gap-2 rounded-full bg-surface pl-1.5 text-body font-semibold"
              :class="isAdmin ? 'pr-4' : 'pr-1'"
            >
              <Avatar :src="member.avatar" :name="member.acct" :size="28" />
              <span>@{{ member.acct }}</span>
              <button
                v-if="!isAdmin"
                type="button"
                :aria-label="t('webui.admin.roles.remove_person', { acct: member.acct, role: selected?.name })"
                :disabled="removing === member.id"
                class="flex size-8 items-center justify-center rounded-full text-mute hover:bg-tile hover:text-ink disabled:opacity-40"
                @click="dropMember(member)"
              >
                <AppIcon name="close-outline" :size="18" />
              </button>
            </li>
            <li v-if="!isAdmin && !adding">
              <button
                type="button"
                class="inline-flex h-10 items-center gap-1.5 rounded-full border border-dashed border-edge px-4 text-body font-semibold hover:bg-surface"
                @click="startAdding"
              >
                <AppIcon name="add-outline" :size="18" />
                {{ t('webui.admin.roles.add_person') }}
              </button>
            </li>
          </ul>
          <form v-if="adding" class="flex flex-wrap items-center gap-2" @submit.prevent="submitMember">
            <label for="admin-role-username" class="sr-only">{{ t('webui.common.username') }}</label>
            <input
              id="admin-role-username"
              ref="usernameInput"
              v-model="username"
              type="text"
              autocomplete="off"
              autocapitalize="none"
              spellcheck="false"
              placeholder="@username"
              class="h-10 w-[220px] rounded-full border border-edge bg-surface px-4 text-[15px] outline-none focus-visible:border-ink"
              @keydown.esc.stop="adding = false"
            />
            <button
              type="submit"
              class="inline-flex h-10 items-center rounded-full bg-ink px-4 text-body font-semibold text-bg disabled:opacity-40"
              :disabled="!username.trim() || addMember.isPending.value"
            >
              {{ addMember.isPending.value ? t('webui.common.adding') : t('webui.common.add') }}
            </button>
            <button type="button" class="h-10 px-2 text-body font-semibold text-accent" @click="adding = false">
              {{ t('webui.common.cancel') }}
            </button>
          </form>
          <p v-if="memberError" class="text-small text-like" role="alert">{{ memberError }}</p>
        </div>

        <p class="rounded-[18px] bg-surface px-[18px] py-3.5 text-body text-ink-soft">
          {{ memberRole ? memberNote : note }}
        </p>

        <div v-if="memberRole" class="grid grid-cols-1 gap-3.5 lg:grid-cols-2">
          <div
            v-for="group in MEMBER_CAPABILITY_GROUPS"
            :key="group.label"
            class="flex flex-col rounded-[24px] bg-surface px-5 pt-4 pb-1"
          >
            <h3 class="mb-1 text-micro font-bold tracking-[0.06em] text-mute uppercase">{{ group.label }}</h3>
            <div v-for="item in group.items" :key="item.key" class="border-t border-line">
              <SwitchRow
                :label="item.label"
                :hint="item.hint"
                :model-value="memberDraft.includes(item.key)"
                @update:model-value="toggleCapability(item.key, $event)"
              />
            </div>
          </div>
        </div>

        <div v-else class="grid grid-cols-1 gap-3.5 lg:grid-cols-2">
          <div
            v-for="group in STAFF_AREA_GROUPS"
            :key="group.label"
            class="flex flex-col rounded-[24px] bg-surface px-5 pt-4 pb-1"
          >
            <h3 class="mb-1 text-micro font-bold tracking-[0.06em] text-mute uppercase">{{ group.label }}</h3>
            <div v-for="area in group.areas" :key="area.key" class="border-t border-line">
              <SwitchRow
                :label="area.label"
                :hint="area.hint"
                :model-value="isAdmin || draft.includes(area.key)"
                :disabled="isAdmin"
                @update:model-value="toggle(area.key, $event)"
              />
            </div>
          </div>
          <div v-if="isAdmin" class="flex flex-col rounded-[24px] bg-surface px-5 pt-4 pb-1">
            <h3 class="mb-1 text-micro font-bold tracking-[0.06em] text-mute uppercase">
              {{ t('webui.admin.roles.admin_only_title') }}
            </h3>
            <div
              v-for="area in [
                t('webui.common.settings'),
                t('webui.admin.roles.title'),
                t('webui.admin.roles.admin_only_diagnostics'),
              ]"
              :key="area"
              class="border-t border-line"
            >
              <SwitchRow :label="area" :hint="t('webui.admin.roles.admin_only_hint')" :model-value="true" disabled />
            </div>
          </div>
        </div>
      </section>
    </div>

    <RoleFormModal
      v-if="formMode"
      :role="formMode === 'rename' ? selected : null"
      :copy-from="formMode === 'create' ? selected : null"
      :pending="formMode === 'rename' ? updateRole.isPending.value : createRole.isPending.value"
      :error="formMode === 'rename' ? updateRole.error.value : createRole.error.value"
      @submit="submitForm"
      @close="formMode = null"
    />

    <ConfirmModal
      v-if="confirmingDelete && selected"
      :title="t('webui.admin.roles.delete_title', { name: selected.name })"
      :body="t('webui.admin.roles.delete_body', { count: formatCount(selected.member_count) }, selected.member_count)"
      :confirm-label="t('webui.admin.roles.delete_role')"
      :pending-label="t('webui.common.deleting')"
      tone="danger"
      :pending="deleteRole.isPending.value"
      :error="deleteError"
      @confirm="confirmDelete"
      @close="confirmingDelete = false"
    />
  </div>
</template>
