const IFD0_TAGS = [0x010f, 0x0110, 0x0131]
const EXIF_TAGS = [0x829a, 0x829d, 0x8827, 0x9003, 0x9011, 0x9201, 0x9202, 0x9204, 0x9209, 0x920a, 0xa405, 0xa434]
const EXIF_POINTER = 0x8769
const ORIENTATION = 0x0112
const TYPE_SIZES: Record<number, number> = { 1: 1, 2: 1, 3: 2, 4: 4, 5: 8, 7: 1, 9: 4, 10: 8 }
const MAX_VALUE = 256
const MAX_HEAD = 512 * 1024

interface Entry {
  tag: number
  type: number
  count: number
  bytes: Uint8Array
}

function ascii(view: DataView, at: number, length: number): string {
  let out = ''
  for (let i = 0; i < length; i++) {
    out += String.fromCharCode(view.getUint8(at + i))
  }
  return out
}

function readIfd(view: DataView, at: number, little: boolean, wanted: number[]): { entries: Entry[]; exif: number } {
  const entries: Entry[] = []
  let exif = 0
  if (at <= 0 || at + 2 > view.byteLength) {
    return { entries, exif }
  }
  const count = Math.min(view.getUint16(at, little), 512)
  for (let i = 0; i < count; i++) {
    const entry = at + 2 + i * 12
    if (entry + 12 > view.byteLength) {
      break
    }
    const tag = view.getUint16(entry, little)
    const type = view.getUint16(entry + 2, little)
    const items = view.getUint32(entry + 4, little)
    if (tag === EXIF_POINTER) {
      exif = view.getUint32(entry + 8, little)
      continue
    }
    const size = TYPE_SIZES[type]
    if (!wanted.includes(tag) || !size || items === 0 || items * size > MAX_VALUE) {
      continue
    }
    const length = items * size
    const offset = length <= 4 ? entry + 8 : view.getUint32(entry + 8, little)
    if (offset + length > view.byteLength) {
      continue
    }
    entries.push({
      tag,
      type,
      count: items,
      bytes: new Uint8Array(view.buffer, view.byteOffset + offset, length).slice(),
    })
  }
  return { entries, exif }
}

export function cameraTiff(tiff: Uint8Array): Uint8Array | null {
  if (tiff.length < 8) {
    return null
  }
  const view = new DataView(tiff.buffer, tiff.byteOffset, tiff.byteLength)
  const order = ascii(view, 0, 2)
  if (order !== 'II' && order !== 'MM') {
    return null
  }
  const little = order === 'II'
  if (view.getUint16(2, little) !== 42) {
    return null
  }
  const first = readIfd(view, view.getUint32(4, little), little, IFD0_TAGS)
  const exif = first.exif ? readIfd(view, first.exif, little, EXIF_TAGS).entries : []
  if (!first.entries.length && !exif.length) {
    return null
  }
  return writeTiff(first.entries, exif, little)
}

function writeTiff(ifd0: Entry[], exif: Entry[], little: boolean): Uint8Array {
  const short = (value: number) => {
    const bytes = new Uint8Array(2)
    new DataView(bytes.buffer).setUint16(0, value, little)
    return bytes
  }
  const first: Entry[] = [...ifd0, { tag: ORIENTATION, type: 3, count: 1, bytes: short(1) }]
  if (exif.length) {
    first.push({ tag: EXIF_POINTER, type: 4, count: 1, bytes: new Uint8Array(4) })
  }
  first.sort((a, b) => a.tag - b.tag)
  exif.sort((a, b) => a.tag - b.tag)

  const extra = (entries: Entry[]) =>
    entries.reduce((sum, e) => sum + (e.bytes.length > 4 ? e.bytes.length + (e.bytes.length % 2) : 0), 0)
  const firstAt = 8
  const firstSize = 2 + first.length * 12 + 4 + extra(first)
  const exifAt = firstAt + firstSize
  const total = exifAt + (exif.length ? 2 + exif.length * 12 + 4 + extra(exif) : 0)

  const out = new Uint8Array(total)
  const view = new DataView(out.buffer)
  out.set(little ? [0x49, 0x49] : [0x4d, 0x4d], 0)
  view.setUint16(2, 42, little)
  view.setUint32(4, firstAt, little)

  const write = (entries: Entry[], at: number) => {
    view.setUint16(at, entries.length, little)
    let data = at + 2 + entries.length * 12 + 4
    entries.forEach((entry, index) => {
      const slot = at + 2 + index * 12
      view.setUint16(slot, entry.tag, little)
      view.setUint16(slot + 2, entry.type, little)
      view.setUint32(slot + 4, entry.count, little)
      if (entry.tag === EXIF_POINTER) {
        view.setUint32(slot + 8, exifAt, little)
      } else if (entry.bytes.length <= 4) {
        out.set(entry.bytes, slot + 8)
      } else {
        view.setUint32(slot + 8, data, little)
        out.set(entry.bytes, data)
        data += entry.bytes.length + (entry.bytes.length % 2)
      }
    })
    view.setUint32(at + 2 + entries.length * 12, 0, little)
  }

  write(first, firstAt)
  if (exif.length) {
    write(exif, exifAt)
  }
  return out
}

