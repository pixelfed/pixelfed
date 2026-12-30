import { describe, expect, it } from 'vitest'
import {
  applyAffine,
  aspectRatio,
  clampCrop,
  clonePhotoEdits,
  cropPixels,
  defaultPhotoEdits,
  fitCrop,
  flipEdits,
  invertAffine,
  isFullCrop,
  isPhotoEdited,
  MIN_CROP,
  orientedSize,
  outputSize,
  rotateLeft,
  sameEdits,
  sourceTransform,
  straightenZoom,
} from '@/lib/photoEdits'

const source = { width: 4000, height: 3000 }

describe('edit state', () => {
  it('treats the defaults as unedited', () => {
    expect(isPhotoEdited(defaultPhotoEdits())).toBe(false)
    expect(isPhotoEdited(null)).toBe(false)
  })

  it('detects geometry, crop and color changes', () => {
    expect(isPhotoEdited({ ...defaultPhotoEdits(), flip: true })).toBe(true)
    expect(isPhotoEdited({ ...defaultPhotoEdits(), rotate: 90 })).toBe(true)
    expect(isPhotoEdited({ ...defaultPhotoEdits(), crop: { x: 0.1, y: 0, w: 0.9, h: 1 } })).toBe(true)
    const adjusted = defaultPhotoEdits()
    adjusted.adjust.contrast = 10
    expect(isPhotoEdited(adjusted)).toBe(true)
  })

  it('ignores a filter whose strength is zero', () => {
    expect(isPhotoEdited({ ...defaultPhotoEdits(), filter: 'mono', strength: 0 })).toBe(false)
    expect(isPhotoEdited({ ...defaultPhotoEdits(), filter: 'mono', strength: 50 })).toBe(true)
  })

  it('clones deeply enough that edits to the copy do not leak', () => {
    const original = defaultPhotoEdits()
    const copy = clonePhotoEdits(original)
    copy.crop.x = 0.5
    copy.adjust.fade = 20
    expect(original.crop.x).toBe(0)
    expect(original.adjust.fade).toBe(0)
    expect(sameEdits(original, copy)).toBe(false)
    expect(sameEdits(original, clonePhotoEdits(original))).toBe(true)
  })

  it('tolerates float noise when checking for a full crop', () => {
    expect(isFullCrop({ x: 0.0001, y: 0, w: 0.9999, h: 1 })).toBe(true)
    expect(isFullCrop({ x: 0.01, y: 0, w: 1, h: 1 })).toBe(false)
  })
})

describe('sizes and ratios', () => {
  it('swaps width and height for quarter turns', () => {
    expect(orientedSize(source, 0)).toEqual(source)
    expect(orientedSize(source, 180)).toEqual(source)
    expect(orientedSize(source, 90)).toEqual({ width: 3000, height: 4000 })
    expect(orientedSize(source, 270)).toEqual({ width: 3000, height: 4000 })
  })

  it('resolves aspect ratios', () => {
    expect(aspectRatio('free', source, 0)).toBeNull()
    expect(aspectRatio('square', source, 0)).toBe(1)
    expect(aspectRatio('4:5', source, 0)).toBeCloseTo(0.8)
    expect(aspectRatio('original', source, 0)).toBeCloseTo(4 / 3)
    expect(aspectRatio('original', source, 90)).toBeCloseTo(3 / 4)
  })

  it('fits a centered crop for a ratio inside the frame', () => {
    expect(fitCrop(null, source)).toEqual({ x: 0, y: 0, w: 1, h: 1 })
    expect(fitCrop(1, source)).toEqual({ x: 0.125, y: 0, w: 0.75, h: 1 })
    const wide = fitCrop(16 / 9, source)
    expect(wide.x).toBe(0)
    expect(wide.w).toBe(1)
    expect(wide.h).toBeCloseTo(4 / 3 / (16 / 9))
    expect(wide.y).toBeCloseTo((1 - wide.h) / 2)
  })

  it('computes crop and output pixel sizes', () => {
    const edits = { ...defaultPhotoEdits(), crop: { x: 0, y: 0, w: 0.5, h: 0.5 } }
    expect(cropPixels(edits, source)).toEqual({ width: 2000, height: 1500 })
    expect(outputSize(edits, source, 1000)).toEqual({ width: 1000, height: 750 })
    expect(outputSize(edits, source, 5000)).toEqual({ width: 2000, height: 1500 })
  })

  it('never lets the crop shrink to zero pixels', () => {
    const edits = { ...defaultPhotoEdits(), crop: { x: 0, y: 0, w: 0, h: 0 } }
    expect(cropPixels(edits, { width: 10, height: 10 })).toEqual({ width: 1, height: 1 })
  })
})

