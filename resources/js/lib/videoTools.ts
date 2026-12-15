export type VideoAspect = 'original' | 'square' | 'portrait' | 'landscape'
export type VideoQuality = 'smaller' | 'balanced' | 'original'
export type VideoRotation = 0 | 90 | 180 | 270

export interface VideoInfo {
  duration: number
  width: number
  height: number
  bitrate: number
  hasAudio: boolean
  bytes: number
  codec: string | null
  compatible: boolean
}

export interface VideoEdits {
  start: number
  end: number
  aspect: VideoAspect
  rotate: VideoRotation
  mute: boolean
  quality: VideoQuality
}

export interface VideoCrop {
  left: number
  top: number
  width: number
  height: number
}

export interface VideoPlan {
  quality: VideoQuality
  width: number
  height: number
  crop: VideoCrop | null
  bitrate: number
  audioBitrate: number
  bytes: number
  minBytes: number
  fits: boolean
  maxDuration: number
}

export class VideoTooLargeError extends Error {}

export const CONVERTIBLE_VIDEO_TYPES = ['video/mp4', 'video/quicktime', 'video/webm', 'video/x-matroska', 'video/x-m4v']

export const ASPECT_RATIOS: Record<Exclude<VideoAspect, 'original'>, number> = {
  square: 1,
  portrait: 4 / 5,
  landscape: 16 / 9,
}

const AUDIO_BITRATE = 128_000
const HEADROOM = 0.92
const MAX_BITRATE = 20_000_000
const MIN_BITRATE = 300_000
const SHORT_SIDE: Record<VideoQuality, number | null> = { smaller: 720, balanced: 1080, original: null }
const PLAYABLE_AVC_PROFILES = [66, 77, 88, 100]
const PLAYABLE_AUDIO = ['aac', 'mp3', 'opus']

let encoderCheck: Promise<boolean> | null = null

function load() {
  return import('mediabunny')
}

export function canUseWebCodecs(): boolean {
  return typeof window !== 'undefined' && 'VideoEncoder' in window && 'VideoDecoder' in window
}

export function uploadableTypes(mimeTypes: string[]): string[] {
  if (!mimeTypes.includes('video/mp4') || !canUseWebCodecs()) {
    return mimeTypes
  }
  return [...new Set([...mimeTypes, ...CONVERTIBLE_VIDEO_TYPES])]
}

export function canOptimizeVideo(): Promise<boolean> {
  if (!canUseWebCodecs()) {
    return Promise.resolve(false)
  }
  encoderCheck ??= load()
    .then((mb) => mb.getFirstEncodableVideoCodec(['avc'], { width: 1280, height: 720 }))
    .then((codec) => codec !== null)
    .catch(() => false)
  return encoderCheck
}

export function playsEverywhere(codec: string | null, parameters: string | null, audioCodec: string | null): boolean {
  if (codec !== 'avc') {
    return false
  }
  const profile = parameters?.match(/^avc[13]\.([0-9a-f]{2})/i)
  if (profile && !PLAYABLE_AVC_PROFILES.includes(parseInt(profile[1], 16))) {
    return false
  }
  return audioCodec === null || PLAYABLE_AUDIO.includes(audioCodec)
}

export async function inspectVideo(file: File): Promise<VideoInfo> {
  const mb = await load()
  const input = new mb.Input({ formats: mb.ALL_FORMATS, source: new mb.BlobSource(file) })
  try {
    const track = await input.getPrimaryVideoTrack()
    if (!track) {
      throw new Error('This file has no video.')
    }
    const [duration, width, height, audio, codec, parameters] = await Promise.all([
      input.computeDuration(),
      track.getDisplayWidth(),
      track.getDisplayHeight(),
      input.getPrimaryAudioTrack(),
      track.getCodec().catch(() => null),
      track.getCodecParameterString().catch(() => null),
    ])
    const audioCodec = audio ? ((await audio.getCodec().catch(() => null)) ?? 'unknown') : null
    let bitrate = (await track.getAverageBitrate().catch(() => null)) ?? 0
    if (!bitrate) {
      bitrate = (await track.computePacketStats(120)).averageBitrate
    }
    return {
      duration,
      width,
      height,
      bitrate,
      hasAudio: audio !== null,
      bytes: file.size,
      codec,
      compatible: playsEverywhere(codec, parameters, audioCodec),
    }
  } finally {
    input.dispose()
  }
}

export function defaultEdits(info: VideoInfo): VideoEdits {
  return { start: 0, end: info.duration, aspect: 'original', rotate: 0, mute: false, quality: 'balanced' }
}

export function isEdited(info: VideoInfo, edits: VideoEdits): boolean {
  return (
    edits.start > 0.05 ||
    edits.end < info.duration - 0.05 ||
    edits.aspect !== 'original' ||
    edits.rotate !== 0 ||
    (edits.mute && info.hasAudio)
  )
}