function tiffFromJpeg(bytes: Uint8Array): Uint8Array | null {
  const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength)
  let at = 2
  while (at + 4 <= bytes.length) {
    if (bytes[at] !== 0xff) {
      return null
    }
    const marker = bytes[at + 1]
    if (marker === 0xd8 || (marker >= 0xd0 && marker <= 0xd7) || marker === 0x01 || marker === 0xff) {
      at += marker === 0xff ? 1 : 2
      continue
    }
    if (marker === 0xda || marker === 0xd9) {
      return null
    }
    const length = view.getUint16(at + 2)
    if (marker === 0xe1 && length > 8 && ascii(view, at + 4, 6) === 'Exif\0\0') {
      return bytes.subarray(at + 10, Math.min(bytes.length, at + 2 + length))
    }
    at += 2 + length
  }
  return null
}

function tiffFromPng(bytes: Uint8Array): Uint8Array | null {
  const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength)
  let at = 8
  while (at + 8 <= bytes.length) {
    const length = view.getUint32(at)
    const type = ascii(view, at + 4, 4)
    if (type === 'eXIf') {
      return bytes.subarray(at + 8, Math.min(bytes.length, at + 8 + length))
    }
    if (type === 'IEND') {
      return null
    }
    at += 12 + length
  }
  return null
}

function tiffFromWebp(bytes: Uint8Array): Uint8Array | null {
  const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength)
  let at = 12
  while (at + 8 <= bytes.length) {
    const type = ascii(view, at, 4)
    const length = view.getUint32(at + 4, true)
    if (type === 'EXIF') {
      const block = bytes.subarray(at + 8, Math.min(bytes.length, at + 8 + length))
      return block.length > 6 && ascii(new DataView(block.buffer, block.byteOffset, 6), 0, 6) === 'Exif\0\0'
        ? block.subarray(6)
        : block
    }
    at += 8 + length + (length % 2)
  }
  return null
}

export async function readCameraExif(file: Blob): Promise<Uint8Array | null> {
  try {
    const head = new Uint8Array(await file.slice(0, 16).arrayBuffer())
    const jpeg = head[0] === 0xff && head[1] === 0xd8
    const png = head[0] === 0x89 && head[1] === 0x50 && head[2] === 0x4e && head[3] === 0x47
    const webp =
      String.fromCharCode(...head.subarray(0, 4)) === 'RIFF' && String.fromCharCode(...head.subarray(8, 12)) === 'WEBP'
    if (!jpeg && !png && !webp) {
      return null
    }
    const bytes = new Uint8Array(await (jpeg ? file.slice(0, MAX_HEAD) : file).arrayBuffer())
    const tiff = jpeg ? tiffFromJpeg(bytes) : png ? tiffFromPng(bytes) : tiffFromWebp(bytes)
    return tiff ? cameraTiff(tiff) : null
  } catch {
    return null
  }
}

export async function withExif(jpeg: Blob, tiff: Uint8Array): Promise<Blob> {
  const bytes = new Uint8Array(await jpeg.arrayBuffer())
  if (bytes[0] !== 0xff || bytes[1] !== 0xd8 || tiff.length + 8 > 0xffff) {
    return jpeg
  }
  const segment = new Uint8Array(4 + 6 + tiff.length)
  segment.set([0xff, 0xe1, ((tiff.length + 8) >> 8) & 0xff, (tiff.length + 8) & 0xff], 0)
  segment.set([0x45, 0x78, 0x69, 0x66, 0, 0], 4)
  segment.set(tiff, 10)
  return new Blob([bytes.subarray(0, 2), segment, bytes.subarray(2)], { type: jpeg.type })
}

export function toBase64(bytes: Uint8Array): string {
  let out = ''
  for (let i = 0; i < bytes.length; i += 0x8000) {
    out += String.fromCharCode(...bytes.subarray(i, i + 0x8000))
  }
  return btoa(out)
}
