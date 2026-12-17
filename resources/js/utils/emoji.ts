export function emojiBytes(bytes: number | null | undefined): string {
  const value = Math.max(0, bytes ?? 0)
  if (value >= 1_000_000) {
    return `${Number((value / 1_000_000).toFixed(1))} MB`
  }
  return `${Math.max(1, Math.round(value / 1000))} KB`
}
