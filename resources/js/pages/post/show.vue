<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import ConversationView from '@/components/ConversationView.vue'
import PostDetail from '@/components/PostDetail.vue'
import PostEditModal from '@/components/PostEditModal.vue'
import ReportModal from '@/components/ReportModal.vue'
import SensitiveNotice from '@/components/SensitiveNotice.vue'
import { postTitle, useDocumentTitle } from '@/composables/useDocumentTitle'
import { useLayout } from '@/composables/useLayout'
import { useSession } from '@/composables/useSession'
import { useStatus } from '@/composables/useStatus'
import { loginHereUrl } from '@/lib/auth'
import { appConfig } from '@/lib/config'
import { sensitiveWall } from '@/utils/sensitiveProfile'
import { canEdit } from '@/utils/statuses'

const props = defineProps<{
  username: string
  id: string
}>()

const { t } = useI18n()
const { isCompact } = useLayout()
const status = useStatus(() => props.id)

const wall = computed(() => sensitiveWall(status.error.value))
const notFound = computed(
  () => isAxiosError(status.error.value) && [403, 404, 410].includes(status.error.value.response?.status ?? 0),
)

useDocumentTitle(() =>
  status.data.value
    ? postTitle(status.data.value)
    : wall.value
      ? t('webui.post.sensitive_profile')
      : notFound.value
        ? t('webui.common.not_found')
        : null,
)

const route = useRoute()
const router = useRouter()
const { user } = useSession()
const action = ref<'report' | 'edit' | null>(null)
const target = computed(() => (status.data.value ? (status.data.value.reblog ?? status.data.value) : null))
const textOnly = computed(
  () =>
    !!target.value &&
    ((!target.value.media_attachments?.length && !target.value.video) || !!target.value.in_reply_to_id),
)

watch(
  target,
  (value) => {
    const wantsReport = route.query.report === '1'
    const wantsEdit = route.query.edit === '1'
    if (!value || (!wantsReport && !wantsEdit)) {
      return
    }
    const viewerId = user.value?.id
    if (wantsReport && viewerId && value.account.id !== viewerId) {
      action.value = 'report'
    } else if (wantsEdit && canEdit(value, viewerId)) {
      action.value = 'edit'
    }
    router.replace({ query: { ...route.query, report: undefined, edit: undefined } })
  },
  { immediate: true },
)
</script>

<template>
  <SensitiveNotice v-if="wall" mode="guest" subject="post" :acct="wall.acct" :labels="wall.labels" />

  <section v-else-if="!status.data.value" class="flex flex-col items-start gap-3 py-16">
    <p v-if="status.isPending.value" class="text-mute">
      {{ t('webui.post.loading') }}
    </p>
    <template v-else>
      <h1 class="font-display text-display">
        {{ notFound ? t('webui.post.unavailable') : t('webui.post.load_failed') }}
      </h1>
      <I18nT
        v-if="notFound && appConfig.guest"
        keypath="webui.post.unavailable_guest"
        tag="p"
        scope="global"
        class="text-mute"
      >
        <template #login>
          <a :href="loginHereUrl()" class="font-semibold text-accent">{{ t('webui.common.log_in') }}</a>
        </template>
      </I18nT>
      <RouterLink :to="{ name: 'home' }" class="text-small font-semibold text-accent">
        {{ t('webui.common.go_home') }}
      </RouterLink>
    </template>
  </section>

  <div v-else-if="textOnly && target" class="py-7">
    <ConversationView :status="target" />
  </div>

  <PostDetail v-else-if="isCompact" :status="status.data.value" variant="stack" />

  <div v-else class="py-7">
    <div class="h-[min(820px,calc(100dvh-140px))] overflow-hidden rounded-2xl border border-line">
      <PostDetail :status="status.data.value" variant="split" />
    </div>
  </div>

  <ReportModal
    v-if="action === 'report' && target"
    object-type="post"
    :object-id="target.id"
    :name="target.account.acct"
    @close="action = null"
  />
  <PostEditModal v-if="action === 'edit' && target" :status="target" @close="action = null" />
</template>
