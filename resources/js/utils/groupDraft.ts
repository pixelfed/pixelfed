import { i18n } from '@/i18n'
import type { Translate } from '@/i18n/translate'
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

function markerName(marker: string | null, t: Translate): string {
  return marker === '`' ? t('webui.groups.group_draft.marker_backtick') : (marker ?? '')
}

export function issueMessage(
  issue: GroupDraftIssue,
  kind: GroupDraftKind = 'post',
  t: Translate = i18n.global.t,
): string {
  switch (issue.kind) {
    case 'unpaired':
      return t('webui.groups.group_draft.unpaired', { marker: markerName(issue.marker, t) })
    case 'fence':
      return t('webui.groups.group_draft.fence')
    case 'link':
      return t('webui.groups.group_draft.link')
    case 'link_space':
      return t('webui.groups.group_draft.link_space')
    case 'list':
      return t('webui.groups.group_draft.list', { marker: issue.marker ?? '-' })
    case 'heading':
      return t('webui.groups.group_draft.heading', { marker: issue.marker ?? '#' })
    case 'image':
      return kind === 'comment' ? t('webui.groups.group_draft.image_comment') : t('webui.groups.group_draft.image_post')
    case 'mention':
      return t('webui.groups.group_draft.mention')
    case 'remote_mention':
      return t('webui.groups.group_draft.remote_mention')
    case 'group':
      return t('webui.groups.group_draft.group')
    case 'remote_group':
      return t('webui.groups.group_draft.remote_group')
  }
}

export function fixLabel(issue: GroupDraftIssue, t: Translate = i18n.global.t): string {
  switch (issue.kind) {
    case 'link':
      return t('webui.groups.group_draft.fix_link')
    case 'link_space':
      return t('webui.groups.group_draft.fix_link_space')
    case 'fence':
      return t('webui.groups.group_draft.fix_fence')
    default:
      return t('webui.groups.group_draft.fix_space')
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
