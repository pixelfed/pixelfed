import { parse } from 'vue/compiler-sfc'
import { ignoredText } from './hardcodedIgnore'

export interface Hardcoded {
  line: number
  text: string
}

const ATTRIBUTES = new Set(['placeholder', 'title', 'alt', 'aria-label', 'label'])
const SKIPPED_TAGS = new Set(['script', 'style', 'code', 'pre', 'svg'])

const ELEMENT = 1
const TEXT = 2
const ATTRIBUTE = 6

interface AstNode {
  type: number
  tag?: string
  content?: unknown
  name?: string
  value?: { content: string; loc: { start: { line: number } } }
  props?: AstNode[]
  children?: AstNode[]
  loc: { start: { line: number } }
}

function isUserText(text: string): boolean {
  return /\p{L}/u.test(text) && !ignoredText(text)
}

function walk(node: AstNode, found: Hardcoded[]): void {
  if (node.type === ELEMENT) {
    if (node.tag && SKIPPED_TAGS.has(node.tag)) return
    for (const prop of node.props ?? []) {
      if (prop.type !== ATTRIBUTE || !prop.name || !ATTRIBUTES.has(prop.name) || !prop.value) continue
      const text = prop.value.content.trim()
      if (isUserText(text)) found.push({ line: prop.loc.start.line, text })
    }
  }
  for (const child of node.children ?? []) {
    if (child.type === TEXT && typeof child.content === 'string') {
      const text = child.content.replace(/\s+/g, ' ').trim()
      if (isUserText(text)) found.push({ line: child.loc.start.line, text })
    } else if (child.type === ELEMENT) {
      walk(child, found)
    }
  }
}

/**
 * Finds user-facing literals in a component's template: text nodes and the
 * placeholder, title, alt, aria-label and label attributes. Accepts a full
 * single-file component or a bare template fragment.
 */
export function findHardcoded(source: string): Hardcoded[] {
  const hasTemplate = /<template[\s>]/.test(source)
  const { descriptor } = parse(hasTemplate ? source : `<template>${source}</template>`)
  const ast = descriptor.template?.ast as unknown as AstNode | undefined
  if (!ast) return []
  const found: Hardcoded[] = []
  walk(ast, found)
  return found
}