describe('clampCrop', () => {
  it('enforces the minimum size and keeps the box inside the frame', () => {
    expect(clampCrop({ x: -1, y: 2, w: 0.01, h: 5 })).toEqual({ x: 0, y: 0, w: MIN_CROP, h: 1 })
    expect(clampCrop({ x: 0.9, y: 0.9, w: 0.5, h: 0.5 })).toEqual({ x: 0.5, y: 0.5, w: 0.5, h: 0.5 })
  })
})

describe('rotate and flip', () => {
  it('four left turns return to the start', () => {
    let edits = { ...defaultPhotoEdits(), crop: { x: 0.1, y: 0.2, w: 0.5, h: 0.4 } }
    const start = clonePhotoEdits(edits)
    for (let i = 0; i < 4; i++) {
      edits = rotateLeft(edits)
    }
    expect(edits.rotate).toBe(0)
    expect(edits.crop.x).toBeCloseTo(start.crop.x)
    expect(edits.crop.y).toBeCloseTo(start.crop.y)
    expect(edits.crop.w).toBeCloseTo(start.crop.w)
    expect(edits.crop.h).toBeCloseTo(start.crop.h)
  })

  it('turns left by 270 degrees, or 90 when mirrored', () => {
    expect(rotateLeft(defaultPhotoEdits()).rotate).toBe(270)
    expect(rotateLeft({ ...defaultPhotoEdits(), flip: true }).rotate).toBe(90)
  })

  it('drops fixed ratios that no longer fit after a turn', () => {
    expect(rotateLeft({ ...defaultPhotoEdits(), aspect: '4:5' }).aspect).toBe('free')
    expect(rotateLeft({ ...defaultPhotoEdits(), aspect: 'square' }).aspect).toBe('square')
  })

  it('flips the crop horizontally and negates straighten', () => {
    const flipped = flipEdits({ ...defaultPhotoEdits(), straighten: 10, crop: { x: 0.1, y: 0, w: 0.5, h: 1 } })
    expect(flipped.flip).toBe(true)
    expect(flipped.straighten).toBe(-10)
    expect(flipped.crop.x).toBeCloseTo(0.4)
  })
})

describe('transforms', () => {
  it('zooms in only when straightened', () => {
    expect(straightenZoom(source, 0)).toBeCloseTo(1)
    expect(straightenZoom(source, 5)).toBeGreaterThan(1)
    expect(straightenZoom(source, -5)).toBeCloseTo(straightenZoom(source, 5))
  })

  it('maps the output corners to the source for an untouched photo', () => {
    const matrix = sourceTransform(defaultPhotoEdits(), source)
    const start = applyAffine(matrix, { x: 0, y: 0 })
    const end = applyAffine(matrix, { x: 1, y: 1 })
    expect(start.x).toBeCloseTo(0)
    expect(start.y).toBeCloseTo(0)
    expect(end.x).toBeCloseTo(1)
    expect(end.y).toBeCloseTo(1)
  })

  it('maps through a crop into the cropped region of the source', () => {
    const edits = { ...defaultPhotoEdits(), crop: { x: 0.25, y: 0.25, w: 0.5, h: 0.5 } }
    const matrix = sourceTransform(edits, source)
    const start = applyAffine(matrix, { x: 0, y: 0 })
    expect(start.x).toBeCloseTo(0.25)
    expect(start.y).toBeCloseTo(0.25)
  })

  it('inverts an affine matrix and rejects singular ones', () => {
    const edits = { ...defaultPhotoEdits(), rotate: 90 as const, flip: true, straighten: 7 }
    const matrix = sourceTransform(edits, source)
    const inverse = invertAffine(matrix)
    expect(inverse).not.toBeNull()
    const point = { x: 0.3, y: 0.7 }
    const back = applyAffine(inverse!, applyAffine(matrix, point))
    expect(back.x).toBeCloseTo(point.x)
    expect(back.y).toBeCloseTo(point.y)
    expect(invertAffine([0, 0, 0, 0, 0, 0])).toBeNull()
  })
})
