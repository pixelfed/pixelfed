import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import AdminMediaPreview from '@/components/admin/AdminMediaPreview.vue'
import EmojiUploadModal from '@/components/admin/EmojiUploadModal.vue'
import LandingCreatorsModal from '@/components/admin/LandingCreatorsModal.vue'
import { i18n } from '@/i18n'
import enUS from '@/i18n/locales/en-US.json'
import { formatCount } from '@/utils/format'

vi.mock('@/components/Avatar.vue', () => ({ default: { props: ['name'], template: '<span>{{ name }}</span>' } }))
vi.mock('@/composables/useAdminContent', () => ({
  useUploadEmoji: () => ({ isPending: ref(false), mutate: () => {} }),
}))
vi.mock('@/composables/useAdminServer', () => ({
  useLandingCreatorSearch: () => ({ data: ref([]), isFetched: ref(false), isFetching: ref(false) }),
}))

const t = i18n.global.t
const flat = (html: string) =>
  html
    .replace(/<[^>]*>/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()

const stubs = {
  ModalShell: { props: ['label', 'panel'], template: '<div><slot /></div>' },
  AppIcon: true,
  EmojiText: { props: ['text'], template: '<span>{{ text }}</span>' },
  IconButton: { props: ['label'], template: '<button :aria-label="label" />' },
}
const render = (component: object, props: Record<string, unknown> = {}) =>
  mount(component, { props, global: { plugins: [i18n], stubs } })

const limits = {
  limit: 50_000,
  ceiling: 500_000,
  intake: 2_000_000,
  limits: [],
  shrink: true,
  shrink_remote: true,
  shrink_size: 128,
  sizes: [],
  webp_local: false,
}

describe('emoji upload modal', () => {
  it('matches the pre-conversion text before a file is chosen', () => {
    const wrapper = render(EmojiUploadModal, { categories: [], limits })
    expect(flat(wrapper.html())).toBe(
      'Upload emoji Choose an image PNG, JPG, GIF or WebP. Square works best. Shortcode ' +
        'People type :shortcode: to use it. Letters, numbers and underscores. Category Cancel Upload',
    )
    expect(wrapper.find('#emoji-shortcode').attributes('placeholder')).toBe('film_camera')
    expect(wrapper.find('#emoji-category').attributes('placeholder')).toBe('Optional')
    expect(wrapper.find('button[aria-label="Close"]').exists()).toBe(true)
  })

  it('matches the pre-conversion size choices and warnings after a file is chosen', async () => {
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:x', revokeObjectURL: () => {} }))
    const wrapper = render(EmojiUploadModal, { categories: [], limits })
    const input = wrapper.find('input[type="file"]')
    const file = new File([new Uint8Array(80_000)], 'party face.png', { type: 'image/png' })
    Object.defineProperty(input.element, 'files', { value: [file], configurable: true })
    await input.trigger('change')
    expect(wrapper.text()).toContain('Choose another image')
    expect(wrapper.find('[data-emoji-over-limit]').text()).toBe(
      '80 KB is over the 50 KB limit. Shrink it, or keep the original.',
    )
    const choices = wrapper.findAll('fieldset label').map((el) => flat(el.html()))
    expect(choices).toEqual([
      'Shrink it Fits in 128 × 128, recompressed. Usually 10 to 40 KB.',
      'Keep the original 80 KB, over the 50 KB limit. Staff can keep it.',
    ])
    expect((wrapper.find('#emoji-shortcode').element as HTMLInputElement).value).toBe('party_face')
  })

  it('shows the intake error and ceiling warning with the pre-conversion wording', async () => {
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:x', revokeObjectURL: () => {} }))
    const big = render(EmojiUploadModal, { categories: [], limits })
    const bigInput = big.find('input[type="file"]')
    Object.defineProperty(bigInput.element, 'files', {
      value: [new File([new Uint8Array(3_000_000)], 'a.png', { type: 'image/png' })],
      configurable: true,
    })
    await bigInput.trigger('change')
    expect(big.find('[role="alert"]').text()).toBe('That image is 3 MB. The most you can upload is 2 MB.')

    const mid = render(EmojiUploadModal, { categories: [], limits })
    const midInput = mid.find('input[type="file"]')
    Object.defineProperty(midInput.element, 'files', {
      value: [new File([new Uint8Array(600_000)], 'a.png', { type: 'image/png' })],
      configurable: true,
    })
    await midInput.trigger('change')
    expect(flat(mid.find('[data-emoji-over-limit]').html())).toBe(
      '600 KB is over 500 KB , the most this server keeps, so it will be shrunk.',
    )
  })
})

describe('landing creators modal', () => {
  const info = new Map([
    ['1', { id: '1', username: 'ada', display_name: 'Ada', avatar: null, posts: 1, problem: null }],
    ['2', { id: '2', username: 'bob', display_name: 'Bob', avatar: null, posts: 1234, problem: 'No public photo' }],
  ])

  it('matches the pre-conversion text for an empty list', () => {
    const wrapper = render(LandingCreatorsModal, { info: new Map(), max: 12, modelValue: [] })
    expect(flat(wrapper.html())).toBe(
      'Featured Creators Up to 12 people, shared by every layout. Each shows with their newest public photo and ' +
        'skips the like minimum. Find an account to feature Your list 0 of 12 No one is featured yet. ' +
        'Changes save with the rest of your settings. Done',
    )
    expect(wrapper.find('input[type="search"]').attributes('placeholder')).toBe('Find an account on this server')
  })

  it('matches the pre-conversion rows, labels and hints', () => {
    const wrapper = render(LandingCreatorsModal, { info, max: 12, modelValue: ['1', '2'] })
    const rows = wrapper.findAll('ol li').map((el) => flat(el.html()))
    expect(rows[0]).toBe('ada Ada @ada · 1 posts')
    expect(rows[1]).toBe('bob Bob @bob · 1,234 posts No public photo, not shown on the landing page')
    expect(wrapper.find('[aria-label="Move @ada, position 1 of 2. Use the arrow keys."]').exists()).toBe(true)
    expect(wrapper.find('[aria-label="Remove @bob"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('2 of 12')
    expect(wrapper.text()).toContain('Drag to change the order, or use the arrow keys on a handle.')
  })
})

describe('admin media preview', () => {
  const media = (n: number, type: string) =>
    Array.from({ length: n }, (_, i) => ({
      id: String(i),
      type,
      url: `/m/${i}.jpg`,
      preview_url: `/m/${i}.jpg`,
      description: null,
    }))

  it.each([
    [2, '2 photos'],
    [1234, '1,234 photos'],
  ])('shows the photo count for %i items', (n, expected) => {
    const wrapper = render(AdminMediaPreview, { media: media(n, 'image') })
    expect(wrapper.text()).toContain(expected)
  })

  it('shows nothing extra for a single photo', () => {
    const wrapper = render(AdminMediaPreview, { media: media(1, 'image') })
    expect(wrapper.text()).not.toMatch(/\bphotos?\b/)
  })
})

type Case = {
  key: string
  params?: Record<string, string | number>
  one: string
  many: string
}

const n = (template: string, count: number, extra: Record<string, string | number> = {}) =>
  Object.entries(extra).reduce(
    (text, [name, value]) => text.replace(`{${name}}`, String(value)),
    template.replace('{n}', formatCount(count)),
  )

const pluralCases: Case[] = [
  { key: 'account_messages.group_chat', one: 'Group chat, {n} person', many: 'Group chat, {n} people' },
  { key: 'account_messages.open_for', one: 'Open for {n} more minute', many: 'Open for {n} more minutes' },
  {
    key: 'account_messages.people_and_others',
    params: { first: 'ada', second: 'bob' },
    one: 'ada, bob and {n} other',
    many: 'ada, bob and {n} others',
  },
  { key: 'account_messages.report_count', one: '{n} report', many: '{n} reports' },
  { key: 'admin_media_preview.item_count', one: '{n} item', many: '{n} items' },
  { key: 'admin_media_preview.photo_count', one: '{n} photo', many: '{n} photos' },
  { key: 'admin_search.signup_count', one: '{n} signup', many: '{n} signups' },
  { key: 'allow_servers_modal.summary_allowed', one: '{n} server allowed.', many: '{n} servers allowed.' },
  {
    key: 'allow_servers_modal.summary_already',
    one: '{n} was already allowed.',
    many: '{n} were already allowed.',
  },
  {
    key: 'allow_servers_modal.summary_updated',
    one: '{n} server now includes subdomains.',
    many: '{n} servers now include subdomains.',
  },
  { key: 'blocklist_import_modal.apply', one: 'Apply to {n} server', many: 'Apply to {n} servers' },
  {
    key: 'blocklist_import_modal.skipped',
    one: '{n} line was skipped, like hidden domains or your own server.',
    many: '{n} lines were skipped, like hidden domains or your own server.',
  },
  {
    key: 'blocklist_import_modal.summary',
    params: { changed: '7' },
    one: '{n} new server, 7 with more restrictions',
    many: '{n} new servers, 7 with more restrictions',
  },
  {
    key: 'email_checks_modal.joined_posts',
    params: { time: 'Jan 1' },
    one: 'Joined Jan 1 · {n} post',
    many: 'Joined Jan 1 · {n} posts',
  },
  {
    key: 'emoji_copy_modal.copied_some',
    one: 'Copied {n} emoji. Some could not be copied.',
    many: 'Copied {n} emoji. Some could not be copied.',
  },
  { key: 'emoji_copy_modal.copy_count', one: 'Copy {n} emoji', many: 'Copy {n} emoji' },
  { key: 'emoji_storage_sheet.cloud_files', one: '{n} file on cloud.', many: '{n} files on cloud.' },
  { key: 'emoji_storage_sheet.done_clear', one: 'Cleared {n} emoji', many: 'Cleared {n} emoji' },
  {
    key: 'emoji_storage_sheet.done_merge',
    one: 'Merged {n} duplicate image',
    many: 'Merged {n} duplicate images',
  },
  {
    key: 'emoji_storage_sheet.done_move_cloud',
    one: 'Moved {n} emoji to cloud',
    many: 'Moved {n} emoji to cloud',
  },
  {
    key: 'emoji_storage_sheet.done_move_local',
    one: 'Moved {n} emoji to this server',
    many: 'Moved {n} emoji to this server',
  },
  { key: 'emoji_storage_sheet.done_remove', one: 'Removed {n} emoji', many: 'Removed {n} emoji' },
  { key: 'emoji_storage_sheet.done_scan', one: 'Checked {n} file', many: 'Checked {n} files' },
  {
    key: 'emoji_storage_sheet.done_webp',
    one: 'Converted {n} file to WebP',
    many: 'Converted {n} files to WebP',
  },
  {
    key: 'emoji_storage_sheet.duplicate_images',
    one: '{n} image is saved more than once. Every name keeps working.',
    many: '{n} images are saved more than once. Every name keeps working.',
  },
  { key: 'emoji_storage_sheet.emoji_count', one: '{n} emoji', many: '{n} emoji' },
  { key: 'emoji_storage_sheet.file_count', one: '{n} file', many: '{n} files' },
  {
    key: 'emoji_storage_sheet.kept_as_is',
    one: '{n} file stays as is, WebP was not smaller.',
    many: '{n} files stay as is, WebP was not smaller.',
  },
  {
    key: 'emoji_storage_sheet.local_target_cloud',
    one: '{n} file on this server. New emoji go to cloud, like media.',
    many: '{n} files on this server. New emoji go to cloud, like media.',
  },
  {
    key: 'emoji_storage_sheet.local_target_local',
    one: '{n} file on this server. New emoji go to this server, like media.',
    many: '{n} files on this server. New emoji go to this server, like media.',
  },
  { key: 'emoji_storage_sheet.merge_button', one: 'Merge {n} file', many: 'Merge {n} files' },
  { key: 'emoji_storage_sheet.merge_label', one: 'Merge, frees {n} file', many: 'Merge, frees {n} files' },
  {
    key: 'emoji_storage_sheet.merge_title',
    one: 'Merge {n} duplicate image',
    many: 'Merge {n} duplicate images',
  },
  { key: 'emoji_storage_sheet.move_label', one: 'Move {n} file', many: 'Move {n} files' },
  {
    key: 'emoji_storage_sheet.not_webp',
    params: { remote: '5' },
    one: '{n} file is PNG, GIF or JPEG, 5 from other servers.',
    many: '{n} files are PNG, GIF or JPEG, 5 from other servers.',
  },
  { key: 'emoji_storage_sheet.server_count', one: '{n} server', many: '{n} servers' },
  {
    key: 'emoji_storage_sheet.unscanned',
    one: '{n} file has not been checked yet.',
    many: '{n} files have not been checked yet.',
  },
  { key: 'emoji_storage_sheet.webp_label', one: 'Convert {n} file', many: 'Convert {n} files' },
  { key: 'island_modal.account_count', one: '{n} account', many: '{n} accounts' },
  { key: 'island_modal.server_count', one: '{n} server', many: '{n} servers' },
  {
    key: 'island_panel.on_seeded',
    one: 'Island mode is on. {n} server was allowed first.',
    many: 'Island mode is on. {n} servers were allowed first.',
  },
  {
    key: 'island_panel.on_summary',
    one: 'On. Only federating with {n} allowed server.',
    many: 'On. Only federating with {n} allowed servers.',
  },
]

const adminMessages = (enUS as { webui: { admin: Record<string, Record<string, string>> } }).webui.admin
const batchGroups = [
  'account_messages',
  'admin_media_preview',
  'admin_nav_sheet',
  'admin_search',
  'admin_settings_modal',
  'admin_sidebar',
  'admin_topbar',
  'allow_servers_modal',
  'autospam_words_modal',
  'blocked_media_modal',
  'blocklist_import_modal',
  'directory_posts_modal',
  'discover_categories',
  'discover_category_modal',
  'discover_keep_out_modal',
  'email_checks_modal',
  'emoji_copy_modal',
  'emoji_storage_sheet',
  'emoji_upload_modal',
  'feed_filters_modal',
  'group_settings_panel',
  'island_modal',
  'island_panel',
  'landing_creators_modal',
]
const admin = Object.fromEntries(Object.entries(adminMessages).filter(([group]) => batchGroups.includes(group)))

describe('plural messages in this batch', () => {
  it('covers every plural key in the converted groups', () => {
    const found = Object.entries(admin).flatMap(([group, keys]) =>
      Object.entries(keys)
        .filter(([, message]) => typeof message === 'string' && message.includes(' | '))
        .map(([key]) => `${group}.${key}`),
    )
    expect(found.toSorted()).toEqual(pluralCases.map((c) => c.key).toSorted())
  })

  describe.each(pluralCases)('$key', ({ key, params = {}, one, many }) => {
    it.each([0, 1, 2, 1234])('renders %i with the pre-conversion wording', (count) => {
      const actual = t(`webui.admin.${key}`, { count: formatCount(count), ...params }, count)
      expect(actual).toBe(n(count === 1 ? one : many, count))
    })
  })

  it('does not let a numeric count param replace the plural choice', () => {
    expect(t('webui.admin.emoji_storage_sheet.file_count', { count: 1 }, 1)).toBe('1 file')
    expect(t('webui.admin.emoji_storage_sheet.file_count', { count: 0 }, 0)).toBe('0 files')
  })
})

describe('emoji storage sheet run-time keys', () => {
  it.each([
    ['move_local', 'Moved 3 of 5 to this server'],
    ['move_cloud', 'Moved 3 of 5 to cloud'],
  ])('resolves failed_%s with done and total', (key, expected) => {
    expect(t(`webui.admin.emoji_storage_sheet.failed_${key}`, { done: '3', total: '5' })).toBe(expected)
  })

  it.each([
    ['move_local', 0, 'Moved 0 emoji to this server'],
    ['move_local', 1, 'Moved 1 emoji to this server'],
    ['move_local', 1234, 'Moved 1,234 emoji to this server'],
    ['move_cloud', 0, 'Moved 0 emoji to cloud'],
    ['move_cloud', 1, 'Moved 1 emoji to cloud'],
    ['move_cloud', 2, 'Moved 2 emoji to cloud'],
  ])('resolves done_%s for %i', (key, count, expected) => {
    expect(t(`webui.admin.emoji_storage_sheet.done_${key}`, { count: formatCount(count) }, count)).toBe(expected)
  })

  it.each(['scan', 'move_cloud', 'move_local', 'merge', 'clear', 'remove', 'webp'])(
    'has running, done and failed messages for %s',
    (action) => {
      const sheet = adminMessages.emoji_storage_sheet
      for (const prefix of ['running_', 'done_', 'failed_']) {
        expect(sheet[`${prefix}${action}`], `${prefix}${action}`).toBeTruthy()
      }
    },
  )
})
