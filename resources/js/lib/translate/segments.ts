const BLOCKS = new Set(['P', 'LI', 'BLOCKQUOTE', 'UL', 'OL', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'DIV'])
const VERBATIM = new Set(['PRE', 'CODE'])
const TEXT_TOKENS = /https?:\/\/\S+|(?<![\w@])@[\w.-]+(?:@[\w.-]+)?|(?<![\w#])#[\p{L}\p{N}_]+|:[a-z0-9_]+:/giu

interface Keep<T> {
  token: string
  value: T
}

interface Leaf {
  el: Element
  text: string
  keep: Keep<Node>[]
}

export interface Prepared<T> {
  texts: string[]
  apply: (translated: string[]) => T
}

function hasLetters(s: string): boolean {
  return /\p{L}/u.test(s)
}

function collect(el: Element, leaf: Leaf): void {
  for (const node of Array.from(el.childNodes)) {
    if (node.nodeType === Node.TEXT_NODE) {
      leaf.text += node.textContent ?? ''
    } else if (node.nodeType === Node.ELEMENT_NODE) {
      const child = node as Element
      if (child.tagName === 'BR') {
        leaf.text += '\n'
      } else if (child.tagName === 'A' || child.tagName === 'IMG' || VERBATIM.has(child.tagName)) {
        const token = (child.tagName === 'IMG' ? child.getAttribute('alt') : child.textContent)?.trim() ?? ''
        leaf.keep.push({ token, value: child })
        leaf.text += token
      } else {
        collect(child, leaf)
      }
    }
  }
}

function leavesOf(root: Element): Leaf[] {
  const out: Leaf[] = []
  const visit = (el: Element) => {
    if (VERBATIM.has(el.tagName)) {
      return
    }
    const blocks = Array.from(el.children).filter((child) => BLOCKS.has(child.tagName))
    if (blocks.length) {
      blocks.forEach(visit)
      return
    }
    const leaf: Leaf = { el, text: '', keep: [] }
    collect(el, leaf)
    out.push(leaf)
  }
  visit(root)
  return out
}

function place<T>(keep: Keep<T>[], translated: string): { parts: (string | T)[]; missing: T[] } {
  const hits: { at: number; end: number; value: T }[] = []
  const taken: [number, number][] = []
  const missing: T[] = []
  for (const k of [...keep].toSorted((a, b) => b.token.length - a.token.length)) {
    let at = -1
    if (k.token) {
      let from = 0
      for (;;) {
        const i = translated.indexOf(k.token, from)
        if (i < 0) {
          break
        }
        if (!taken.some(([s, e]) => i < e && i + k.token.length > s)) {
          at = i
          break
        }
        from = i + 1
      }
    }
    if (at < 0) {
      missing.push(k.value)
    } else {
      hits.push({ at, end: at + k.token.length, value: k.value })
      taken.push([at, at + k.token.length])
    }
  }
  hits.sort((a, b) => a.at - b.at)
  const parts: (string | T)[] = []
  let cursor = 0
  for (const hit of hits) {
    parts.push(translated.slice(cursor, hit.at), hit.value)
    cursor = hit.end
  }
  parts.push(translated.slice(cursor))
  return { parts, missing }
}

function rebuild(leaf: Leaf, translated: string): void {
  const doc = leaf.el.ownerDocument
  const frag = doc.createDocumentFragment()
  const addText = (s: string) => {
    s.split('\n').forEach((line, i) => {
      if (i > 0) {
        frag.appendChild(doc.createElement('br'))
      }
      if (line) {
        frag.appendChild(doc.createTextNode(line))
      }
    })
  }
  const { parts, missing } = place(leaf.keep, translated)
  for (const part of parts) {
    if (typeof part === 'string') {
      addText(part)
    } else {
      frag.appendChild(part.cloneNode(true))
    }
  }
  for (const node of missing) {
    frag.appendChild(doc.createTextNode(' '))
    frag.appendChild(node.cloneNode(true))
  }
  leaf.el.replaceChildren(frag)
}

export function prepareHtml(html: string): Prepared<string> {
  const doc = new DOMParser().parseFromString(`<div>${html}</div>`, 'text/html')
  const root = doc.body.firstElementChild ?? doc.body
  const leaves = leavesOf(root)
  const texts = leaves.map((leaf) => (hasLetters(leaf.text.replace(/\s+/g, ' ')) ? leaf.text : ''))
  return {
    texts,
    apply(translated) {
      leaves.forEach((leaf, i) => {
        if (texts[i]) {
          rebuild(leaf, translated[i] ?? texts[i])
        }
      })
      return root.innerHTML
    },
  }
}

export function prepareText(text: string): Prepared<string> {
  const lines = text.split('\n')
  const keeps = lines.map((line) =>
    Array.from(line.matchAll(TEXT_TOKENS), (match) => ({ token: match[0], value: match[0] })),
  )
  const texts = lines.map((line) => (hasLetters(line) ? line : ''))
  return {
    texts,
    apply(translated) {
      return lines
        .map((line, i) => {
          if (!texts[i]) {
            return line
          }
          const { parts, missing } = place(keeps[i], translated[i] ?? line)
          return [parts.join(''), ...missing].join(' ').trimEnd()
        })
        .join('\n')
    },
  }
}

export function plainText(html: string): string {
  const doc = new DOMParser().parseFromString(`<div>${html}</div>`, 'text/html')
  doc.querySelectorAll('br').forEach((br) => br.replaceWith('\n'))
  doc.querySelectorAll('p').forEach((p) => p.append('\n'))
  return (doc.body.textContent ?? '').trim()
}