function even(value: number): number {
  return Math.max(2, Math.round(value / 2) * 2)
}

export function outputFrame(info: VideoInfo, edits: VideoEdits, quality: VideoQuality) {
  const turned = edits.rotate === 90 || edits.rotate === 270
  let width = turned ? info.height : info.width
  let height = turned ? info.width : info.height
  let crop: VideoCrop | null = null
  if (edits.aspect !== 'original') {
    const ratio = ASPECT_RATIOS[edits.aspect]
    let cropWidth = width
    let cropHeight = Math.round(width / ratio)
    if (cropHeight > height) {
      cropHeight = height
      cropWidth = Math.round(height * ratio)
    }
    crop = {
      left: Math.floor((width - cropWidth) / 2),
      top: Math.floor((height - cropHeight) / 2),
      width: cropWidth,
      height: cropHeight,
    }
    width = cropWidth
    height = cropHeight
  }
  const target = SHORT_SIDE[quality]
  const short = Math.min(width, height)
  const scale = target && short > target ? target / short : 1
  return { width: even(width * scale), height: even(height * scale), crop }
}

export function planVideo(info: VideoInfo, edits: VideoEdits, quality: VideoQuality, maxBytes: number): VideoPlan {
  const duration = Math.max(0.1, edits.end - edits.start)
  const audioBitrate = edits.mute || !info.hasAudio ? 0 : AUDIO_BITRATE
  const frame = outputFrame(info, edits, quality)
  const pixels = frame.width * frame.height
  const source = info.codec && info.codec !== 'avc' ? info.bitrate * 1.5 : info.bitrate
  const comfortable = Math.min(MAX_BITRATE, pixels * 3, source > 0 ? Math.max(source, MIN_BITRATE) : MAX_BITRATE)
  const floor = Math.max(MIN_BITRATE, pixels * 0.6)
  const budget = (maxBytes * HEADROOM * 8) / duration - audioBitrate
  const bitrate = Math.max(MIN_BITRATE, Math.round(Math.min(comfortable, budget)))
  return {
    quality,
    width: frame.width,
    height: frame.height,
    crop: frame.crop,
    bitrate,
    audioBitrate,
    bytes: Math.round((((bitrate + audioBitrate) * duration) / 8) * 1.02),
    minBytes: Math.round((((floor + audioBitrate) * duration) / 8) * 1.02),
    fits: budget >= Math.min(floor, comfortable),
    maxDuration: (maxBytes * HEADROOM * 8) / (floor + audioBitrate),
  }
}

export function autoQuality(info: VideoInfo, edits: VideoEdits, maxBytes: number): VideoQuality | null {
  if (planVideo(info, edits, 'balanced', maxBytes).fits) {
    return 'balanced'
  }
  return planVideo(info, edits, 'smaller', maxBytes).fits ? 'smaller' : null
}

export function needsEncode(file: File, info: VideoInfo, edits: VideoEdits, maxBytes: number, allowed: string[]) {
  if (!allowed.includes(file.type) || !info.compatible || file.size > maxBytes || isEdited(info, edits)) {
    return true
  }
  if (edits.quality === 'smaller') {
    return true
  }
  return edits.quality === 'balanced' && Math.min(info.width, info.height) > 1080
}

async function convert(
  file: File,
  edits: VideoEdits,
  plan: VideoPlan,
  bitrate: number,
  constant: boolean,
  onProgress: (fraction: number) => void,
  signal: AbortSignal,
): Promise<ArrayBuffer> {
  const mb = await load()
  const input = new mb.Input({ formats: mb.ALL_FORMATS, source: new mb.BlobSource(file) })
  const output = new mb.Output({
    format: new mb.Mp4OutputFormat({ fastStart: 'in-memory' }),
    target: new mb.BufferTarget(),
  })
  try {
    const audioCodec =
      edits.mute || plan.audioBitrate === 0
        ? null
        : await mb.getFirstEncodableAudioCodec(['aac', 'opus'], {
            numberOfChannels: 2,
            sampleRate: 48000,
            bitrate: plan.audioBitrate,
          })
    const conversion = await mb.Conversion.init({
      input,
      output,
      video: {
        codec: 'avc',
        width: plan.width,
        height: plan.height,
        fit: 'fill',
        rotate: edits.rotate,
        ...(plan.crop ? { crop: plan.crop } : {}),
        bitrate: new mb.Quality({ bitrate, bitrateMode: constant ? 'constant' : 'variable' }),
        forceTranscode: true,
      },
      audio: audioCodec ? { codec: audioCodec, bitrate: plan.audioBitrate } : { discard: true },
      trim: { start: edits.start, end: edits.end },
    })
    if (!conversion.isValid) {
      throw new Error('This video could not be converted here.')
    }
    const primary = await input.getPrimaryVideoTrack()
    const lost = conversion.discardedTracks.some(
      ({ track, reason }) => track.isVideoTrack() && track.id === primary?.id && reason !== 'discarded_by_user',
    )
    if (!primary || lost) {
      throw new Error('This browser can’t read this video. Try a recent Chrome, Edge, Safari or Firefox.')
    }
    const abort = () => void conversion.cancel()
    signal.addEventListener('abort', abort, { once: true })
    conversion.onProgress = (progress) => onProgress(Math.min(1, progress))
    try {
      await conversion.execute()
    } finally {
      signal.removeEventListener('abort', abort)
    }
    if (signal.aborted) {
      throw new DOMException('Canceled', 'AbortError')
    }
    const buffer = output.target.buffer
    if (!buffer) {
      throw new Error('The converted video was empty.')
    }
    return buffer
  } finally {
    input.dispose()
  }
}

