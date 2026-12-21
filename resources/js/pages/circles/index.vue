<script setup lang="ts">
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import CircleAvatars from '@/components/CircleAvatars.vue'
import { useCircleDialogs, useCircleList, useCircleSeen } from '@/composables/useCircles'
import { useFeed } from '@/composables/useFeed'
import { useLayout } from '@/composables/useLayout'
import { useSiteConfig } from '@/composables/useSiteConfig'
import type { Circle } from '@/types/pixelfed'
import { ownerName, peopleLabel } from '@/utils/circles'
import { primaryButton } from '@/utils/form'

const router = useRouter()
const { active } = useLayout()
const { query, circles } = useCircleList()
const { isNew } = useCircleSeen()
const { openEditor, openSheet } = useCircleDialogs()
const { setFeed } = useFeed()
const { config } = useSiteConfig()
const off = computed(() => config.value?.features?.circles === false)

const owned = computed(() => circles.value.filter((circle) => circle.is_owner))
const joined = computed(() => circles.value.filter((circle) => !circle.is_owner))
const row = 'flex min-h-[68px] items-center gap-3.5 border-b border-line py-2.5'
const action =
  'inline-flex h-9 shrink-0 items-center rounded-full border border-edge px-4 text-small font-semibold hover:bg-tile'

function posts(circle: Circle) {
  setFeed('circles', circle.id)
  router.push({ name: 'home' })
}

function about(circle: Circle) {
  openSheet({ id: circle.id, name: circle.name, owner: circle.owner })
}
</script>

<template>
  <div class="flex flex-col" :class="active === 'dock' ? 'gap-8' : ''" data-circles-page>
    <header v-if="active === 'dock'" class="flex flex-col items-center gap-3 text-center">
      <h1 class="font-display text-display">Circles</h1>
      <p class="max-w-[420px] text-[15px] text-pretty text-mute">
        Share with just a few people. Up to 25 in each circle, and nobody else can see who's in it.
      </p>
      <button type="button" :class="primaryButton" @click="openEditor()">New circle</button>
    </header>

    <header v-else class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3 pt-3.5 pb-4">
      <div class="flex min-w-0 flex-col gap-1">
        <h1 class="font-display text-title">Circles</h1>
        <p class="text-caption text-mute">
          Share with just a few people. Up to 25 in each circle, and nobody else can see who's in it.
        </p>
      </div>
      <button type="button" :class="primaryButton" @click="openEditor()">New circle</button>
    </header>

    <p v-if="off" class="py-10 text-mute">Circles aren't available on this server.</p>

    <div v-else-if="query.isPending.value" role="status" aria-label="Loading circles" class="flex flex-col">
      <div v-for="n in 3" :key="n" :class="row" aria-hidden="true">
        <span class="h-[30px] w-[70px] animate-pulse rounded-full bg-tile motion-reduce:animate-none" />
        <span class="h-4 w-40 animate-pulse rounded bg-tile motion-reduce:animate-none" />
      </div>
    </div>

    <div v-else-if="query.isError.value" class="flex flex-col items-start gap-3 py-10">
      <p class="text-mute">Your circles did not load.</p>
      <button type="button" :class="primaryButton" @click="query.refetch()">Try again</button>
    </div>

    <template v-else>
      <section class="flex flex-col pb-8" aria-labelledby="circles-yours">
        <h2 id="circles-yours" class="pb-1 text-small font-semibold text-mute">Your circles</h2>
        <p v-if="!owned.length" class="py-4 text-[15px] text-mute">
          You haven't made a circle yet. When you post, pick Circle under Audience to share with one.
        </p>
        <ul v-else class="flex flex-col">
          <li v-for="circle in owned" :key="circle.id" :class="row">
            <CircleAvatars :avatars="circle.avatars" :size="30" ring="border-bg" />
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="truncate font-semibold">{{ circle.name }}</span>
              <span class="truncate text-caption text-mute">{{ peopleLabel(circle.members_count) }}</span>
            </span>
            <button type="button" :class="action" @click="posts(circle)">Posts</button>
            <button type="button" :class="action" :aria-label="`Edit ${circle.name}`" @click="openEditor(circle)">
              Edit
            </button>
          </li>
        </ul>
      </section>

      <section class="flex flex-col" aria-labelledby="circles-joined">
        <h2 id="circles-joined" class="pb-1 text-small font-semibold text-mute">Circles you're in</h2>
        <p v-if="!joined.length" class="py-4 text-[15px] text-mute">
          When someone adds you to their circle, it shows up here and in your Circles feed.
        </p>
        <ul v-else class="flex flex-col">
          <li v-for="circle in joined" :key="circle.id" :class="row">
            <CircleAvatars :avatars="circle.avatars" :size="30" ring="border-bg" />
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="flex min-w-0 items-center gap-2">
                <span class="truncate font-semibold">{{ circle.name }}</span>
                <span v-if="isNew(circle)" class="sr-only">New posts</span>
                <span v-if="isNew(circle)" aria-hidden="true" class="size-2 shrink-0 rounded-full bg-accent" />
                <span v-if="circle.muted" class="flex shrink-0 items-center gap-1 text-caption text-mute">
                  <AppIcon name="notifications-off-outline" :size="13" />
                  Muted
                </span>
              </span>
              <span class="truncate text-caption text-mute">
                {{ ownerName(circle) }}'s circle · {{ peopleLabel(circle.members_count) }}
              </span>
            </span>
            <button type="button" :class="action" @click="posts(circle)">Posts</button>
            <button type="button" :class="action" :aria-label="`About ${circle.name}`" @click="about(circle)">
              About
            </button>
          </li>
        </ul>
      </section>
    </template>
  </div>
</template>
