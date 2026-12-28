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

export const MARKDOWN_HELP: MarkdownHelpRow[] = [
  { source: '**bold**', result: 'bold', mark: 'strong' },
  { source: '_italics_', result: 'italics', mark: 'em' },
  { source: '~~strike~~', result: 'Strikethrough' },
  { source: '- item', result: 'List' },
  { source: '1. item', result: 'Numbered list' },
  { source: '> quote', result: 'Quote' },
  { source: '`code`', result: 'code', mark: 'code' },
  { source: '```', result: 'Code block, on its own lines' },
  { source: '[text](https://…)', result: 'Link' },
  { source: '## Heading', result: 'Heading' },
]

const WRAPS: Record<'bold' | 'italic', [string, string]> = {
  bold: ['**', 'bold text'],
  italic: ['_', 'italic text'],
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
  const marked =
    lines.some((line) => line.trim() !== '') && lines.every((line) => line.startsWith(prefix) || line.trim() === '')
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

function code(value: string, start: number, end: number): FormatResult {
  const selected = value.slice(start, end)
  if (!selected.includes('\n')) {
    return wrap(value, start, end, '`', 'code')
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

function link(value: string, start: number, end: number): FormatResult {
  const before = value.slice(0, start)
  const selected = value.slice(start, end).trim()
  const after = value.slice(end)

  if (/^https?:\/\/\S+$/i.test(selected)) {
    const open = `${before}[`
    return {
      value: `${open}link text](${selected})${after}`,
      start: open.length,
      end: open.length + 'link text'.length,
    }
  }

  const label = selected || 'link text'
  const open = `${before}[${label}](`
  return {
    value: `${open}https://)${after}`,
    start: open.length,
    end: open.length + 'https://'.length,
  }
}

export function applyFormat(kind: MarkdownFormat, value: string, start: number, end: number): FormatResult {
  const from = Math.max(0, Math.min(start, end, value.length))
  const to = Math.max(from, Math.min(Math.max(start, end), value.length))

  if (kind === 'bold' || kind === 'italic') {
    const [marker, placeholder] = WRAPS[kind]
    return wrap(value, from, to, marker, placeholder)
  }
  if (kind === 'list') {
    return prefixLines(value, from, to, '- ')
  }
  if (kind === 'quote') {
    return prefixLines(value, from, to, '> ')
  }
  if (kind === 'code') {
    return code(value, from, to)
  }
  return link(value, from, to)
}
