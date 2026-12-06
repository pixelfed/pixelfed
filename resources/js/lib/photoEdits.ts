import type { IconName } from '@/utils/ionicons'

export type AdjustKey =
  | 'brightness'
  | 'contrast'
  | 'saturation'
  | 'warmth'
  | 'tint'
  | 'highlights'
  | 'shadows'
  | 'fade'
  | 'vignette'
  | 'sharpen'
  | 'grain'

export type PhotoRotation = 0 | 90 | 180 | 270
export type PhotoAspect = 'original' | 'free' | 'square' | '4:5' | '3:4' | '16:9'

export interface PhotoCrop {
  x: number
  y: number
  w: number
  h: number
}

export interface PhotoEdits {
  rotate: PhotoRotation
  flip: boolean
  straighten: number
  crop: PhotoCrop
  aspect: PhotoAspect
  filter: string | null
  strength: number
  adjust: Record<AdjustKey, number>
}

export interface Size {
  width: number
  height: number
}

export interface Adjustment {
  key: AdjustKey
  label: string
  icon: IconName
  min: number
}

export const ADJUSTMENTS: Adjustment[] = [
  { key: 'brightness', label: 'Brightness', icon: 'sunny-outline', min: -100 },
  { key: 'contrast', label: 'Contrast', icon: 'contrast-outline', min: -100 },
  { key: 'saturation', label: 'Saturation', icon: 'water-outline', min: -100 },
  { key: 'warmth', label: 'Warmth', icon: 'thermometer-outline', min: -100 },
  { key: 'tint', label: 'Tint', icon: 'color-palette-outline', min: -100 },
  { key: 'highlights', label: 'Highlights', icon: 'partly-sunny-outline', min: -100 },
  { key: 'shadows', label: 'Shadows', icon: 'moon-outline', min: -100 },
  { key: 'fade', label: 'Fade', icon: 'cloudy-outline', min: 0 },
  { key: 'vignette', label: 'Vignette', icon: 'radio-button-off-outline', min: 0 },
  { key: 'sharpen', label: 'Sharpen', icon: 'diamond-outline', min: 0 },
  { key: 'grain', label: 'Grain', icon: 'aperture-outline', min: 0 },
]

export const ASPECTS: { key: PhotoAspect; label: string; ratio: number | null }[] = [
  { key: 'original', label: 'Original', ratio: null },
  { key: 'free', label: 'Free', ratio: null },
  { key: 'square', label: 'Square', ratio: 1 },
  { key: '4:5', label: '4:5', ratio: 4 / 5 },
  { key: '3:4', label: '3:4', ratio: 3 / 4 },
  { key: '16:9', label: '16:9', ratio: 16 / 9 },
]

export const MAX_STRAIGHTEN = 45
export const MIN_CROP = 0.08
export const FULL_CROP: PhotoCrop = { x: 0, y: 0, w: 1, h: 1 }

const EPSILON = 0.0005

export function defaultAdjust(): Record<AdjustKey, number> {
  return Object.fromEntries(ADJUSTMENTS.map((item) => [item.key, 0])) as Record<AdjustKey, number>
}

export function defaultPhotoEdits(): PhotoEdits {
  return {
    rotate: 0,
    flip: false,
    straighten: 0,
    crop: { ...FULL_CROP },
    aspect: 'free',
    filter: null,
    strength: 100,
    adjust: defaultAdjust(),
  }
}

export function clonePhotoEdits(edits: PhotoEdits): PhotoEdits {
  return { ...edits, crop: { ...edits.crop }, adjust: { ...edits.adjust } }
}

export function sameEdits(a: PhotoEdits, b: PhotoEdits): boolean {
  return JSON.stringify(a) === JSON.stringify(b)
}

export function isFullCrop(crop: PhotoCrop): boolean {
  return crop.x < EPSILON && crop.y < EPSILON && crop.w > 1 - EPSILON && crop.h > 1 - EPSILON
}

export function hasGeometry(edits: PhotoEdits): boolean {
  return edits.rotate !== 0 || edits.flip || Math.abs(edits.straighten) > 0.01 || !isFullCrop(edits.crop)
}

export function hasColor(edits: PhotoEdits): boolean {
  return (!!edits.filter && edits.strength > 0) || ADJUSTMENTS.some((item) => edits.adjust[item.key] !== 0)
}

export function isPhotoEdited(edits: PhotoEdits | null | undefined): boolean {
  return !!edits && (hasGeometry(edits) || hasColor(edits))
}

export function orientedSize(source: Size, rotate: PhotoRotation): Size {
  return rotate === 90 || rotate === 270
    ? { width: source.height, height: source.width }
    : { width: source.width, height: source.height }
}

export function straightenZoom(size: Size, degrees: number): number {
  const angle = (Math.abs(degrees) * Math.PI) / 180
  const long = Math.max(size.width / size.height, size.height / size.width)
  return Math.cos(angle) + long * Math.sin(angle)
}

export function aspectRatio(aspect: PhotoAspect, source: Size, rotate: PhotoRotation): number | null {
  if (aspect === 'free') {
    return null
  }
  if (aspect === 'original') {
    const size = orientedSize(source, rotate)
    return size.width / size.height
  }
  return ASPECTS.find((item) => item.key === aspect)?.ratio ?? null
}

