<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { keys } from '@/api/keys'
import { blockAccount, muteAccount, unblockAccount, unmuteAccount } from '@/api/relationships'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import EmbedModal from '@/components/EmbedModal.vue'
import AppIcon from '@/components/AppIcon.vue'
import AccountDetailsModal from '@/components/profile/AccountDetailsModal.vue'
import IconButton from '@/components/IconButton.vue'
import KitPickerModal from '@/components/KitPickerModal.vue'
import MoreMenu from '@/components/MoreMenu.vue'
import ReportModal from '@/components/ReportModal.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import StarterKitEditor from '@/components/StarterKitEditor.vue'
import { accountName } from '@/composables/useDocumentTitle'
import { useRelationship } from '@/composables/useFollow'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { useKitPicker } from '@/composables/useStarterKits'
import { useTextPosts } from '@/composables/useTextPosts'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import type { Account, Relationship, StarterKit } from '@/types/pixelfed'
import type { EmbedTarget } from '@/utils/embed'
import { remoteOrigin } from '@/utils/origin'
import { KIT_PICKER_REASONS } from '@/utils/starterKits'

const props = withDefaults(
  defineProps<{
    account: Account
    isSelf?: boolean
    bordered?: boolean
    placement?: 'bottom-end' | 'bottom-center'
    portfolio?: string | null
  }>(),
  {
    isSelf: false,
    bordered: false,
    placement: 'bottom-end',
    portfolio: null,
  },
)

const { t } = useI18n()
const queryClient = useQueryClient()
const router = useRouter()
const { user } = useSession()
const { config } = useSiteConfig()
const toast = useToast()

const dropdown = ref<InstanceType<typeof DropdownMenu> | null>(null)
const copied = ref(false)
const selfOpen = ref(false)
const reporting = ref(false)
const confirmBlock = ref(false)
const details = ref(false)
const embedding = ref(false)
const kitPicking = ref(false)
const kitCreating = ref(false)
const kitWanted = ref(false)

const textPosts = useTextPosts()
const signedIn = computed(() => !!user.value)
const origin = computed(() => remoteOrigin(props.account.url))
const relationship = useRelationship(
  () => props.account.id,
  () => signedIn.value && !props.isSelf,
)
const muting = computed(() => !!relationship.data.value?.muting)
const blocking = computed(() => !!relationship.data.value?.blocking)
const textAll = computed(() => textPosts.settings.value.all)
const textHere = computed(() => textPosts.showFor(props.account.id))
const canShare = typeof navigator !== 'undefined' && typeof navigator.share === 'function'
const kitsOn = computed(() => signedIn.value && !props.isSelf && config.value?.features?.starter_kits !== false)
const kitPicker = useKitPicker(
  () => props.account.id,
  () => kitsOn.value && kitWanted.value,
)
const kitItem = computed(() => {
  const data = kitPicker.data.value
  if (!kitsOn.value || blocking.value || data?.available === false) {
    return null
  }
  return { reason: data?.reason ? KIT_PICKER_REASONS[data.reason] : '' }
})
const embeddable = computed(
  () =>
    config.value?.features?.embeds?.profile !== false &&
    !origin.value &&
    !props.account.locked &&
    !props.account.moved &&
    !props.account.sensitive_profile &&
    typeof props.account.url === 'string',
)
const embedTarget = computed<EmbedTarget>(() => ({ kind: 'profile', url: props.account.url, acct: props.account.acct }))
const kitSeed = computed(() => ({ account: props.account, decision: kitPicker.data.value?.decision ?? null }))

function wantKits() {
  kitWanted.value = true
}

function saveRelationship(next: Relationship) {
  queryClient.setQueryData(keys.relationship(props.account.id), next)
  queryClient.invalidateQueries({ queryKey: keys.profiles() })
  queryClient.invalidateQueries({ queryKey: keys.suggestions() })
}

const mute = useMutation({
  mutationFn: () => (muting.value ? unmuteAccount(props.account.id) : muteAccount(props.account.id)),
  onSuccess: (next) => {
    saveRelationship(next)
    toast.show({
      message: next.muting
        ? t('webui.profile.menu.muted', { acct: props.account.acct })
        : t('webui.profile.menu.unmuted', { acct: props.account.acct }),
    })
  },
  onError: () => toast.show({ message: t('webui.profile.menu.action_failed') }),
})

