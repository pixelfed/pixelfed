<script setup lang="ts">
import { useInfiniteQuery, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { fetchImportConfig, fetchImportCounts, fetchImportedFiles, fetchImportedPosts } from '@/api/import'
import { keys } from '@/api/keys'
import AppIcon from '@/components/AppIcon.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsNotice from '@/components/Settings/SettingsNotice.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { useInstagramImport } from '@/composables/useInstagramImport'
import { useLayout } from '@/composables/useLayout'
import { getErrorMessage } from '@/lib/http'
import type { Status } from '@/types/pixelfed'
import { formatCount, formatDate } from '@/utils/format'
import { primaryBlockButton, primaryButton, secondaryButton, textButton } from '@/utils/form'

const { t } = useI18n()

const SELECT_LIMIT = 300

const { active } = useLayout()
const queryClient = useQueryClient()
const importer = useInstagramImport()

const config = useQuery({
  queryKey: keys.settings('import'),
  queryFn: fetchImportConfig,
})

const ready = computed(() => !!config.data.value?.enabled && !!config.data.value?.allowed)

const counts = useQuery({
  queryKey: keys.settingsList('import', 'counts'),
  queryFn: fetchImportCounts,
  enabled: ready,
})

const reviewing = ref(false)
const limitHit = ref(false)
const fileInput = ref<HTMLInputElement | null>(null)

const imported = useInfiniteQuery({
  queryKey: keys.settingsList('import', 'posts'),
  queryFn: ({ pageParam }) => fetchImportedPosts(pageParam),
  initialPageParam: null as string | null,
  getNextPageParam: (lastPage) => lastPage.meta?.next_cursor ?? null,
  enabled: reviewing,
})

const isDock = computed(() => active.value === 'dock')
const limit = computed(() => Math.min(SELECT_LIMIT, config.data.value?.limits.max_posts || SELECT_LIMIT))
const selectedCount = computed(() => importer.selected.value.size)
const importedPosts = computed<Status[]>(() => imported.data.value?.pages.flatMap((page) => page.data) ?? [])
const progressPercent = computed(() => {
  const { done, total } = importer.progress.value
  return total > 0 ? Math.round((done / total) * 100) : 0
})

async function onFile(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file || !config.data.value) {
    return
  }
  const existing = await fetchImportedFiles().catch(() => [] as string[])
  await importer.read(file, config.data.value, existing)
}

function toggle(key: string) {
  limitHit.value = !importer.toggle(key, limit.value)
}

async function startImport() {
  try {
    await importer.start()
  } catch (error) {
    importer.error.value = getErrorMessage(error, t('webui.settings.import.did_not_finish'))
  } finally {
    queryClient.invalidateQueries({ queryKey: keys.settingsList('import', 'counts') })
  }
}

function postDate(timestamp: number | null): string {
  return timestamp ? formatDate(timestamp * 1000) : ''
}

function postRoute(status: Status) {
  return { name: 'post', params: { username: status.account.username, id: status.id } }
}

function thumb(status: Status): string | null {
  const media = status.media_attachments?.[0]
  return media ? media.preview_url || media.url : null
}
</script>

