<script setup lang="ts">
import { computed } from 'vue'

export type PfIconName =
  | 'chevron-back'
  | 'chevron-forward'
  | 'arrow-back'
  | 'arrow-forward'
  | 'person'
  | 'link'
  | 'rss'
  | 'play'
  | 'eye-off'
  | 'albums'
  | 'open'
  | 'close'
  | 'document'
  | 'pencil'

const ICONS: Record<PfIconName, { paths: string[]; fill?: boolean; stroke?: number }> = {
  'chevron-back': { paths: ['M328 112 184 256l144 144'], stroke: 48 },
  'chevron-forward': { paths: ['m184 112 144 144-144 144'], stroke: 48 },
  'arrow-back': { paths: ['M244 400 100 256l144-144M120 256h292'], stroke: 40 },
  'arrow-forward': { paths: ['m268 112 144 144-144 144M392 256H100'], stroke: 40 },
  person: {
    paths: [
      'M344 144c-3.92 52.87-44 96-88 96s-84.15-43.12-88-96c-4-55 35-96 88-96s92 42 88 96Z',
      'M256 304c-87 0-175.3 48-191.64 138.6C62.39 453.52 68.57 464 80 464h352c11.44 0 17.62-10.48 15.65-21.4C431.3 352 343 304 256 304Z',
    ],
  },
  link: { paths: ['M208 352h-64a96 96 0 0 1 0-192h64M304 160h64a96 96 0 0 1 0 192h-64M163.29 256h187.42'], stroke: 36 },
  rss: { paths: ['M112 96c160 0 304 144 304 304M112 224c88 0 176 88 176 176M128 384h.01'], stroke: 40 },
  play: {
    paths: [
      'M133 440a35.37 35.37 0 0 1-17.5-4.67c-12-6.8-19.46-20-19.46-34.33V111c0-14.37 7.46-27.53 19.46-34.33a35.13 35.13 0 0 1 35.77.45l247.85 148.36a36 36 0 0 1 0 61l-247.89 148.4A35.5 35.5 0 0 1 133 440Z',
    ],
    fill: true,
  },
  'eye-off': {
    paths: [
      'M432 448 64 64',
      'M255.66 112c-77.94 0-157.89 45.11-220.83 135.33a16 16 0 0 0-.27 17.77C82.92 340.8 161.8 400 255.66 400c92.84 0 173.34-59.38 221.79-135.25a16.14 16.14 0 0 0 0-17.47C428.89 172.28 347.8 112 255.66 112Z',
    ],
  },
  albums: {
    paths: [
      'M368 64H176a48 48 0 0 0-48 48v16',
      'M384 128H128a48 48 0 0 0-48 48v224a48 48 0 0 0 48 48h256a48 48 0 0 0 48-48V176a48 48 0 0 0-48-48Z',
    ],
  },
  open: {
    paths: [
      'M384 224v184a40 40 0 0 1-40 40H104a40 40 0 0 1-40-40V168a40 40 0 0 1 40-40h167.48M336 64h112v112M224 288 440 72',
    ],
  },
  close: { paths: ['M368 368 144 144M368 144 144 368'], stroke: 40 },
  document: {
    paths: [
      'M416 221.25V416a48 48 0 0 1-48 48H144a48 48 0 0 1-48-48V96a48 48 0 0 1 48-48h98.75a32 32 0 0 1 22.62 9.37l141.26 141.26a32 32 0 0 1 9.37 22.62Z',
      'M256 56v120a32 32 0 0 0 32 32h120M176 288h160M176 368h160',
    ],
  },
  pencil: {
    paths: [
      'M364.13 125.25 87 403l-23 45 44.99-23 277.76-277.13-22.62-22.62ZM420.69 68.69l-22.62 22.62 22.62 22.63 22.62-22.63a16 16 0 0 0 0-22.62h0a16 16 0 0 0-22.62 0Z',
    ],
  },
}

const props = withDefaults(
  defineProps<{
    name: PfIconName
    size?: number
  }>(),
  {
    size: 20,
  },
)

const icon = computed(() => ICONS[props.name])
</script>

<template>
  <svg
    aria-hidden="true"
    :width="size"
    :height="size"
    viewBox="0 0 512 512"
    :fill="icon.fill ? 'currentColor' : 'none'"
    :stroke="icon.fill ? 'none' : 'currentColor'"
    :stroke-width="icon.stroke ?? 32"
    stroke-linecap="round"
    stroke-linejoin="round"
    class="block shrink-0"
  >
    <path v-for="(path, index) in icon.paths" :key="index" :d="path" />
  </svg>
</template>
