<script setup lang="ts">
import { computed, onMounted, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { loadRouteLocation, RouterView, useRoute, useRouter, type RouteLocationNormalizedLoaded } from 'vue-router'
import AnnouncementModal from '@/components/AnnouncementModal.vue'
import AppearanceModal from '@/components/AppearanceModal.vue'
import AppToast from '@/components/AppToast.vue'
import CircleEditorModal from '@/components/CircleEditorModal.vue'
import CircleSheet from '@/components/CircleSheet.vue'
import ComposeModal from '@/components/ComposeModal.vue'
import DockHeader from '@/components/DockHeader.vue'
import FeedCustomizeModal from '@/components/FeedCustomizeModal.vue'
import FileDropLayer from '@/components/FileDropLayer.vue'
import InstallAppModal from '@/components/InstallAppModal.vue'
import MediaViewer from '@/components/MediaViewer.vue'
import NavDock from '@/components/NavDock.vue'
import NavPill from '@/components/NavPill.vue'
import NavRail from '@/components/NavRail.vue'
import PostModal from '@/components/PostModal.vue'
import ReactionsModal from '@/components/ReactionsModal.vue'
import StoryComposer from '@/components/StoryComposer.vue'
import StoryViewer from '@/components/StoryViewer.vue'
import TranslateDownloadDialog from '@/components/TranslateDownloadDialog.vue'
import { useAppearance } from '@/composables/useAppearance'
import { useCircleDialogs } from '@/composables/useCircles'
import { useComposeModal } from '@/composables/useCompose'
import { useFeedSettings } from '@/composables/useFeedSettings'
import { useFeedSpacing, type FeedSpacing } from '@/composables/useFeedSpacing'
import { useLayout } from '@/composables/useLayout'
import { takeSwitchedNotice } from '@/composables/useLinkedAccounts'
import { useMediaViewer } from '@/composables/useMediaViewer'
import { usePostModal } from '@/composables/usePostModal'
import { useReactionsModal } from '@/composables/useReactions'
import { useSession } from '@/composables/useSession'
import { useStoryComposerState } from '@/composables/useStoryComposer'
import { useStoryViewerState } from '@/composables/useStoryViewer'
import { useSuggestionsVisible } from '@/composables/useSuggestionsVisible'
import { useToast } from '@/composables/useToast'
import { downloadPrompt } from '@/composables/useTranslation'
import { useUnreadBadges } from '@/composables/useUnreadCounts'
import { usePwaInstall } from '@/lib/pwa'
import LandingPage from '@/pages/LandingPage.vue'
import DockLayout from './DockLayout.vue'
import GuestLayout from './GuestLayout.vue'
import PillLayout from './PillLayout.vue'
import RailLayout from './RailLayout.vue'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const { shell, pillUpright } = useLayout()
const { user } = useSession()
const { backgroundPath } = usePostModal()
const appearance = useAppearance()
const feedSettings = useFeedSettings()
const reactions = useReactionsModal()
const viewer = useMediaViewer()
const composer = useComposeModal()
const circleDialogs = useCircleDialogs()
const stories = useStoryViewerState()
const storyComposer = useStoryComposerState()
const toast = useToast()
const install = usePwaInstall()
const { visible: suggestionsVisible } = useSuggestionsVisible()
const { compact: compactSpacing } = useFeedSpacing()

onMounted(() => {
  const switched = takeSwitchedNotice()
  if (switched) {
    toast.show({ message: t('webui.layouts.switched_to', { account: switched }), icon: 'swap-horizontal-outline' })
  }
})
useUnreadBadges()

const background = shallowRef<{ path: string; route: RouteLocationNormalizedLoaded } | null>(null)

watch(
  backgroundPath,
  async (path) => {
    if (!path || background.value?.path === path) {
      return
    }
    try {
      const loaded = await loadRouteLocation(router.resolve(path))
      if (backgroundPath.value === path) {
        background.value = { path, route: loaded }
      }
    } catch {
      background.value = null
    }
  },
  { immediate: true },
)

const view = computed<RouteLocationNormalizedLoaded | null>(() => {
  if (!backgroundPath.value) {
    return route
  }
  return background.value?.path === backgroundPath.value ? background.value.route : null
})
const wide = computed(() => !!view.value?.meta.wide)
const full = computed(() => !!view.value?.meta.full)
const spacing = computed<FeedSpacing>(() => {
  if (!view.value?.matched.at(-1)?.components?.aside) {
    return 'default'
  }
  if (compactSpacing.value) {
    return 'compact'
  }
  return suggestionsVisible.value ? 'default' : 'open'
})
const showLanding = computed(() => !!view.value?.meta.guestLanding && !user.value)
const showGuest = computed(() => !!view.value?.meta.guestStandalone && !user.value)
</script>

<template>
  <LandingPage v-if="showLanding" />

  <GuestLayout v-else-if="showGuest">
    <RouterView v-if="view" :route="view" />
  </GuestLayout>

  <RailLayout v-else-if="shell === 'rail'" :wide="wide" :full="full" :spacing="spacing">
    <template #nav>
      <NavRail />
    </template>
    <RouterView v-if="view" :route="view" />
    <template #aside>
      <RouterView v-if="view" :route="view" name="aside" />
    </template>
  </RailLayout>

  <PillLayout v-else-if="shell === 'pill'" :upright="pillUpright" :wide="wide" :full="full" :spacing="spacing">
    <template #header>
      <DockHeader more />
    </template>
    <template #nav>
      <NavPill :upright="pillUpright" />
    </template>
    <RouterView v-if="view" :route="view" />
    <template #aside>
      <RouterView v-if="view" :route="view" name="aside" />
    </template>
  </PillLayout>

  <DockLayout v-else :wide="wide" :full="full">
    <template #header>
      <DockHeader />
    </template>
    <RouterView v-if="view" :route="view" />
    <template #nav>
      <NavDock />
    </template>
  </DockLayout>

  <PostModal v-if="backgroundPath" />
  <AppearanceModal v-if="appearance.isOpen.value" />
  <FeedCustomizeModal v-if="feedSettings.customizing.value && user" />
  <ComposeModal v-if="composer.isOpen.value" />
  <CircleSheet v-if="circleDialogs.sheet.value && user" />
  <CircleEditorModal v-if="circleDialogs.editor.value && user" :key="circleDialogs.editor.value.circle?.id ?? 'new'" />
  <StoryViewer v-if="stories.isOpen.value" />
  <StoryComposer v-if="storyComposer.isOpen.value && user" />
  <ReactionsModal v-if="reactions.status.value" />
  <MediaViewer v-if="viewer.status.value" />
  <InstallAppModal v-if="install.guideOpen.value" />
  <TranslateDownloadDialog v-if="downloadPrompt.open" />
  <FileDropLayer v-if="user" />
  <AnnouncementModal v-if="user" />
  <AppToast />
</template>
