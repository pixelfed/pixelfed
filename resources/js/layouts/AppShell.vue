<script setup lang="ts">
import { computed } from 'vue'
import { RouterView, useRoute, useRouter, type RouteLocationNormalizedLoaded } from 'vue-router'
import AppearanceModal from '@/components/AppearanceModal.vue'
import AppToast from '@/components/AppToast.vue'
import ComposeModal from '@/components/ComposeModal.vue'
import DockHeader from '@/components/DockHeader.vue'
import LikesModal from '@/components/LikesModal.vue'
import MediaViewer from '@/components/MediaViewer.vue'
import NavDock from '@/components/NavDock.vue'
import NavRail from '@/components/NavRail.vue'
import PostModal from '@/components/PostModal.vue'
import StoryComposer from '@/components/StoryComposer.vue'
import StoryViewer from '@/components/StoryViewer.vue'
import { useAppearance } from '@/composables/useAppearance'
import { useComposeModal } from '@/composables/useCompose'
import { useLayout } from '@/composables/useLayout'
import { useLikesModal } from '@/composables/useLikes'
import { useMediaViewer } from '@/composables/useMediaViewer'
import { usePostModal } from '@/composables/usePostModal'
import { useSession } from '@/composables/useSession'
import { useStoryComposerState } from '@/composables/useStoryComposer'
import { useStoryViewerState } from '@/composables/useStoryViewer'
import LandingPage from '@/pages/LandingPage.vue'
import DockLayout from './DockLayout.vue'
import GuestLayout from './GuestLayout.vue'
import RailLayout from './RailLayout.vue'

const route = useRoute()
const router = useRouter()
const { active } = useLayout()
const { user } = useSession()
const { backgroundPath } = usePostModal()
const appearance = useAppearance()
const likes = useLikesModal()
const viewer = useMediaViewer()
const composer = useComposeModal()
const stories = useStoryViewerState()
const storyComposer = useStoryComposerState()

const view = computed<RouteLocationNormalizedLoaded>(() =>
  backgroundPath.value ? (router.resolve(backgroundPath.value) as RouteLocationNormalizedLoaded) : route,
)
const wide = computed(() => !!view.value.meta.wide)
const full = computed(() => !!view.value.meta.full)
const showLanding = computed(() => !!view.value.meta.guestLanding && !user.value)
const showGuest = computed(() => !!view.value.meta.guestStandalone && !user.value)
</script>

<template>
  <LandingPage v-if="showLanding" />

  <GuestLayout v-else-if="showGuest">
    <RouterView :route="view" />
  </GuestLayout>

  <RailLayout v-else-if="active === 'rail'" :wide="wide" :full="full">
    <template #nav>
      <NavRail />
    </template>
    <RouterView :route="view" />
    <template #aside>
      <RouterView :route="view" name="aside" />
    </template>
  </RailLayout>

  <DockLayout v-else :wide="wide" :full="full">
    <template #header>
      <DockHeader />
    </template>
    <RouterView :route="view" />
    <template #nav>
      <NavDock />
    </template>
  </DockLayout>

  <PostModal v-if="backgroundPath" />
  <AppearanceModal v-if="appearance.isOpen.value" />
  <ComposeModal v-if="composer.isOpen.value" />
  <StoryViewer v-if="stories.isOpen.value" />
  <StoryComposer v-if="storyComposer.isOpen.value && user" />
  <LikesModal v-if="likes.status.value" />
  <MediaViewer v-if="viewer.status.value" />
  <AppToast />
</template>
