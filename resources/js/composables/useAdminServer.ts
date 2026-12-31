import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  actOnApp,
  actOnNewsroomPost,
  createNewsroomPost,
  deleteNewsroomPost,
  fetchApps,
  fetchLandingQualifying,
  fetchNewsroom,
  fetchNewsroomPost,
  fetchSettings,
  fetchSitePages,
  previewLanding,
  previewBrandColor,
  removeBrandImage,
  resetSitePage,
  saveAppSettings,
  saveSitePage,
  searchLandingCreators,
  sendTestEmail,
  setBrandCloud,
  updateNewsroomPost,
  updateNewsroomStyle,
  updateSettings,
  uploadBrandImage,
} from '@/api/admin'
import { fetchLanding } from '@/api/instance'
import { keys } from '@/api/keys'
import { applyBrand } from '@/lib/brand'
import type { LandingDraft } from '@/lib/landingLayouts'
import type {
  AdminApp,
  AdminAppAction,
  AdminAppFilter,
  AdminAppSettings,
  AdminAppsPage,
  AdminSettings,
  BrandSlot,
  BrandUpdate,
  AdminSitePage,
  NewsroomAction,
  NewsroomInput,
  NewsroomPage,
  SitePageKey,
} from '@/types/admin'
import type { AnnouncementStyle, SiteConfig } from '@/types/pixelfed'

export function useSettings() {
  return useQuery({
    queryKey: keys.adminSettings(),
    queryFn: fetchSettings,
    staleTime: 60_000,
  })
}

export function useSaveSettings() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: updateSettings,
    onSuccess: (settings) => {
      queryClient.setQueryData(keys.adminSettings(), settings)
      applyBrand(settings.brand.page, settings.brand.css)
      void queryClient.invalidateQueries({ queryKey: keys.adminSession() })
      void queryClient.invalidateQueries({ queryKey: keys.adminOverview(), refetchType: 'none' })
    },
  })
}

function brandMutation<T>(fn: (input: T) => Promise<BrandUpdate>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: fn,
    onSuccess: ({ brand, banner }) => {
      applyBrand(brand.page, brand.css)
      if (queryClient.getQueryData<AdminSettings>(keys.adminSettings())?.banner !== banner) {
        void queryClient.invalidateQueries({ queryKey: keys.adminDirectory() })
        void queryClient.invalidateQueries({ queryKey: keys.instance() })
        void queryClient.invalidateQueries({ queryKey: keys.landing() })
      }
      queryClient.setQueryData<AdminSettings>(keys.adminSettings(), (data) =>
        data ? { ...data, brand, banner } : data,
      )
    },
  })
}

export function useUploadBrandImage() {
  return brandMutation((input: { slot: BrandSlot; file: File; key?: string }) =>
    uploadBrandImage(input.slot, input.file, input.key),
  )
}

export function useRemoveBrandImage() {
  return brandMutation(removeBrandImage)
}

export function useBrandCloud() {
  return brandMutation(setBrandCloud)
}

export function useBrandColor(color: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.adminBrandColor(toValue(color))),
    queryFn: () => previewBrandColor(toValue(color)),
    placeholderData: keepPreviousData,
    staleTime: Infinity,
  })
}

export function useLandingCreatorSearch(q: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.adminLandingCreators(toValue(q).trim())),
    queryFn: () => searchLandingCreators(toValue(q).trim()),
    enabled: computed(() => toValue(q).trim().length > 0),
    placeholderData: keepPreviousData,
    staleTime: 30_000,
  })
}

export function useLandingQualifying(minLikes: MaybeRefOrGetter<number>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: computed(() => keys.adminLandingQualifying(toValue(minLikes))),
    queryFn: () => fetchLandingQualifying(toValue(minLikes)),
    enabled: computed(() => toValue(enabled)),
    placeholderData: keepPreviousData,
    staleTime: 60_000,
  })
}

export function useLandingPreview(draft: MaybeRefOrGetter<LandingDraft | null>) {
  return useQuery({
    queryKey: computed(() => keys.adminLandingPreview(JSON.stringify(toValue(draft)))),
    queryFn: () => {
      const value = toValue(draft)
      return value ? previewLanding(value) : fetchLanding()
    },
    placeholderData: keepPreviousData,
    staleTime: 30_000,
  })
}

export function useTestEmail() {
  return useMutation({ mutationFn: sendTestEmail })
}