export async function encodeVideo(
  file: File,
  edits: VideoEdits,
  plan: VideoPlan,
  maxBytes: number,
  onProgress: (fraction: number) => void,
  signal: AbortSignal,
): Promise<File> {
  const attempts = 4
  const audioBytes = (plan.audioBitrate * Math.max(0.1, edits.end - edits.start)) / 8
  let current = plan
  let previous = Number.POSITIVE_INFINITY
  for (let attempt = 0; attempt < attempts; attempt++) {
    const floor = attempt === 0 ? 0 : 0.5 + (attempt - 1) * 0.16
    const span = attempt === 0 ? 0.98 : 0.15
    const buffer = await convert(
      file,
      edits,
      current,
      current.bitrate,
      attempt > 0,
      (fraction) => onProgress(floor + fraction * span),
      signal,
    )
    if (buffer.byteLength <= maxBytes) {
      const name = file.name.replace(/\.[^.]+$/, '') || 'video'
      return new File([buffer], `${name}.mp4`, { type: 'video/mp4' })
    }
    const room = Math.max(0.2, (maxBytes * 0.88 - audioBytes) / Math.max(1, buffer.byteLength - audioBytes))
    const stuck = buffer.byteLength > previous * 0.95
    previous = buffer.byteLength
    const shrink = stuck && Math.min(current.width, current.height) > 360 ? Math.max(0.6, Math.sqrt(room)) : 1
    current = {
      ...current,
      width: even(current.width * shrink),
      height: even(current.height * shrink),
      bitrate: Math.max(100_000, Math.floor(current.bitrate * (shrink < 1 ? 1 : room))),
    }
  }
  throw new VideoTooLargeError('The optimized video is still over the size limit.')
}

async function canvasBlob(canvas: HTMLCanvasElement | OffscreenCanvas): Promise<Blob | null> {
  if ('convertToBlob' in canvas) {
    return canvas.convertToBlob({ type: 'image/jpeg', quality: 0.7 })
  }
  return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.7))
}

export async function videoFrames(file: File, info: VideoInfo, count: number, height: number): Promise<string[]> {
  const mb = await load()
  const input = new mb.Input({ formats: mb.ALL_FORMATS, source: new mb.BlobSource(file) })
  try {
    const track = await input.getPrimaryVideoTrack()
    if (!track || !(await track.canDecode())) {
      return []
    }
    const first = await track.getFirstTimestamp()
    const width = even((height * info.width) / Math.max(1, info.height))
    const sink = new mb.CanvasSink(track, { width, height, fit: 'cover' })
    const times = Array.from({ length: count }, (_, index) => first + (info.duration * (index + 0.5)) / count)
    const urls: string[] = []
    for await (const wrapped of sink.canvasesAtTimestamps(times)) {
      const blob = wrapped ? await canvasBlob(wrapped.canvas) : null
      urls.push(blob ? URL.createObjectURL(blob) : '')
    }
    return urls
  } finally {
    input.dispose()
  }
}

export function formatBytes(bytes: number): string {
  const mb = bytes / 1_000_000
  if (mb >= 10) {
    return `${Math.round(mb)} MB`
  }
  if (mb >= 1) {
    return `${mb.toFixed(1)} MB`
  }
  return `${Math.max(1, Math.round(bytes / 1000))} KB`
}

export function formatClock(seconds: number): string {
  const total = Math.max(0, Math.round(seconds))
  const minutes = Math.floor(total / 60)
  return `${minutes}:${String(total % 60).padStart(2, '0')}`
}

export function resolutionLabel(width: number, height: number): string {
  const short = Math.min(width, height)
  return short >= 2000 ? '4K' : `${short}p`
}