const block = useMutation({
  mutationFn: () => (blocking.value ? unblockAccount(props.account.id) : blockAccount(props.account.id)),
  onSuccess: (next) => {
    saveRelationship(next)
    confirmBlock.value = false
    toast.show({
      message: next.blocking
        ? t('webui.profile.menu.blocked', { acct: props.account.acct })
        : t('webui.profile.menu.unblocked', { acct: props.account.acct }),
    })
  },
})

function closeMenus() {
  dropdown.value?.close()
  selfOpen.value = false
}

async function copyLink() {
  try {
    await navigator.clipboard.writeText(props.account.url)
    copied.value = true
    setTimeout(() => {
      copied.value = false
      closeMenus()
    }, 900)
  } catch {
    closeMenus()
  }
}

async function share() {
  try {
    await navigator.share({ title: accountName(props.account) || props.account.acct, url: props.account.url })
  } catch {}
}

function openDetails() {
  closeMenus()
  details.value = true
}

function openEmbed() {
  closeMenus()
  embedding.value = true
}

function openKits() {
  closeMenus()
  kitPicking.value = true
}

function startKit() {
  kitPicking.value = false
  kitCreating.value = true
}

function onKitCreated(kit: StarterKit) {
  kitCreating.value = false
  toast.show({
    message: t('webui.profile.menu.kit_created', { name: kit.name }),
    icon: 'checkmark',
    action: {
      label: t('webui.profile.menu.view_kit'),
      run: () => router.push({ name: 'starterKit', params: { id: kit.id } }),
    },
  })
}

function onBlock() {
  if (blocking.value) {
    block.mutate()
  } else {
    block.reset()
    confirmBlock.value = true
  }
}
</script>

