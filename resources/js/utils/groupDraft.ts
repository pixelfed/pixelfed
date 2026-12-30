import type { GroupDraftFix, GroupDraftIssue } from '@/types/groups'

export type GroupDraftKind = 'post' | 'comment'

export function toUtf16(text: string, codePoints: number): number {
  let index = 0
  let count = 0
  while (count < codePoints && index < text.length) {
    const point = text.codePointAt(index) ?? 0
    index += point > 0xffff ? 2 : 1
    count += 1
  }
  return index
}

export function applyFix(text: string, fix: GroupDraftFix): string {
  const start = toUtf16(text, fix.start)
  const end = toUtf16(text, fix.end)
  return text.slice(0, start) + fix.text + text.slice(end)
}

export function issueLabel(issue: GroupDraftIssue): string {
  if (issue.kind === 'link' || issue.kind === 'link_space') {
    const close = issue.text.indexOf(']')
    return close > 0 ? issue.text.slice(0, close + 1) : issue.text
  }
  if (issue.kind === 'image') {
    const alt = issue.text.match(/^!\[([^\]]*)\]/)?.[1]?.trim() ?? ''
    return `![${alt.length > 24 ? `${alt.slice(0, 24)}…` : alt}](…)`
  }
  return issue.text.length > 32 ? `${issue.text.slice(0, 32)}…` : issue.text
}

function markerName(marker: string | null): string {
  return marker === '`' ? 'backtick' : (marker ?? '')
}

export function issueMessage(issue: GroupDraftIssue, kind: GroupDraftKind = 'post'): string {
  switch (issue.kind) {
    case 'unpaired':
      return `has no closing ${markerName(issue.marker)}, so it shows as typed.`
    case 'fence':
      return 'starts a code block that is never closed, so everything after it shows as code.'
    case 'link':
      return 'is missing its closing ), so it won’t become a link.'
    case 'link_space':
      return 'has a space between ] and (, so it won’t become a link.'
    case 'list':
      return `needs a space after ${issue.marker ?? '-'} to be a list item.`
    case 'heading':
      return `needs a space after ${issue.marker ?? '#'} to be a heading.`
    case 'image':
      return kind === 'comment'
        ? 'won’t show. Images in text are left out, so add a photo instead.'
        : 'won’t show. Images in text are left out, so add photos instead.'
    case 'mention':
      return 'wasn’t found. It won’t link or notify anyone.'
    case 'remote_mention':
      return 'isn’t known on this server yet, so it won’t link.'
    case 'group':
      return 'isn’t a group here, so it won’t link.'
    case 'remote_group':
      return 'will be looked up after you post.'
  }
}

export function fixLabel(issue: GroupDraftIssue): string {
  switch (issue.kind) {
    case 'link':
      return 'Add )'
    case 'link_space':
      return 'Remove space'
    case 'fence':
      return 'Close it'
    default:
      return 'Add space'
  }
}

function needle(issue: GroupDraftIssue): string | null {
  switch (issue.kind) {
    case 'link': {
      const at = issue.text.indexOf('](')
      return at > 0 ? issue.text.slice(0, at + 2) : null
    }
    case 'fence':
    case 'image':
    case 'remote_group':
      return null
    default:
      return issue.text || null
  }
}

export function markIssues(html: string, issues: GroupDraftIssue[]): string {
  const needles = issues.map(needle).filter((value): value is string => !!value)
  if (!html || !needles.length || typeof DOMParser === 'undefined') {
    return html
  }
  const doc = new DOMParser().parseFromString(`<!doctype html><body>${html}</body>`, 'text/html')
  let changed = false
  for (const target of needles) {
    const walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT)
    let node = walker.nextNode() as Text | null
    while (node) {
      const at = node.data.indexOf(target)
      if (at >= 0 && !node.parentElement?.closest('code, pre, a, mark')) {
        const hit = node.splitText(at)
        hit.splitText(target.length)
        const mark = doc.createElement('mark')
        mark.setAttribute('data-issue', '')
        hit.replaceWith(mark)
        mark.appendChild(hit)
        changed = true
        break
      }
      node = walker.nextNode() as Text | null
    }
  }
  return changed ? doc.body.innerHTML : html
}
