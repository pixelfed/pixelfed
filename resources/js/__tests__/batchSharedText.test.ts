import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import LinkCardRow from '@/components/linkcards/LinkCardRow.vue'
import { i18n } from '@/i18n'
import type { LinkCard } from '@/types/direct'
import type { Group } from '@/types/groups'
import { formatCount } from '@/utils/format'
import { groupMeta, unavailableTitle } from '@/utils/linkCards'

vi.mock('@/components/Avatar.vue', () => ({ default: { template: '<span />' } }))
vi.mock('@/components/groups/GroupAvatar.vue', () => ({ default: { template: '<span />' } }))
vi.mock('@/components/KitFaces.vue', () => ({ default: { template: '<span />' } }))
vi.mock('@/components/CollectionCover.vue', () => ({ default: { template: '<span />' } }))
vi.mock('@/components/linkcards/LinkCardFollow.vue', () => ({ default: { template: '<span />' } }))
vi.mock('@/components/linkcards/LinkCardJoin.vue', () => ({ default: { template: '<span />' } }))

const t = i18n.global.t

const stubs = {
  RouterLink: { template: '<a><slot /></a>' },
  AppIcon: true,
  Avatar: true,
  CollectionCover: true,
  EmojiText: { props: ['text'], template: '<span>{{ text }}</span>' },
  GroupAvatar: true,
  KitFaces: true,
  LinkCardFollow: true,
  LinkCardJoin: true,
}

function rowText(card: LinkCard): { title: string; sub: string } {
  const wrapper = mount(LinkCardRow, {
    props: { card },
    global: { plugins: [i18n], stubs },
  })
  const [title, sub] = [wrapper.find('b').text(), wrapper.find('span.truncate').text()]
  return { title, sub }
}

function collection(postCount: number): LinkCard {
  return {
    url: 'https://example.test/c/1',
    type: 'collection',
    data: { title: 'Trips', account: { acct: 'amy' }, post_count: postCount, previews: [] },
  } as unknown as LinkCard
}

function kit(itemCount: number, acct?: string): LinkCard {
  return {
    url: 'https://example.test/k/1',
    type: 'starter_kit',
    data: { name: 'Artists', item_count: itemCount, faces: [], account: acct ? { acct } : null },
  } as unknown as LinkCard
}

function group(memberCount: number, membership: Group['membership']): Group {
  return { name: 'Club', member_count: memberCount, membership } as Group
}

describe('shared text matches the pre-conversion wording', () => {
  it('renders link card rows with the original wording', () => {
    expect(rowText({ url: 'u', type: 'status', data: null })).toEqual({
      title: 'This post isn’t available',
      sub: 'It was deleted, or you can’t see it.',
    })
    expect(rowText({ url: 'u', type: 'collection', data: { ...(collection(2) as any).data, title: ' ' } })).toEqual({
      title: 'Untitled',
      sub: 'Collection · amy · 2 posts',
    })
    expect(rowText(kit(3, 'bob'))).toEqual({ title: 'Artists', sub: 'Starter kit · bob · 3 people' })
    expect(rowText(kit(3))).toEqual({ title: 'Artists', sub: 'Starter kit · 3 people' })
  })

  it('names every unavailable card type as before', () => {
    const nouns = {
      link: 'link',
      status: 'post',
      group: 'group',
      group_post: 'group post',
      collection: 'collection',
      starter_kit: 'starter kit',
      account: 'profile',
    } as const
    for (const [type, noun] of Object.entries(nouns)) {
      expect(unavailableTitle(type as keyof typeof nouns, t)).toBe(`This ${noun} isn’t available`)
    }
  })

  it('translates camera and common labels with the original wording', () => {
    expect(t('webui.camera.details_title')).toBe('Camera details')
    expect(t('webui.camera.aperture')).toBe('Aperture')
    expect(t('webui.camera.shutter')).toBe('Shutter')
    expect(t('webui.camera.focal_length')).toBe('Focal length')
    expect(t('webui.camera.focal_with_equivalent', { focal: '50', equiv: 75 })).toBe('50 mm (75 mm equiv.)')
    expect(t('webui.common.log_in')).toBe('Log in')
    expect(t('webui.common.untitled')).toBe('Untitled')
    expect(t('webui.components.welcome_kit.follow_limit')).toBe('You reached the follow limit.')
    expect(t('webui.components.welcome_kit.and_more', { count: 4 })).toBe('and 4 more')
  })
})

describe('plural messages render singular, zero and plural forms', () => {
  const cases: Array<[string, Record<string, unknown>, (count: string) => [string, string]]> = [
    ['webui.components.welcome_kit.meta', {}, (c) => [`${c} person`, `${c} people`]],
    [
      'webui.components.welcome_kit.meta_owner',
      { owner: 'amy' },
      (c) => [`by @amy · ${c} person`, `by @amy · ${c} people`],
    ],
    ['webui.linkcards.collection_meta', { account: 'amy' }, (c) => [`amy · ${c} post`, `amy · ${c} posts`]],
    [
      'webui.linkcards.collection_row_sub',
      { account: 'amy' },
      (c) => [`Collection · amy · ${c} post`, `Collection · amy · ${c} posts`],
    ],
    ['webui.linkcards.followers', {}, (c) => [`${c} follower`, `${c} followers`]],
    ['webui.linkcards.posts', {}, (c) => [`${c} post`, `${c} posts`]],
    ['webui.linkcards.kit_meta', {}, (c) => [`${c} person`, `${c} people`]],
    ['webui.linkcards.kit_meta_owner', { account: 'bob' }, (c) => [`by bob · ${c} person`, `by bob · ${c} people`]],
    ['webui.linkcards.kit_row_sub', {}, (c) => [`Starter kit · ${c} person`, `Starter kit · ${c} people`]],
    [
      'webui.linkcards.kit_row_sub_owner',
      { account: 'bob' },
      (c) => [`Starter kit · bob · ${c} person`, `Starter kit · bob · ${c} people`],
    ],
  ]

  it.each(cases)('%s', (key, params, forms) => {
    for (const count of [0, 1, 2, 1234]) {
      const [one, other] = forms(formatCount(count))
      expect(t(key, { ...params, count: formatCount(count) }, count)).toBe(count === 1 ? one : other)
    }
  })

  it.each(['local', 'private', 'public'] as const)('group meta for %s groups', (membership) => {
    const kind = { local: 'Server only group', private: 'Private group', public: 'Public group' }[membership]
    expect(groupMeta(group(0, membership), t)).toBe(`${kind} · 0 members`)
    expect(groupMeta(group(1, membership), t)).toBe(`${kind} · 1 member`)
    expect(groupMeta(group(5, membership), t)).toBe(`${kind} · 5 members`)
  })
})