<template>
  <SettingsPage
    page="Import"
    :title="reviewing ? t('webui.settings.import.imported_posts') : t('webui.settings.import.title')"
    :back="reviewing ? { to: { name: 'settingsImport' }, label: t('webui.settings.import.title') } : null"
  >
    <input
      ref="fileInput"
      type="file"
      accept=".zip,application/zip"
      class="sr-only"
      tabindex="-1"
      :aria-label="t('webui.settings.import.instagram_export')"
      @change="onFile"
    />

    <SettingsSkeleton v-if="config.isPending.value" :rows="2" />
    <SettingsLoadError v-else-if="config.isError.value" @retry="config.refetch()" />

    <SettingsNotice v-else-if="!config.data.value?.enabled">
      <p>{{ t('webui.settings.import.disabled') }}</p>
    </SettingsNotice>

    <SettingsNotice v-else-if="!config.data.value?.allowed">
      <p>
        {{ t('webui.settings.import.not_allowed') }}
        <a href="/site/kb/import" class="font-semibold text-accent">{{ t('webui.settings.import.learn_more') }}</a>
      </p>
    </SettingsNotice>

    <template v-else-if="reviewing">
      <SettingsSkeleton v-if="imported.isPending.value" :rows="3" />
      <p v-else-if="importedPosts.length === 0" class="py-4 text-mute">{{ t('webui.settings.import.no_imported') }}</p>
      <template v-else>
        <ul class="grid grid-cols-3 gap-1">
          <li v-for="status in importedPosts" :key="status.id">
            <RouterLink :to="postRoute(status)" class="relative block aspect-square overflow-hidden rounded-md bg-tile">
              <img
                v-if="thumb(status)"
                :src="thumb(status) ?? undefined"
                alt=""
                loading="lazy"
                class="size-full object-cover"
              />
              <AppIcon
                v-if="status.pf_type?.includes('video')"
                name="play"
                :size="20"
                class="absolute top-2 right-2 text-white drop-shadow"
              />
            </RouterLink>
          </li>
        </ul>
        <button
          v-if="imported.hasNextPage.value"
          type="button"
          :class="[secondaryButton, 'self-center']"
          :disabled="imported.isFetchingNextPage.value"
          @click="imported.fetchNextPage()"
        >
          {{ imported.isFetchingNextPage.value ? t('webui.common.loading') : t('webui.common.load_more') }}
        </button>
      </template>
    </template>

    <template v-else-if="importer.phase.value === 'idle'">
      <section
        :aria-label="t('webui.settings.import.from_instagram')"
        class="flex flex-col gap-4 rounded-tile bg-tile p-6"
      >
        <AppIcon name="cloud-upload-outline" :size="32" />
        <div class="flex flex-col gap-1">
          <h3 class="font-display text-title-sm">{{ t('webui.settings.import.from_instagram') }}</h3>
          <p class="text-pretty text-mute">
            {{ t('webui.settings.import.from_instagram_body') }}
          </p>
        </div>
        <button
          type="button"
          :class="isDock ? primaryBlockButton : [primaryButton, 'self-start']"
          @click="fileInput?.click()"
        >
          {{ t('webui.settings.import.choose_zip') }}
        </button>
        <a href="/site/kb/import" class="self-start text-small font-semibold text-accent">
          {{ t('webui.settings.import.how_to') }}
        </a>
      </section>

      <p v-if="importer.error.value" class="text-small text-like" role="alert">{{ importer.error.value }}</p>

      <section
        v-if="counts.data.value && (counts.data.value.processing_count || counts.data.value.finished_count)"
        :aria-label="t('webui.settings.import.your_imports')"
        class="flex flex-col divide-y divide-line border-y border-line"
      >
        <div v-if="counts.data.value.processing_count" class="flex min-h-14 items-center justify-between gap-3 py-2">
          <span class="flex flex-col gap-0.5">
            <span class="text-[15px]">{{ t('webui.settings.import.processing') }}</span>
            <span class="text-caption text-mute">{{ t('webui.settings.import.processing_hint') }}</span>
          </span>
          <span class="text-[15px] font-semibold">{{ formatCount(counts.data.value.processing_count) }}</span>
        </div>
        <button
          v-if="counts.data.value.finished_count"
          type="button"
          class="flex min-h-14 items-center justify-between gap-3 py-2 text-left"
          @click="reviewing = true"
        >
          <span class="flex flex-col gap-0.5">
            <span class="text-[15px]">{{ t('webui.settings.import.imported') }}</span>
            <span class="text-caption text-mute">{{ t('webui.settings.import.imported_hint') }}</span>
          </span>
          <span class="flex items-center gap-1.5 text-mute">
            <span class="text-[15px] font-semibold text-ink">{{ formatCount(counts.data.value.finished_count) }}</span>
            <AppIcon name="chevron-forward" :size="18" />
          </span>
        </button>
      </section>
    </template>

    <div v-else-if="importer.phase.value === 'reading'" class="flex flex-col gap-3" role="status">
      <p class="text-mute">{{ t('webui.settings.import.reading', { file: importer.fileName.value }) }}</p>
      <SettingsSkeleton :rows="2" />
    </div>

    <template v-else-if="importer.phase.value === 'selecting'">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex min-w-0 flex-col">
          <span class="text-[15px] font-semibold">
            {{
              selectedCount
                ? t('webui.settings.import.selected', { count: formatCount(selectedCount) })
                : t('webui.settings.import.posts_found', { count: formatCount(importer.candidates.value.length) })
            }}
          </span>
          <span class="text-caption text-mute">
            {{ limitHit ? t('webui.settings.import.limit_hit', { limit }) : t('webui.settings.import.tap_hint') }}
          </span>
        </div>
        <button v-if="selectedCount" type="button" :class="textButton" @click="importer.clear()">
          {{ t('webui.common.clear') }}
        </button>
        <button
          v-else
          type="button"
          :class="textButton"
          :disabled="!importer.candidates.value.length"
          @click="importer.selectFirst(limit)"
        >
          {{ t('webui.settings.import.select_first', { count: Math.min(limit, importer.candidates.value.length) }) }}
        </button>
      </div>

      <p v-if="importer.error.value" class="text-small text-like" role="alert">{{ importer.error.value }}</p>
      <p v-if="!importer.candidates.value.length" class="py-4 text-mute">
        {{ t('webui.settings.import.nothing_new') }}
      </p>

      <ul v-else class="grid grid-cols-3 gap-1">
        <li v-for="candidate in importer.candidates.value" :key="candidate.key" class="flex flex-col gap-1">
          <button
            type="button"
            :aria-pressed="importer.selected.value.has(candidate.key)"
            :aria-label="t('webui.settings.import.post_from', { date: postDate(candidate.takenAt) || 'Instagram' })"
            class="relative block aspect-square overflow-hidden rounded-md bg-tile"
            :class="importer.selected.value.has(candidate.key) ? 'ring-[3px] ring-accent ring-inset' : ''"
            @click="toggle(candidate.key)"
          >
            <img v-if="candidate.preview" :src="candidate.preview" alt="" class="size-full object-cover" />
            <span v-else-if="candidate.isVideo" class="flex size-full items-center justify-center text-mute">
              <AppIcon name="play" :size="28" />
            </span>
            <AppIcon
              v-if="candidate.post.media.length > 1"
              name="albums-outline"
              :size="18"
              class="absolute top-2 left-2 text-white drop-shadow"
            />
            <span
              v-if="importer.selected.value.has(candidate.key)"
              class="absolute top-2 right-2 flex size-6 items-center justify-center rounded-full bg-accent text-on-accent"
            >
              <AppIcon name="checkmark" :size="16" />
            </span>
          </button>
          <span class="truncate text-micro text-mute">{{ postDate(candidate.takenAt) }}</span>
        </li>
      </ul>

      <div
        class="flex items-center gap-3 bg-bg py-3"
        :class="isDock ? 'flex-col-reverse items-stretch' : 'sticky bottom-0 z-10 justify-end'"
      >
        <button type="button" :class="secondaryButton" @click="importer.reset()">{{ t('webui.common.cancel') }}</button>
        <button type="button" :class="primaryButton" :disabled="!selectedCount" @click="startImport">
          {{ t('webui.settings.import.import_posts', { count: formatCount(selectedCount) }, selectedCount) }}
        </button>
      </div>
    </template>

    <section
      v-else-if="importer.phase.value === 'uploading'"
      :aria-label="t('webui.common.uploading')"
      class="flex flex-col gap-3"
      role="status"
    >
      <h3 class="font-display text-title-sm">{{ t('webui.settings.import.uploading_title') }}</h3>
      <p class="text-mute">{{ t('webui.settings.import.keep_open') }}</p>
      <div
        role="progressbar"
        :aria-valuenow="progressPercent"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-label="t('webui.settings.import.upload_progress')"
        class="h-2 overflow-hidden rounded-full bg-tile"
      >
        <span
          class="block h-full rounded-full bg-ink transition-[width] motion-reduce:transition-none"
          :style="{ width: `${progressPercent}%` }"
        />
      </div>
      <p class="text-caption text-mute">
        {{
          t('webui.settings.import.files_progress', {
            done: formatCount(importer.progress.value.done),
            total: formatCount(importer.progress.value.total),
          })
        }}
      </p>
    </section>

    <template v-else-if="importer.phase.value === 'done'">
      <SettingsNotice icon="checkmark-circle">
        <p class="font-semibold">{{ importer.result.value?.message || t('webui.settings.import.on_their_way') }}</p>
        <p>{{ t('webui.settings.import.appear_on_profile') }}</p>
        <ul v-if="importer.result.value?.errors.length" class="list-disc pl-5 text-mute">
          <li v-for="(entry, index) in importer.result.value.errors" :key="index">{{ entry }}</li>
        </ul>
      </SettingsNotice>
      <button type="button" :class="[secondaryButton, 'self-start']" @click="importer.reset()">
        {{ t('webui.common.done') }}
      </button>
    </template>
  </SettingsPage>
</template>
