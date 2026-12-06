export const GROUP_HANDLE_PATTERN = /^[a-z0-9_]{3,30}$/

export function handleFromName(name: string): string {
  const base = name
    .normalize('NFKD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_+|_+$/g, '')
    .slice(0, 26)
    .replace(/_+$/g, '')

  if (base.length >= 3) {
    return base
  }

  return base ? `${base}_group` : ''
}

export function handleProblem(handle: string): string {
  if (!handle) {
    return ''
  }
  return GROUP_HANDLE_PATTERN.test(handle) ? '' : 'Use 3 to 30 lowercase letters, numbers or underscores.'
}
