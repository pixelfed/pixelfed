import { i18n } from '@/i18n'
import type { Translate } from '@/i18n/translate'
export type MarkdownFormat = 'bold' | 'italic' | 'list' | 'quote' | 'code' | 'link'

export interface FormatResult {
  value: string
  start: number
  end: number
}

export interface MarkdownHelpRow {
  source: string
  result: string
  mark?: 'strong' | 'em' | 'code'
}

export function markdownHelp(t: Translate = i18n.global.t): MarkdownHelpRow[] {
  return [
    { source: '**bold**', result: t('webui.groups.markdown.help_bold'), mark: 'strong' },
    { source: '_italics_', result: t('webui.groups.markdown.help_italics'), mark: 'em' },
    { source: '~~strike~~', result: t('webui.groups.markdown.help_strike') },
    { source: '- item', result: t('webui.groups.markdown.help_list') },
    { source: '1. item', result: t('webui.groups.markdown.help_numbered') },
    { source: '> quote', result: t('webui.groups.markdown.help_quote') },
    { source: '`code`', result: t('webui.groups.markdown.help_code'), mark: 'code' },
    { source: '```', result: t('webui.groups.markdown.help_fence') },
    { source: '[text](https://…)', result: t('webui.groups.markdown.help_link') },
    { source: '## Heading', result: t('webui.groups.markdown.help_heading') },
  ]
}
function wrap(value: string, start: number, end: number, marker: string, placeholder: string): FormatResult {
  const before = value.slice(0, start)
  const selected = value.slice(start, end)
  const after = value.slice(end)

  if (before.endsWith(marker) && after.startsWith(marker)) {
    return {
      value: before.slice(0, -marker.length) + selected + after.slice(marker.length),
      start: start - marker.length,
      end: end - marker.length,
    }
  }

  if (selected.length > marker.length * 2 && selected.startsWith(marker) && selected.endsWith(marker)) {
    const inner = selected.slice(marker.length, -marker.length)
    return { value: before + inner + after, start, end: start + inner.length }
  }

  const leading = selected.match(/^\s*/)?.[0] ?? ''
  const trailing = selected.slice(leading.length).match(/\s*$/)?.[0] ?? ''
  const core = selected.slice(leading.length, selected.length - trailing.length) || placeholder
  const open = before + leading + marker
  return {
    value: open + core + marker + trailing + after,
    start: open.length,
    end: open.length + core.length,
  }
}

function prefixLines(value: string, start: number, end: number, prefix: string): FormatResult {
  const lineStart = value.lastIndexOf('\n', start - 1) + 1
  const tail = end > start && value[end - 1] === '\n' ? end - 1 : end
  const nextBreak = value.indexOf('\n', tail)
  const lineEnd = nextBreak === -1 ? value.length : nextBreak
  const lines = value.slice(lineStart, lineEnd).split('\n')
  const marked = lines.every((line) => line.startsWith(prefix) || line.trim() === '')
  const block = lines
    .map((line) => {
      if (marked) {
        return line.startsWith(prefix) ? line.slice(prefix.length) : line
      }
      return line.trim() === '' && lines.length > 1 ? line : prefix + line
    })
    .join('\n')
  const head = value.slice(0, lineStart)
  return {
    value: head + block + value.slice(lineEnd),
    start: start === end ? head.length + block.length : head.length,
    end: head.length + block.length,
  }
}

function code(value: string, start: number, end: number, t: Translate): FormatResult {
  const selected = value.slice(start, end)
  if (!selected.includes('\n')) {
    return wrap(value, start, end, '`', t('webui.groups.markdown.placeholder_code'))
  }
  const before = value.slice(0, start)
  const after = value.slice(end)
  const open = `${before}${before === '' || before.endsWith('\n') ? '' : '\n'}\`\`\`\n`
  const body = selected.replace(/\n$/, '')
  return {
    value: `${open}${body}\n\`\`\`${after.startsWith('\n') || after === '' ? '' : '\n'}${after}`,
    start: open.length,
    end: open.length + body.length,
  }
}

function link(value: string, start: number, end: number, t: Translate): FormatResult {
  const placeholder = t('webui.groups.markdown.placeholder_link')
  const before = value.slice(0, start)
  const selected = value.slice(start, end).trim()
  const after = value.slice(end)

  if (/^https?:\/\/\S+$/i.test(selected)) {
    const open = `${before}[`
    return {
      value: `${open}${placeholder}](${selected})${after}`,
      start: open.length,
      end: open.length + placeholder.length,
    }
  }

  const label = selected || placeholder
  const open = `${before}[${label}](`
  return {
    value: `${open}https://)${after}`,
    start: open.length,
    end: open.length + 'https://'.length,
  }
}

export function applyFormat(
  kind: MarkdownFormat,
  value: string,
  start: number,
  end: number,
  t: Translate = i18n.global.t,
): FormatResult {
  const from = Math.max(0, Math.min(start, end, value.length))
  const to = Math.max(from, Math.min(Math.max(start, end), value.length))

  if (kind === 'bold' || kind === 'italic') {
    return kind === 'bold'
      ? wrap(value, from, to, '**', t('webui.groups.markdown.placeholder_bold'))
      : wrap(value, from, to, '_', t('webui.groups.markdown.placeholder_italic'))
  }
  if (kind === 'list') {
    return prefixLines(value, from, to, '- ')
  }
  if (kind === 'quote') {
    return prefixLines(value, from, to, '> ')
  }
  if (kind === 'code') {
    return code(value, from, to, t)
  }
  return link(value, from, to, t)
}
