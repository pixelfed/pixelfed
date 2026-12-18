import { describe, expect, it } from 'vitest'
import {
  emojiMap,
  parseHtml,
  parseRich,
  parseText,
  richLength,
  splitEmoji,
  stripEmoji,
  truncateRich,
  withEmoji,
} from '@/utils/richText'

const emojis = [{ shortcode: 'blobcat', url: 'https://cdn.example.test/blobcat.png' }]

describe('parseText', () => {
  it('returns plain text unchanged', () => {
    expect(parseText('hello world')).toEqual([{ type: 'text', text: 'hello world' }])
  })

  it('links mentions, remote mentions and hashtags', () => {
    expect(parseText('hi @alice and @bob@remote.test #pixels')).toEqual([
      { type: 'text', text: 'hi ' },
      {
        type: 'link',
        kind: 'mention',
        text: '@alice',
        to: { name: 'profile', params: { username: 'alice' } },
        acct: 'alice',
      },
      { type: 'text', text: ' and ' },
      {
        type: 'link',
        kind: 'mention',
        text: '@bob@remote.test',
        to: { name: 'profile', params: { username: 'bob@remote.test' } },
        acct: 'bob@remote.test',
      },
      { type: 'text', text: ' ' },
      { type: 'link', kind: 'hashtag', text: '#pixels', to: { name: 'tag', params: { name: 'pixels' } } },
    ])
  })

  it('leaves numeric hashtags and email-like text alone', () => {
    expect(parseText('issue #123 mail me@example.com')).toEqual([
      { type: 'text', text: 'issue #123 mail me@example.com' },
    ])
  })

  it('uses a custom tag route when given', () => {
    const nodes = parseText('#cats', { tagRoute: (name) => ({ path: `/t/${name}` }) })
    expect(nodes).toEqual([{ type: 'link', kind: 'hashtag', text: '#cats', to: { path: '/t/cats' } }])
  })

  it('links external URLs, drops trailing punctuation and shortens the label', () => {
    const [text, link] = parseText('see https://example.com/a/very/long/path/that/keeps/going/on.')
    expect(text).toEqual({ type: 'text', text: 'see ' })
    expect(link).toMatchObject({
      kind: 'external',
      href: 'https://example.com/a/very/long/path/that/keeps/going/on',
    })
    expect((link as { text: string }).text).toHaveLength(33)
    expect((link as { text: string }).text.endsWith('…')).toBe(true)
  })

  it('keeps a closing parenthesis that belongs to the URL', () => {
    const nodes = parseText('https://example.com/a_(b)')
    expect(nodes[0]).toMatchObject({ kind: 'external', href: 'https://example.com/a_(b)' })
  })

  it('collapses runs of blank lines to two breaks', () => {
    expect(parseText('a\n\n\n\nb')).toEqual([
      { type: 'text', text: 'a' },
      { type: 'break' },
      { type: 'break' },
      { type: 'text', text: 'b' },
    ])
  })

  it('trims leading and trailing breaks', () => {
    expect(parseText('\n\nhi\n\n')).toEqual([{ type: 'text', text: 'hi' }])
  })
})

describe('parseHtml', () => {
  it('turns paragraphs and line breaks into text and breaks', () => {
    expect(parseHtml('<p>one</p><p>two<br>three</p>')).toEqual([
      { type: 'text', text: 'one' },
      { type: 'break' },
      { type: 'break' },
      { type: 'text', text: 'two' },
      { type: 'break' },
      { type: 'text', text: 'three' },
    ])
  })

  it('maps inline formatting to marks', () => {
    expect(parseHtml('<b>bold</b> <em>it</em> <del>gone</del>')).toEqual([
      { type: 'mark', mark: 'strong', children: [{ type: 'text', text: 'bold' }] },
      { type: 'text', text: ' ' },
      { type: 'mark', mark: 'em', children: [{ type: 'text', text: 'it' }] },
      { type: 'text', text: ' ' },
      { type: 'mark', mark: 's', children: [{ type: 'text', text: 'gone' }] },
    ])
  })

  it('drops scripts, styles and form controls', () => {
    expect(
      parseHtml('safe<script>alert(1)</script><style>p{}</style><button>x</button><textarea>y</textarea>'),
    ).toEqual([{ type: 'text', text: 'safe' }])
  })

  it('uses the alt text of images', () => {
    expect(parseHtml('<img src="x.png" alt="a cat">')).toEqual([{ type: 'text', text: 'a cat' }])
  })

  it('numbers ordered list items', () => {
    const nodes = parseHtml('<ol start="3"><li>a</li><li>b</li></ol>')
    const text = nodes.map((node) => (node.type === 'text' ? node.text : '\n')).join('')
    expect(text).toBe('3. a\n4. b')
  })

  it('creates hashtag links from Mastodon-style markup', () => {
    const nodes = parseHtml(
      '<a href="https://remote.test/tags/cats" class="mention hashtag" rel="tag">#<span>cats</span></a>',
    )
    expect(nodes).toEqual([
      { type: 'link', kind: 'hashtag', text: '#cats', to: { name: 'tag', params: { name: 'cats' } } },
    ])
  })

  it('resolves mentions against the provided mention list', () => {
    const nodes = parseHtml('<a href="https://remote.test/@bob" class="u-url mention">@<span>bob</span></a>', {
      mentions: [{ acct: 'bob@remote.test', username: 'bob', url: 'https://remote.test/@bob' }],
    })
    expect(nodes).toEqual([
      {
        type: 'link',
        kind: 'mention',
        text: '@bob',
        to: { name: 'profile', params: { username: 'bob@remote.test' } },
        acct: 'bob@remote.test',
      },
    ])
  })

  it('hides the invisible parts of shortened URLs and adds an ellipsis', () => {
    const nodes = parseHtml(
      '<a href="https://example.com/long/path"><span class="invisible">https://</span><span class="ellipsis">example.com/lo</span><span class="invisible">ng/path</span></a>',
    )
    expect(nodes).toEqual([
      { type: 'link', kind: 'external', text: 'example.com/lo…', href: 'https://example.com/long/path' },
    ])
  })

  it('does not turn non-http links into anchors', () => {
    expect(parseHtml('<a href="javascript:alert(1)">click</a>')).toEqual([{ type: 'text', text: 'click' }])
  })

  it('emits block nodes only when blocks are enabled', () => {
    expect(parseHtml('<blockquote>quoted</blockquote>', { blocks: true })).toEqual([
      { type: 'block', block: 'quote', children: [{ type: 'text', text: 'quoted' }] },
    ])
    expect(parseHtml('<blockquote>quoted</blockquote>')).toEqual([{ type: 'text', text: 'quoted' }])
  })
})

