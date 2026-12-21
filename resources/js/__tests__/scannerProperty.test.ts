import * as fc from 'fast-check'
import { describe, expect, it } from 'vitest'
import { findHardcoded } from '@/i18n/tools/hardcoded'
import { ignoredText } from '@/i18n/tools/hardcodedIgnore'

const ATTRIBUTES = ['placeholder', 'title', 'alt', 'aria-label', 'label'] as const

const literal = fc
  .array(fc.stringMatching(/^[a-z]{2,8}$/), { minLength: 1, maxLength: 4 })
  .map((words) => words.join(' '))
const identifier = fc.stringMatching(/^[a-z][a-zA-Z0-9]{0,8}$/)
const messageKey = fc.stringMatching(/^[a-z]{1,6}\.[a-z]{1,6}$/)

interface Node {
  tag: string
  attrs: Array<{ kind: 'literal' | 'translated' | 'bound' | 'plain'; name: string; value: string }>
  body: 'literal' | 'translated' | 'component' | 'interpolation' | 'none'
  bodyValue: string
  children: Node[]
}

const attr = fc.oneof(
  fc.record({
    kind: fc.constant<'literal'>('literal'),
    name: fc.constantFrom(...ATTRIBUTES),
    value: literal,
  }),
  fc.record({
    kind: fc.constant<'translated'>('translated'),
    name: fc.constantFrom(...ATTRIBUTES),
    value: messageKey,
  }),
  fc.record({
    kind: fc.constant<'bound'>('bound'),
    name: fc.constantFrom(...ATTRIBUTES),
    value: identifier,
  }),
  fc.record({
    kind: fc.constant<'plain'>('plain'),
    name: fc.constantFrom('class', 'data-text', 'id'),
    value: literal,
  }),
)

const node: fc.Arbitrary<Node> = fc.letrec<{ node: Node }>((tie) => ({
  node: fc.record({
    tag: fc.constantFrom('div', 'span', 'p', 'button', 'a', 'li'),
    attrs: fc.uniqueArray(attr, { maxLength: 4, selector: (a) => a.name }).map((list) => list as Node['attrs']),
    body: fc.constantFrom('literal', 'translated', 'component', 'interpolation', 'none') as fc.Arbitrary<Node['body']>,
    bodyValue: fc.oneof(literal, messageKey, identifier),
    children: fc.array(tie('node') as fc.Arbitrary<Node>, { maxLength: 2 }),
  }),
})).node

function attrSource(a: Node['attrs'][number]): string {
  if (a.kind === 'translated') return `:${a.name}="t('${a.value}')"`
  if (a.kind === 'bound') return `:${a.name}="${a.value}"`
  return `${a.name}="${a.value}"`
}

function render(n: Node): string {
  const attrs = n.attrs.map((a) => ` ${attrSource(a)}`).join('')
  let body = ''
  if (n.body === 'literal') body = n.bodyValue.replace(/[^a-z ]/g, 'x')
  else if (n.body === 'translated') body = `{{ t('${n.bodyValue.replace(/[^a-z.]/g, 'k')}') }}`
  else if (n.body === 'component') body = `<I18nT keypath="${n.bodyValue.replace(/[^a-z.]/g, 'k')}" tag="span" />`
  else if (n.body === 'interpolation') body = `{{ ${n.bodyValue.replace(/[^a-zA-Z0-9]/g, 'v').replace(/^\d/, 'v')} }}`
  return `<${n.tag}${attrs}>${body}${n.children.map(render).join('')}</${n.tag}>`
}

function expected(n: Node): string[] {
  const out = n.attrs.filter((a) => a.kind === 'literal' && !ignoredText(a.value)).map((a) => a.value)
  if (n.body === 'literal') {
    const text = n.bodyValue
      .replace(/[^a-z ]/g, 'x')
      .replace(/\s+/g, ' ')
      .trim()
    if (/\p{L}/u.test(text) && !ignoredText(text)) out.push(text)
  }
  for (const child of n.children) out.push(...expected(child))
  return out
}

describe('findHardcoded properties', () => {
  it('returns exactly the literal texts of a generated template', () => {
    fc.assert(
      fc.property(fc.array(node, { minLength: 1, maxLength: 4 }), (nodes) => {
        const source = nodes.map(render).join('\n')
        const found = findHardcoded(source).map((hit) => hit.text)
        expect(found).toEqual(nodes.flatMap(expected))
      }),
      { numRuns: 200 },
    )
  })

  it('reports nothing when every element is translated or data-driven', () => {
    fc.assert(
      fc.property(
        fc.array(messageKey, { minLength: 1, maxLength: 6 }),
        fc.array(identifier, { maxLength: 4 }),
        (keys, names) => {
          const translated = keys.map((k) => `<p :title="t('${k}')">{{ t('${k}') }}</p>`)
          const data = names.map((n) => `<span>{{ ${n} }}</span>`)
          expect(findHardcoded([...translated, ...data].join('\n'))).toEqual([])
        },
      ),
      { numRuns: 100 },
    )
  })
})