export function useSitePages() {
  return useQuery({
    queryKey: keys.adminPages(),
    queryFn: fetchSitePages,
    staleTime: 60_000,
  })
}

function replacePage(queryClient: ReturnType<typeof useQueryClient>, page: AdminSitePage) {
  queryClient.setQueryData<{ data: AdminSitePage[] }>(keys.adminPages(), (data) =>
    data ? { data: data.data.map((item) => (item.key === page.key ? page : item)) } : data,
  )
}

export function useSaveSitePage() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({
      key,
      input,
    }: {
      key: SitePageKey
      input: { title: string | null; content: string; active: boolean }
    }) => saveSitePage(key, input),
    onSuccess: (page) => replacePage(queryClient, page),
  })
}

export function useResetSitePage() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (key: SitePageKey) => resetSitePage(key),
    onSuccess: (page) => replacePage(queryClient, page),
  })
}

export function useNewsroom(page: MaybeRefOrGetter<number>) {
  return useQuery({
    queryKey: computed(() => keys.adminNewsroomList(toValue(page))),
    queryFn: () => fetchNewsroom(toValue(page)),
    staleTime: 30_000,
    placeholderData: keepPreviousData,
  })
}

export function useNewsroomPost(id: MaybeRefOrGetter<string | null>) {
  return useQuery({
    queryKey: computed(() => keys.adminNewsroomPost(toValue(id) ?? '')),
    queryFn: () => fetchNewsroomPost(toValue(id) as string),
    enabled: computed(() => !!toValue(id)),
    staleTime: 0,
  })
}

export function useSaveNewsroomPost() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ id, input }: { id: string | null; input: NewsroomInput }) =>
      id ? updateNewsroomPost(id, input) : createNewsroomPost(input),
    onSuccess: (post) => {
      queryClient.setQueryData(keys.adminNewsroomPost(post.id), post)
      void queryClient.invalidateQueries({ queryKey: [...keys.adminNewsroom(), 'list'] })
    },
  })
}

export function useNewsroomStyle() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (style: AnnouncementStyle) => updateNewsroomStyle(style),
    onSuccess: ({ banner_style }) => {
      queryClient.setQueriesData<NewsroomPage>({ queryKey: [...keys.adminNewsroom(), 'list'] }, (page) =>
        page ? { ...page, banner_style } : page,
      )
      queryClient.setQueryData<SiteConfig>(keys.siteConfig(), (config) =>
        config ? { ...config, announcements: { ...config.announcements, style: banner_style } } : config,
      )
    },
  })
}

export function useNewsroomAction() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ id, action }: { id: string; action: NewsroomAction }) => actOnNewsroomPost(id, action),
    onSuccess: (post) => {
      queryClient.setQueryData(keys.adminNewsroomPost(post.id), post)
      void queryClient.invalidateQueries({ queryKey: [...keys.adminNewsroom(), 'list'] })
    },
  })
}

export function useDeleteNewsroomPost() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (id: string) => deleteNewsroomPost(id),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: keys.adminNewsroom() })
    },
  })
}

export function useApps(
  filter: MaybeRefOrGetter<AdminAppFilter>,
  q: MaybeRefOrGetter<string>,
  page: MaybeRefOrGetter<number>,
) {
  return useQuery({
    queryKey: computed(() => keys.adminAppsList(toValue(filter), toValue(q), toValue(page))),
    queryFn: () => fetchApps(toValue(filter), toValue(q), toValue(page)),
    staleTime: 30_000,
    placeholderData: keepPreviousData,
  })
}

export function useAppAction() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ id, action }: { id: string; action: AdminAppAction }) => actOnApp(id, action),
    onSuccess: (app: AdminApp) => {
      queryClient.setQueriesData<AdminAppsPage>({ queryKey: keys.adminApps() }, (data) =>
        data ? { ...data, data: data.data.map((item) => (item.id === app.id ? app : item)) } : data,
      )
      void queryClient.invalidateQueries({ queryKey: keys.adminApps() })
      void queryClient.invalidateQueries({ queryKey: keys.adminCounts() })
    },
  })
}

export function useSaveAppSettings() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (settings: AdminAppSettings) => saveAppSettings(settings),
    onSuccess: (settings) => {
      queryClient.setQueriesData<AdminAppsPage>({ queryKey: keys.adminApps() }, (data) =>
        data ? { ...data, settings } : data,
      )
      void queryClient.invalidateQueries({ queryKey: keys.adminCounts() })
    },
  })
}