describe('emoji', () => {
  it('only keeps http(s) emoji URLs', () => {
    const map = emojiMap([
      ...emojis,
      { shortcode: 'bad', url: 'javascript:alert(1)' },
      { shortcode: '', url: 'https://x.test/a.png' },
    ])
    expect([...map.keys()]).toEqual(['blobcat'])
    expect(emojiMap(null).size).toBe(0)
  })

  it('splits text around known shortcodes only', () => {
    const map = emojiMap(emojis)
    expect(splitEmoji('hi :blobcat: and :unknown:', map)).toEqual([
      { type: 'text', text: 'hi ' },
      { type: 'emoji', shortcode: 'blobcat', url: emojis[0].url },
      { type: 'text', text: ' and :unknown:' },
    ])
  })

  it('does not match shortcodes glued to other word characters', () => {
    expect(splitEmoji('a:blobcat:b', emojiMap(emojis))).toEqual([{ type: 'text', text: 'a:blobcat:b' }])
  })

  it('strips known shortcodes from plain text', () => {
    expect(stripEmoji('hello :blobcat: world :nope:', emojis)).toBe('hello world :nope:')
    expect(stripEmoji('no emoji here', emojis)).toBe('no emoji here')
  })

  it('replaces shortcodes inside marks and blocks', () => {
    const nodes = withEmoji(
      [{ type: 'mark', mark: 'strong', children: [{ type: 'text', text: ':blobcat:' }] }],
      emojiMap(emojis),
    )
    expect(nodes).toEqual([
      { type: 'mark', mark: 'strong', children: [{ type: 'emoji', shortcode: 'blobcat', url: emojis[0].url }] },
    ])
  })
})

describe('parseRich', () => {
  it('prefers html over text and returns nothing for empty input', () => {
    expect(parseRich({ html: '<p>from html</p>', text: 'from text' })).toEqual([{ type: 'text', text: 'from html' }])
    expect(parseRich({ text: 'from text' })).toEqual([{ type: 'text', text: 'from text' }])
    expect(parseRich({ html: '  ', text: null })).toEqual([])
  })

  it('applies custom emoji', () => {
    expect(parseRich({ text: ':blobcat:', emojis })).toEqual([
      { type: 'emoji', shortcode: 'blobcat', url: emojis[0].url },
    ])
  })
})

describe('richLength and truncateRich', () => {
  const nodes = parseRich({ text: 'abc :blobcat: @alice', emojis })

  it('counts text, links and a fixed width per emoji', () => {
    expect(richLength(nodes)).toBe('abc '.length + 2 + ' '.length + '@alice'.length)
  })

  it('returns the input when the limit is not finite', () => {
    expect(truncateRich(nodes, Infinity)).toBe(nodes)
  })

  it('cuts text at the budget', () => {
    expect(truncateRich([{ type: 'text', text: 'abcdef' }], 3)).toEqual([{ type: 'text', text: 'abc' }])
    expect(truncateRich([{ type: 'text', text: 'abcdef' }], 0)).toEqual([])
  })

  it('stops after the budget runs out and trims trailing breaks', () => {
    const cut = truncateRich(parseRich({ text: 'ab\ncd' }), 2)
    expect(cut).toEqual([{ type: 'text', text: 'ab' }])
  })

  it('keeps structure while truncating inside marks', () => {
    const marked = parseHtml('<b>bold text</b> tail')
    expect(truncateRich(marked, 4)).toEqual([
      { type: 'mark', mark: 'strong', children: [{ type: 'text', text: 'bold' }] },
    ])
  })
})
