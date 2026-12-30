import { hueOf, randomizer } from '@/utils/everyColor'

const TEMPO = 100
const ROOT = 50
const SCALE = [0, 2, 4, 7, 9, 12, 14]
const CHORDS = [0, -3, -5, 2]
const KEYS = [0, 2, 4, 7, 9]
const STEPS = 64
const SIXTEENTH = 60 / TEMPO / 4
const LOOKAHEAD = 0.15
const VOLUME = 0.5

export interface SongStep {
  hit: boolean
  tone: number
  velocity: number
}

interface SongSource {
  colors: string[]
  months: number[]
}

let context: AudioContext | null = null
let output: GainNode | null = null
let noise: AudioBuffer | null = null
let muted = false

function seedOf(source: SongSource): number {
  const text = `${source.colors.join('')}${source.months.join('.')}`
  let seed = 7
  for (const character of text) {
    seed = (seed * 31 + character.charCodeAt(0)) % 2147483647
  }
  return seed
}

export function songSteps(source: SongSource): SongStep[] {
  const random = randomizer(seedOf(source))
  const busiest = Math.max(1, ...source.months)
  return Array.from({ length: STEPS }, (_, step) => {
    const busy = (source.months[Math.floor((step / STEPS) * 12)] ?? 0) / busiest
    const color = source.colors[Math.floor(random() * source.colors.length)]
    const hue = color ? hueOf(color) : null
    return {
      hit: random() < 0.18 + busy * 0.6,
      tone: hue === null ? 0 : Math.floor((hue / 360) * SCALE.length) % SCALE.length,
      velocity: 0.5 + busy * 0.5,
    }
  })
}

export function wakeSound(): void {
  if (typeof AudioContext === 'undefined') {
    return
  }
  if (!context) {
    context = new AudioContext()
    output = context.createGain()
    output.gain.value = muted ? 0 : VOLUME
    output.connect(context.createDynamicsCompressor()).connect(context.destination)
    noise = context.createBuffer(1, context.sampleRate, context.sampleRate)
    const samples = noise.getChannelData(0)
    for (let index = 0; index < samples.length; index++) {
      samples[index] = Math.random() * 2 - 1
    }
  }
  void context.resume().catch(() => {})
}

export function muteSound(value: boolean): void {
  muted = value
  if (context && output) {
    output.gain.setTargetAtTime(value ? 0 : VOLUME, context.currentTime, 0.03)
  }
}

export function closeSound(): void {
  void context?.close().catch(() => {})
  context = null
  output = null
  noise = null
}

function tone(at: number, pitch: number, length: number, type: OscillatorType, volume: number, cutoff: number) {
  if (!context || !output) {
    return
  }
  const oscillator = context.createOscillator()
  const filter = context.createBiquadFilter()
  const gain = context.createGain()
  oscillator.type = type
  oscillator.frequency.value = 440 * 2 ** ((pitch - 69) / 12)
  filter.type = 'lowpass'
  filter.frequency.value = cutoff
  gain.gain.setValueAtTime(0, at)
  gain.gain.linearRampToValueAtTime(volume, at + 0.008)
  gain.gain.exponentialRampToValueAtTime(0.0008, at + length)
  oscillator.connect(filter).connect(gain).connect(output)
  oscillator.start(at)
  oscillator.stop(at + length + 0.05)
}

function click(at: number, length: number, volume: number, frequency: number) {
  if (!context || !output) {
    return
  }
  const source = context.createBufferSource()
  const filter = context.createBiquadFilter()
  const gain = context.createGain()
  source.buffer = noise
  filter.type = 'bandpass'
  filter.frequency.value = frequency
  gain.gain.setValueAtTime(volume, at)
  gain.gain.exponentialRampToValueAtTime(0.0008, at + length)
  source.connect(filter).connect(gain).connect(output)
  source.start(at, Math.random() * 0.5, length + 0.02)
}

function kick(at: number) {
  if (!context || !output) {
    return
  }
  const oscillator = context.createOscillator()
  const gain = context.createGain()
  oscillator.frequency.setValueAtTime(150, at)
  oscillator.frequency.exponentialRampToValueAtTime(42, at + 0.12)
  gain.gain.setValueAtTime(0.4, at)
  gain.gain.exponentialRampToValueAtTime(0.001, at + 0.28)
  oscillator.connect(gain).connect(output)
  oscillator.start(at)
  oscillator.stop(at + 0.3)
}

function shutter(at: number) {
  click(at, 0.018, 0.35, 3200)
  click(at + 0.055, 0.03, 0.28, 1900)
}

export function pluck(index: number, count: number): void {
  wakeSound()
  if (!context) {
    return
  }
  const key = Math.floor((index / Math.max(1, count)) * 20)
  tone(
    context.currentTime + 0.01,
    ROOT + 12 * Math.floor(key / KEYS.length) + KEYS[key % KEYS.length],
    0.9,
    'triangle',
    0.3,
    6000,
  )
}

export function createSong(source: SongSource) {
  const steps = songSteps(source)
  let timer: ReturnType<typeof setInterval> | undefined
  let step = 0
  let at = 0
  let level = 0

  function play(time: number, index: number) {
    const beat = index % 16
    const chord = CHORDS[Math.floor(index / 16)]
    const { hit, tone: note, velocity } = steps[index]

    if (level > 1 && beat % 8 === 0) {
      kick(time)
    }
    if (level > 2 && beat % 8 === 4) {
      shutter(time)
    }
    if (level > 0 && (beat === 0 || beat === 6 || beat === 10)) {
      tone(time, ROOT + chord - 12, SIXTEENTH * 3, 'triangle', 0.32, 500)
    }
    if (beat === 0) {
      for (const voice of [0, 2, 4]) {
        tone(time, ROOT + 12 + chord + SCALE[voice], SIXTEENTH * 14, 'sine', 0.07, 5000)
      }
    }
    if (level > 1 && hit && beat % 2 === 0) {
      tone(time, ROOT + 24 + chord + SCALE[note], 0.7, 'sine', 0.14 * velocity, 8000)
    }
  }

  function schedule() {
    if (!context) {
      return
    }
    while (at < context.currentTime + LOOKAHEAD) {
      play(at, step)
      at += SIXTEENTH
      step = (step + 1) % STEPS
    }
  }

  return {
    start() {
      wakeSound()
      if (!context) {
        return
      }
      at = context.currentTime + 0.08
      clearInterval(timer)
      timer = setInterval(schedule, 40)
    },
    stop() {
      clearInterval(timer)
      timer = undefined
    },
    section(value: number) {
      level = value
    },
  }
}
