export type EmojiField = HTMLInputElement | HTMLTextAreaElement

export function insertEmoji(field: EmojiField, text: string, focus = true): boolean {
  const start = field.selectionStart ?? field.value.length
  const end = field.selectionEnd ?? start
  const before = field.value.slice(0, start)
  const after = field.value.slice(end)
  let value = text
  if (text.startsWith(':')) {
    if (before && !/\s$/u.test(before)) {
      value = ` ${value}`
    }
    if (!after || !/^\s/u.test(after)) {
      value = `${value} `
    }
  }
  if (field.maxLength > 0 && field.value.length - (end - start) + value.length > field.maxLength) {
    return false
  }
  if (focus) {
    field.focus({ preventScroll: true })
  }
  field.setRangeText(value, start, end, 'end')
  field.dispatchEvent(new Event('input', { bubbles: true }))
  return true
}
