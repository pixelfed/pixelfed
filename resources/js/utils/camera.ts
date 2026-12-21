import type { CameraPatch } from '@/api/media'
import { i18n } from '@/i18n'
import type { Translate } from '@/i18n/translate'
import type { CameraDetails } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'

export interface CameraStat {
  key: string
  value: string
  label: string
}

export interface CameraRow {
  key: string
  icon: IconName
  label: string
  value: string
}

export interface CameraForm {
  camera: string
  lens: string
  focal_length: string
  aperture: string
  shutter: string
  iso: string
  exposure_bias: string
  flash: '' | 'on' | 'off'
  taken_at: string
  software: string
}

export const CAMERA_MAX_TEXT = 64

const TEXT_FIELDS = ['camera', 'lens', 'shutter', 'software'] as const
const NUMBER_FIELDS = ['focal_length', 'aperture', 'iso', 'exposure_bias'] as const

export function hasCamera(camera: CameraDetails | null | undefined): camera is CameraDetails {
  return !!camera && Object.keys(camera).length > 0
}

function trim(value: number): string {
  return String(Math.round(value * 10) / 10)
}

export function formatAperture(value?: number): string {
  return value ? `ƒ/${trim(value)}` : ''
}

export function formatShutter(value?: string): string {
  return value ? `${value}s` : ''
}

export function formatBias(value?: number): string {
  if (value === undefined || value === null) {
    return ''
  }
  return value > 0 ? `+${trim(value)}` : trim(value)
}

export function formatFocal(camera: CameraDetails, t: Translate = i18n.global.t): string {
  if (!camera.focal_length) {
    return ''
  }
  const focal = trim(camera.focal_length)
  const equiv = camera.focal_length_35mm
  return equiv && equiv !== Math.round(camera.focal_length)
    ? t('webui.camera.focal_with_equivalent', { focal, equiv })
    : `${focal} mm`
}

export function formatTaken(value?: string): string {
  const match = value?.match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/)
  if (!match) {
    return ''
  }
  const [, year, month, day, hour, minute] = match.map(Number)
  const date = new Date(Date.UTC(year, month - 1, day, hour, minute))
  return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short', timeZone: 'UTC' }).format(date)
}

export function cameraTitle(camera: CameraDetails, t: Translate = i18n.global.t): string {
  return camera.camera ?? camera.lens ?? t('webui.camera.details_title')
}

export function cameraSubtitle(camera: CameraDetails): string {
  return camera.camera ? (camera.lens ?? '') : ''
}

export function cameraShort(camera: CameraDetails): string {
  return [camera.focal_length ? `${trim(camera.focal_length)}mm` : '', formatAperture(camera.aperture)]
    .filter(Boolean)
    .join(' ')
}

export function cameraLine(camera: CameraDetails): string[] {
  return [
    camera.focal_length ? `${trim(camera.focal_length)}mm` : '',
    formatAperture(camera.aperture),
    formatShutter(camera.shutter),
    camera.iso ? `ISO ${camera.iso}` : '',
  ].filter(Boolean)
}

export function cameraStats(camera: CameraDetails, t: Translate = i18n.global.t): CameraStat[] {
  const stats: CameraStat[] = []
  if (camera.aperture) {
    stats.push({ key: 'aperture', value: formatAperture(camera.aperture), label: t('webui.camera.aperture') })
  }
  if (camera.shutter) {
    stats.push({
      key: 'shutter',
      value: camera.shutter.includes('/') ? camera.shutter : formatShutter(camera.shutter),
      label: t('webui.camera.shutter'),
    })
  }
  if (camera.iso) {
    stats.push({ key: 'iso', value: String(camera.iso), label: 'ISO' })
  }
  if (camera.exposure_bias !== undefined && camera.exposure_bias !== null) {
    stats.push({ key: 'bias', value: formatBias(camera.exposure_bias), label: 'EV' })
  }
  return stats
}

export function cameraRows(camera: CameraDetails, t: Translate = i18n.global.t): CameraRow[] {
  const rows: CameraRow[] = []
  const focal = formatFocal(camera, t)
  if (focal) {
    rows.push({ key: 'focal', icon: 'scan-outline', label: t('webui.camera.focal_length'), value: focal })
  }
  if (camera.flash !== undefined && camera.flash !== null) {
    rows.push({
      key: 'flash',
      icon: camera.flash ? 'flash-outline' : 'flash-off-outline',
      label: t('webui.camera.flash'),
      value: camera.flash ? t('webui.common.on') : t('webui.common.off'),
    })
  }
  const taken = formatTaken(camera.taken_at)
  if (taken) {
    rows.push({ key: 'taken', icon: 'calendar-outline', label: t('webui.camera.taken'), value: taken })
  }
  if (camera.software) {
    rows.push({ key: 'software', icon: 'create-outline', label: t('webui.camera.edited_with'), value: camera.software })
  }
  return rows
}

export function toCameraForm(camera: CameraDetails | null | undefined): CameraForm {
  const value = (input: number | undefined) => (input === undefined || input === null ? '' : trim(input))
  return {
    camera: camera?.camera ?? '',
    lens: camera?.lens ?? '',
    focal_length: value(camera?.focal_length),
    aperture: value(camera?.aperture),
    shutter: camera?.shutter ?? '',
    iso: camera?.iso ? String(camera.iso) : '',
    exposure_bias: value(camera?.exposure_bias),
    flash: camera?.flash === undefined || camera?.flash === null ? '' : camera.flash ? 'on' : 'off',
    taken_at: camera?.taken_at?.slice(0, 16) ?? '',
    software: camera?.software ?? '',
  }
}

export function cameraPatch(form: CameraForm, initial: CameraForm): CameraPatch {
  const patch: Record<string, unknown> = {}

  for (const key of TEXT_FIELDS) {
    if (form[key].trim() !== initial[key].trim()) {
      patch[key] = form[key].trim() || null
    }
  }

  for (const key of NUMBER_FIELDS) {
    const raw = form[key].trim().replace(',', '.')
    if (raw !== initial[key].trim().replace(',', '.')) {
      const number = Number(raw)
      patch[key] = raw === '' ? null : Number.isFinite(number) ? number : raw
    }
  }

  if (form.flash !== initial.flash) {
    patch.flash = form.flash === '' ? null : form.flash === 'on'
  }

  if (form.taken_at !== initial.taken_at) {
    patch.taken_at = form.taken_at || null
  }

  return patch as CameraPatch
}
