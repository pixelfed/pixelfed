export function resolveLocale(input: string | null | undefined, supported: readonly string[]): string | null {
  if (!input) return null
  const wanted = input.trim().replace(/_/g, '-').toLowerCase()
  if (!wanted) return null

  const exact = supported.find((code) => code.toLowerCase() === wanted)
  if (exact) return exact

  const primary = wanted.split('-')[0]
  return supported.find((code) => code.toLowerCase().split('-')[0] === primary) ?? null
}