export function fitCrop(ratio: number | null, frame: Size): PhotoCrop {
  if (!ratio) {
    return { ...FULL_CROP }
  }
  const frameRatio = frame.width / frame.height
  if (ratio > frameRatio) {
    const h = frameRatio / ratio
    return { x: 0, y: (1 - h) / 2, w: 1, h }
  }
  const w = ratio / frameRatio
  return { x: (1 - w) / 2, y: 0, w, h: 1 }
}

export function cropPixels(edits: PhotoEdits, source: Size): Size {
  const frame = orientedSize(source, edits.rotate)
  return {
    width: Math.max(1, Math.round(edits.crop.w * frame.width)),
    height: Math.max(1, Math.round(edits.crop.h * frame.height)),
  }
}

export function clampCrop(crop: PhotoCrop): PhotoCrop {
  const w = Math.min(1, Math.max(MIN_CROP, crop.w))
  const h = Math.min(1, Math.max(MIN_CROP, crop.h))
  return {
    x: Math.min(1 - w, Math.max(0, crop.x)),
    y: Math.min(1 - h, Math.max(0, crop.y)),
    w,
    h,
  }
}

export function rotateLeft(edits: PhotoEdits): PhotoEdits {
  const { x, y, w, h } = edits.crop
  const turn = edits.flip ? 90 : 270
  return {
    ...edits,
    rotate: ((edits.rotate + turn) % 360) as PhotoRotation,
    crop: { x: y, y: 1 - (x + w), w: h, h: w },
    aspect: ['original', 'free', 'square'].includes(edits.aspect) ? edits.aspect : 'free',
  }
}

export function flipEdits(edits: PhotoEdits): PhotoEdits {
  return {
    ...edits,
    flip: !edits.flip,
    straighten: -edits.straighten,
    crop: { ...edits.crop, x: 1 - edits.crop.x - edits.crop.w },
  }
}

export type Affine = [number, number, number, number, number, number]

function multiply(a: Affine, b: Affine): Affine {
  return [
    a[0] * b[0] + a[1] * b[3],
    a[0] * b[1] + a[1] * b[4],
    a[0] * b[2] + a[1] * b[5] + a[2],
    a[3] * b[0] + a[4] * b[3],
    a[3] * b[1] + a[4] * b[4],
    a[3] * b[2] + a[4] * b[5] + a[5],
  ]
}

function unorient(rotate: PhotoRotation, flip: boolean): Affine {
  const unflip: Affine = flip ? [-1, 0, 1, 0, 1, 0] : [1, 0, 0, 0, 1, 0]
  const unrotate: Affine =
    rotate === 90
      ? [0, 1, 0, -1, 0, 1]
      : rotate === 180
        ? [-1, 0, 1, 0, -1, 1]
        : rotate === 270
          ? [0, -1, 1, 1, 0, 0]
          : [1, 0, 0, 0, 1, 0]
  return multiply(unrotate, unflip)
}

export function applyAffine(matrix: Affine, point: { x: number; y: number }): { x: number; y: number } {
  return {
    x: matrix[0] * point.x + matrix[1] * point.y + matrix[2],
    y: matrix[3] * point.x + matrix[4] * point.y + matrix[5],
  }
}

export function invertAffine(matrix: Affine): Affine | null {
  const det = matrix[0] * matrix[4] - matrix[1] * matrix[3]
  if (Math.abs(det) < 1e-12) {
    return null
  }
  const a = matrix[4] / det
  const b = -matrix[1] / det
  const d = -matrix[3] / det
  const e = matrix[0] / det
  return [a, b, -(a * matrix[2] + b * matrix[5]), d, e, -(d * matrix[2] + e * matrix[5])]
}

export function sourceTransform(edits: PhotoEdits, source: Size, full = false): Affine {
  const frame = orientedSize(source, edits.rotate)
  const crop = full ? FULL_CROP : edits.crop
  const W = frame.width
  const H = frame.height
  const angle = (edits.straighten * Math.PI) / 180
  const zoom = straightenZoom(frame, edits.straighten)
  const cos = Math.cos(-angle) / zoom
  const sin = Math.sin(-angle) / zoom
  const toFrame: Affine = [crop.w * W, 0, crop.x * W, 0, crop.h * H, crop.y * H]
  const centered: Affine = [1, 0, -W / 2, 0, 1, -H / 2]
  const turn: Affine = [cos, -sin, 0, sin, cos, 0]
  const back: Affine = [1 / W, 0, 0.5, 0, 1 / H, 0.5]
  return multiply(unorient(edits.rotate, edits.flip), multiply(back, multiply(turn, multiply(centered, toFrame))))
}

export function outputSize(edits: PhotoEdits, source: Size, maxSide: number): Size {
  const crop = cropPixels(edits, source)
  const scale = Math.min(1, maxSide / Math.max(crop.width, crop.height))
  return {
    width: Math.max(1, Math.round(crop.width * scale)),
    height: Math.max(1, Math.round(crop.height * scale)),
  }
}
