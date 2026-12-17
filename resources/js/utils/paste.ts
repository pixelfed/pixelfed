const EXTENSIONS: Record<string, string> = {
  'image/png': 'png',
  'image/jpeg': 'jpg',
  'image/webp': 'webp',
  'image/gif': 'gif',
  'image/avif': 'avif',
  'image/heic': 'heic',
}

let counter = 0

export function pastedImages(event: ClipboardEvent): File[] {
  const data = event.clipboardData
  if (!data) {
    return []
  }

  const types = Array.from(data.types ?? [])
  if (types.includes('text/rtf')) {
    return []
  }

  return Array.from(data.files ?? [])
    .filter((file) => file.type.startsWith('image/'))
    .map((file) => {
      if (file.name && !/^image\.\w+$/i.test(file.name)) {
        return file
      }
      counter += 1
      const name = `pasted-${Date.now()}-${counter}.${EXTENSIONS[file.type] ?? 'png'}`
      return new File([file], name, { type: file.type, lastModified: Date.now() })
    })
}

export function takePastedImages(event: ClipboardEvent): File[] {
  if (event.defaultPrevented) {
    return []
  }
  const files = pastedImages(event)
  if (files.length > 0) {
    event.preventDefault()
  }
  return files
}
