<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { cropSrc, focusPosition } from '../focus'
import { activeGallery, displayTitle, type PortfolioViewModel } from '../model'
import { usePortfolioNav } from '../nav'
import type { PortfolioPostDetail, PortfolioTarget } from '../types'
import PfIcon from './PfIcon.vue'
import PfRoot from './PfRoot.vue'
import PfText from './PfText.vue'
import PhotoTile from './PhotoTile.vue'
import PortfolioFooter from './PortfolioFooter.vue'

const props = defineProps<{
  model: PortfolioViewModel
  detail: PortfolioPostDetail
}>()

const { t } = useI18n()
const nav = usePortfolioNav()
const index = ref(0)
const revealed = ref(false)
const copied = ref(false)

const post = computed(() => props.detail.post)
const current = computed(() => post.value.media[Math.min(index.value, post.value.media.length - 1)] ?? null)
const hidden = computed(() => post.value.sensitive && !revealed.value)
const gallery = computed(() => activeGallery({ galleries: props.model.galleries, galleryId: props.detail.gallery }))
const title = computed(() => displayTitle(props.model))
const back = computed<PortfolioTarget>(() =>
  props.detail.gallery ? { name: 'gallery', id: props.detail.gallery } : { name: 'home' },
)
const previous = computed<PortfolioTarget | null>(() =>
  props.detail.previous_id ? { name: 'post', id: props.detail.previous_id, gallery: props.detail.gallery } : null,
)
const next = computed<PortfolioTarget | null>(() =>
  props.detail.next_id ? { name: 'post', id: props.detail.next_id, gallery: props.detail.gallery } : null,
)
const more = computed(() => props.model.posts.filter((item) => item.id !== post.value.id).slice(0, 5))

const details = computed(() => {
  const rows: { label: string; value: string; href?: string | null }[] = []
  if (post.value.created_at) {
    const date = new Date(post.value.created_at)
    if (!Number.isNaN(date.getTime())) {
      rows.push({
        label: t('webui.portfolio.portfolio_post_view.detail_posted'),
        value: date.toLocaleDateString(undefined, { dateStyle: 'medium' }),
      })
    }
  }
  if (post.value.place) {
    rows.push({
      label: t('webui.portfolio.portfolio_post_view.detail_location'),
      value: [post.value.place.name, post.value.place.country].filter(Boolean).join(', '),
    })
  }
  if (post.value.license?.title) {
    rows.push({
      label: t('webui.portfolio.portfolio_post_view.detail_license'),
      value: post.value.license.title,
      href: post.value.license.url,
    })
  }
  return rows
})

function step(offset: number) {
  const target = index.value + offset
  if (target >= 0 && target < post.value.media.length) {
    index.value = target
  }
}

async function copyLink() {
  try {
    await navigator.clipboard.writeText(window.location.href)
    copied.value = true
    setTimeout(() => {
      copied.value = false
    }, 1600)
  } catch {
    copied.value = false
  }
}

function onKeydown(event: KeyboardEvent) {
  const target = event.target as HTMLElement | null
  if (target && ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)) {
    return
  }
  if (event.key === 'ArrowLeft') {
    step(-1)
  } else if (event.key === 'ArrowRight') {
    step(1)
  }
}

watch(
  () => post.value.id,
  () => {
    index.value = 0
    revealed.value = false
  },
)

onMounted(() => {
  if (nav.interactive) {
    window.addEventListener('keydown', onKeydown)
  }
})

onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))

const round =
  'flex size-11 items-center justify-center rounded-full hover:bg-(--pf-tile) aria-disabled:pointer-events-none aria-disabled:opacity-30'
const overlay = 'flex size-11 items-center justify-center rounded-full bg-black/60 text-white disabled:opacity-30'
</script>

