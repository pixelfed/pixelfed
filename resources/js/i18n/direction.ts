const RTL_LANGUAGES: ReadonlySet<string> = new Set(['ar', 'he', 'fa', 'ps', 'ur', 'ckb', 'ug', 'syc'])

export function getDirection(code: string): 'rtl' | 'ltr' {
  const primary = code.split(/[-_]/)[0]?.toLowerCase() ?? ''
  return RTL_LANGUAGES.has(primary) ? 'rtl' : 'ltr'
}

export function isRtl(code: string): boolean {
  return getDirection(code) === 'rtl'
}