<template>
  <div v-if="isSelf" class="relative">
    <IconButton
      icon="ellipsis-horizontal"
      :label="t('webui.common.more')"
      :size="20"
      aria-haspopup="menu"
      :aria-expanded="selfOpen"
      :class="bordered ? 'border-[1.5px] border-ink' : ''"
      @click="selfOpen = !selfOpen"
    />
    <MoreMenu v-if="selfOpen" :placement="placement" :accounts="false" @close="selfOpen = false">
      <template #top="{ item, close }">
        <button type="button" role="menuitem" :class="item" @click="openDetails">
          <AppIcon name="information-circle-outline" :size="22" />
          {{ t('webui.profile.account_details') }}
        </button>
        <RouterLink :to="{ name: 'settingsProfileLayout' }" role="menuitem" :class="item" @click="close">
          <AppIcon name="grid-outline" :size="22" />
          {{ t('webui.profile.menu.change_layout') }}
        </RouterLink>
        <button type="button" role="menuitem" :class="item" @click="copyLink">
          <AppIcon name="link-outline" :size="22" />
          {{ copied ? t('webui.common.link_copied') : t('webui.common.copy_link') }}
        </button>
        <button v-if="embeddable" type="button" role="menuitem" :class="item" @click="openEmbed">
          <AppIcon name="code-slash-outline" :size="22" />
          {{ t('webui.profile.menu.embed_profile') }}
        </button>
        <p role="presentation" class="px-3 pt-2 pb-1 text-caption font-semibold text-mute">
          {{ t('webui.profile.menu.always_show_text') }}
        </p>
        <button
          type="button"
          role="menuitemcheckbox"
          :aria-checked="textHere"
          :disabled="textAll"
          :class="[item, 'disabled:opacity-60']"
          @click="textPosts.toggleAccount(account.id)"
        >
          <AppIcon name="person-outline" :size="22" />
          <span class="flex-1">{{ t('webui.profile.menu.on_my_profile') }}</span>
          <AppIcon v-if="textHere" name="checkmark" :size="20" />
        </button>
        <button
          type="button"
          role="menuitemcheckbox"
          :aria-checked="textAll"
          :class="item"
          @click="textPosts.toggleAll()"
        >
          <AppIcon name="people-outline" :size="22" />
          <span class="flex-1">{{ t('webui.profile.menu.for_all_accounts') }}</span>
          <AppIcon v-if="textAll" name="checkmark" :size="20" />
        </button>
      </template>
    </MoreMenu>
  </div>

  <DropdownMenu
    v-else
    ref="dropdown"
    :label="t('webui.profile.menu.profile_options')"
    :title="account.acct"
    @open="wantKits"
  >
    <template #trigger="{ toggle, expanded }">
      <IconButton
        icon="ellipsis-horizontal"
        :label="t('webui.profile.menu.more_options')"
        :size="20"
        aria-haspopup="menu"
        :aria-expanded="expanded"
        :class="bordered ? 'border-[1.5px] border-ink' : ''"
        @pointerenter="wantKits"
        @focus="wantKits"
        @click="toggle"
      />
    </template>

    <DropdownItem icon="information-circle-outline" @select="openDetails">
      {{ t('webui.profile.account_details') }}
    </DropdownItem>
    <DropdownItem v-if="kitItem" icon="person-add-outline" :reason="kitItem.reason" @select="openKits">
      {{ t('webui.profile.menu.add_to_starter_kit') }}
    </DropdownItem>
    <DropdownItem v-if="portfolio" icon="images-outline" :href="portfolio">
      {{ t('webui.profile.portfolio') }}
    </DropdownItem>
    <DropdownItem icon="link-outline" keep-open @select="copyLink">
      {{ copied ? t('webui.common.link_copied') : t('webui.common.copy_link') }}
    </DropdownItem>
    <DropdownItem v-if="canShare" icon="share-outline" @select="share">
      {{ t('webui.profile.menu.share_profile') }}
    </DropdownItem>
    <DropdownItem v-if="embeddable" icon="code-slash-outline" @select="openEmbed">
      {{ t('webui.profile.menu.embed_profile') }}
    </DropdownItem>
    <DropdownItem v-if="origin" icon="earth-outline" :href="origin.url" :sub="origin.host" external>
      {{ t('webui.profile.view_original_profile') }}
    </DropdownItem>
    <div role="separator" class="mx-3 my-1.5 h-px bg-line" />
    <p role="presentation" class="px-3 pt-1 pb-1 text-caption font-semibold text-mute">
      {{ t('webui.profile.menu.always_show_text') }}
    </p>
    <DropdownItem
      icon="person-outline"
      :checked="textHere"
      :disabled="textAll"
      keep-open
      @select="textPosts.toggleAccount(account.id)"
    >
      {{ t('webui.profile.menu.for_this_account') }}
    </DropdownItem>
    <DropdownItem icon="people-outline" :checked="textAll" keep-open @select="textPosts.toggleAll()">
      {{ t('webui.profile.menu.for_all_accounts') }}
    </DropdownItem>
    <template v-if="signedIn">
      <DropdownItem icon="volume-mute-outline" divided :disabled="mute.isPending.value" @select="mute.mutate()">
        {{ muting ? t('webui.common.unmute') : t('webui.common.mute') }}
      </DropdownItem>
      <DropdownItem icon="ban-outline" tone="danger" :disabled="block.isPending.value" @select="onBlock">
        {{ blocking ? t('webui.common.unblock') : t('webui.common.block') }}
      </DropdownItem>
      <DropdownItem icon="flag-outline" tone="danger" @select="reporting = true">
        {{ t('webui.common.report') }}
      </DropdownItem>
    </template>
  </DropdownMenu>

  <ConfirmModal
    v-if="confirmBlock"
    :title="t('webui.profile.menu.block_title', { acct: account.acct })"
    :body="t('webui.profile.menu.block_body')"
    :confirm-label="t('webui.common.block')"
    :pending-label="t('webui.common.blocking')"
    tone="danger"
    :pending="block.isPending.value"
    :error="block.isError.value ? getErrorMessage(block.error.value) : ''"
    @confirm="block.mutate()"
    @close="confirmBlock = false"
  />

  <AccountDetailsModal v-if="details" :account="account" @close="details = false" />

  <EmbedModal v-if="embedding" :target="embedTarget" :own="isSelf" @close="embedding = false" />

  <KitPickerModal v-if="kitPicking" :account="account" @close="kitPicking = false" @create="startKit" />

  <StarterKitEditor
    v-if="kitCreating"
    :max-items="kitPicker.data.value?.max_items"
    :seed="kitSeed"
    @close="kitCreating = false"
    @saved="onKitCreated"
  />

  <ReportModal
    v-if="reporting"
    object-type="user"
    :object-id="account.id"
    :name="account.acct"
    @close="reporting = false"
  />
</template>