<template>
  <PfRoot :settings="model.settings">
    <div class="flex min-h-dvh flex-col">
      <header class="mx-auto flex min-h-[72px] w-full max-w-[1200px] items-center justify-between gap-4 px-6">
        <a
          :href="nav.href(back)"
          class="inline-flex min-h-11 min-w-0 items-center gap-1.5 text-[15px] font-semibold"
          @click="nav.go(back, $event)"
        >
          <PfIcon name="chevron-back" :size="18" />
          <span class="truncate"><PfText :text="title" :emojis="model.account.emojis" /></span>
        </a>
        <span v-if="gallery" class="hidden truncate text-[13px] text-(--pf-mute) @xl:block">{{ gallery.title }}</span>
        <div class="flex shrink-0 gap-1">
          <a
            :href="previous ? nav.href(previous) : undefined"
            :aria-label="t('webui.portfolio.portfolio_post_view.previous_post')"
            :aria-disabled="previous ? undefined : 'true'"
            :class="round"
            @click="previous && nav.go(previous, $event)"
          >
            <PfIcon name="arrow-back" :size="20" />
          </a>
          <a
            :href="next ? nav.href(next) : undefined"
            :aria-label="t('webui.portfolio.portfolio_post_view.next_post')"
            :aria-disabled="next ? undefined : 'true'"
            :class="round"
            @click="next && nav.go(next, $event)"
          >
            <PfIcon name="arrow-forward" :size="20" />
          </a>
        </div>
      </header>

      <main class="mx-auto flex w-full max-w-[1200px] flex-wrap items-start gap-10 px-6 pt-4 pb-14">
        <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-3.5">
          <div
            v-if="current"
            class="relative flex h-[min(78vh,760px)] min-h-72 items-center justify-center overflow-hidden rounded-md bg-(--pf-tile) @max-3xl:aspect-[4/5] @max-3xl:h-auto @max-3xl:min-h-0"
          >
            <video
              v-if="current.type === 'video' && !hidden"
              :key="current.id"
              :src="current.url"
              :poster="current.preview_url"
              controls
              playsinline
              preload="metadata"
              class="max-h-full max-w-full"
            />
            <img
              v-else
              :key="current.id"
              :src="current.type === 'image' ? current.url : current.preview_url"
              :alt="current.description ?? ''"
              class="max-h-full max-w-full object-contain"
              :class="hidden ? 'scale-110 blur-2xl' : ''"
            />

            <div
              v-if="hidden"
              class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-black/35 p-6 text-center text-white"
            >
              <PfIcon name="eye-off" :size="28" />
              <p class="text-[17px] font-semibold">
                <PfText v-if="post.spoiler_text" :text="post.spoiler_text" :emojis="post.emojis" />
                <template v-else>{{ t('webui.common.sensitive_content') }}</template>
              </p>
              <button
                type="button"
                class="inline-flex h-11 items-center rounded-full bg-white px-6 text-[15px] font-semibold text-black"
                @click="revealed = true"
              >
                {{ t('webui.common.show') }}
              </button>
            </div>

            <template v-if="post.media.length > 1 && !hidden">
              <button
                type="button"
                :aria-label="t('webui.common.previous_photo')"
                :class="[overlay, 'absolute top-1/2 left-4 -translate-y-1/2']"
                :disabled="index === 0"
                @click="step(-1)"
              >
                <PfIcon name="chevron-back" :size="20" />
              </button>
              <button
                type="button"
                :aria-label="t('webui.common.next_photo')"
                :class="[overlay, 'absolute top-1/2 right-4 -translate-y-1/2']"
                :disabled="index >= post.media.length - 1"
                @click="step(1)"
              >
                <PfIcon name="chevron-forward" :size="20" />
              </button>
              <span
                class="absolute bottom-4 left-4 flex h-8 items-center rounded-full bg-black/60 px-3 text-[13px] font-semibold text-white"
              >
                {{ index + 1 }} / {{ post.media.length }}
              </span>
            </template>
          </div>

          <div
            v-if="post.media.length > 1"
            role="list"
            :aria-label="t('webui.portfolio.portfolio_post_view.photos_label')"
            class="flex flex-wrap gap-2"
          >
            <button
              v-for="(media, position) in post.media"
              :key="media.id"
              type="button"
              role="listitem"
              :aria-label="
                position === index
                  ? t('webui.portfolio.portfolio_post_view.photo_label_selected', { number: position + 1 })
                  : t('webui.portfolio.portfolio_post_view.photo_label', { number: position + 1 })
              "
              :aria-current="position === index ? 'true' : undefined"
              class="size-16 overflow-hidden rounded-lg bg-(--pf-tile)"
              :class="position === index ? 'ring-2 ring-(--pf-ink) ring-offset-2 ring-offset-(--pf-bg)' : ''"
              @click="index = position"
            >
              <img
                :src="cropSrc(media)"
                alt=""
                class="size-full object-cover"
                :class="post.sensitive && !revealed ? 'blur-md' : ''"
                :style="focusPosition(media) ? { objectPosition: focusPosition(media) } : undefined"
              />
            </button>
          </div>
        </div>

        <aside class="flex flex-[1_1_300px] flex-col gap-6 pt-1 @3xl:max-w-[360px]">
          <p v-if="post.caption" class="text-[17px] leading-[1.5] wrap-anywhere whitespace-pre-line">
            <PfText :text="post.caption" :emojis="post.emojis" />
          </p>
          <dl v-if="details.length" class="m-0 flex flex-col border-t border-(--pf-line)">
            <div
              v-for="row in details"
              :key="row.label"
              class="flex justify-between gap-4 border-b border-(--pf-line) py-3"
            >
              <dt class="text-(--pf-mute)">{{ row.label }}</dt>
              <dd class="m-0 text-right">
                <a v-if="row.href" :href="row.href" rel="license noopener" class="underline underline-offset-4">
                  {{ row.value }}
                </a>
                <template v-else>{{ row.value }}</template>
              </dd>
            </div>
          </dl>
          <div class="flex flex-wrap gap-2">
            <a
              v-if="post.url"
              :href="post.url"
              class="inline-flex h-11 items-center rounded-full bg-(--pf-ink) px-[22px] text-[15px] font-semibold text-(--pf-bg)"
            >
              {{ t('webui.portfolio.portfolio_post_view.view_on_pixelfed') }}
            </a>
            <button
              v-if="nav.interactive"
              type="button"
              class="inline-flex h-11 items-center rounded-full border-[1.5px] border-(--pf-ink) px-[18px] text-[15px] font-semibold"
              @click="copyLink"
            >
              {{ copied ? t('webui.common.link_copied') : t('webui.common.copy_link') }}
            </button>
          </div>
        </aside>
      </main>

      <section v-if="more.length" class="mx-auto flex w-full max-w-[1200px] flex-col gap-4 px-6 pb-16">
        <I18nT
          keypath="webui.portfolio.portfolio_post_view.more_from"
          tag="h2"
          scope="global"
          class="pf-display text-[20px] leading-tight"
        >
          <template #name>
            <template v-if="gallery">{{ gallery.title }}</template>
            <PfText v-else :text="title" :emojis="model.account.emojis" />
          </template>
        </I18nT>
        <div class="grid grid-cols-3 gap-2 @3xl:grid-cols-5">
          <PhotoTile
            v-for="item in more"
            :key="item.id"
            :post="item"
            :gallery="detail.gallery"
            :aspect="1"
            rounded="rounded-md"
          />
        </div>
      </section>

      <PortfolioFooter :model="model" padded="mx-auto w-full max-w-[1200px] px-6" />
    </div>
  </PfRoot>
</template>
