<script setup lang="ts">
import { h, type FunctionalComponent } from 'vue'
import type { ProfileLayout } from '@/types/pixelfed'

withDefaults(
  defineProps<{
    layout?: ProfileLayout
    wide?: boolean
  }>(),
  {
    layout: 'classic',
    wide: true,
  },
)

const Line: FunctionalComponent<{ text: string; width: string }> = (props) =>
  h('span', { class: ['block', props.text] }, [
    h('span', {
      class: 'inline-block h-[0.8em] max-w-full rounded-full bg-tile align-middle',
      style: { width: props.width },
    }),
  ])

const Circle: FunctionalComponent<{ size: number }> = (props) =>
  h('span', {
    class: 'block shrink-0 rounded-full bg-tile',
    style: { width: `${props.size}px`, height: `${props.size}px` },
  })

const Pill: FunctionalComponent<{ width?: string; grow?: boolean }> = (props) =>
  h('span', {
    class: ['block h-touch shrink-0 rounded-full bg-tile', props.grow ? 'min-w-0 flex-1' : ''],
    style: props.grow ? undefined : { width: props.width ?? '44px' },
  })

const Stat: FunctionalComponent<{ number: string; label: string; grow?: boolean }> = (props) =>
  h('span', { class: ['flex flex-col items-center gap-0.5', props.grow ? 'flex-1' : 'min-w-16 px-1'] }, [
    h(Line, { text: props.number, width: '2.2em' }),
    h(Line, { text: props.label, width: '4.5em' }),
  ])

Line.props = { text: { type: String, required: true }, width: { type: String, required: true } }
Circle.props = { size: { type: Number, required: true } }
Pill.props = { width: String, grow: Boolean }
Stat.props = { number: { type: String, required: true }, label: { type: String, required: true }, grow: Boolean }

const NAME = { lg: 'text-[30px] leading-[1.1]', md: 'text-[26px] leading-[1.1]', sm: 'text-title-sm' }
const HANDLE = 'text-[15px]'
const BIO = 'text-[15px] leading-[1.45]'
const BIO_SMALL = 'text-[14px] leading-[1.45]'
</script>

<template>
  <div class="animate-pulse motion-reduce:animate-none" aria-hidden="true" data-profile-skeleton>
    <template v-if="layout === 'centered'">
      <div class="flex flex-col items-center" :class="wide ? 'gap-4 pb-11' : 'gap-3'">
        <Circle :size="wide ? 128 : 96" />
        <div class="flex flex-col items-center gap-1">
          <Line :text="wide ? NAME.lg : NAME.sm" width="7em" />
          <Line :text="HANDLE" width="8em" />
        </div>
        <div class="flex w-full max-w-[560px] flex-col items-center pb-2">
          <Line :text="wide ? BIO : BIO_SMALL" width="90%" class="w-full text-center" />
          <Line :text="wide ? BIO : BIO_SMALL" width="60%" class="w-full text-center" />
        </div>
        <div class="flex max-w-full" :class="wide ? 'my-1.5 w-[420px]' : 'w-[320px]'">
          <Stat
            v-for="n in 3"
            :key="n"
            :number="wide ? 'text-[24px] leading-[1.1]' : 'text-[19px] leading-[1.1]'"
            label="text-small"
            grow
          />
        </div>
        <div class="flex items-center gap-2" :class="wide ? '' : 'w-full'">
          <Pill width="84px" :grow="!wide" />
          <Pill width="104px" :grow="!wide" />
          <Pill />
        </div>
      </div>
    </template>

    <template v-else-if="layout === 'banner'">
      <div v-if="wide" class="flex flex-col pb-11">
        <span class="block h-[200px] w-full rounded-[20px] bg-tile" />
        <div class="-mt-16 flex items-end justify-between gap-4 px-6">
          <span class="relative shrink-0 rounded-full bg-bg ring-[5px] ring-bg"><Circle :size="128" /></span>
          <div class="flex items-center gap-2 pb-1.5">
            <Pill width="84px" />
            <Pill width="104px" />
            <Pill />
          </div>
        </div>
        <div class="flex items-start gap-12 px-6 pt-4">
          <div class="flex min-w-0 flex-1 flex-col gap-3">
            <div class="flex flex-col gap-1">
              <Line :text="NAME.md" width="7em" />
              <Line :text="HANDLE" width="8em" />
            </div>
            <div class="flex flex-col pb-2">
              <Line :text="BIO" width="100%" class="max-w-[520px]" />
              <Line :text="BIO" width="60%" class="max-w-[520px]" />
            </div>
          </div>
          <div class="flex shrink-0 gap-x-7 pt-1 text-[15px]">
            <Line v-for="n in 3" :key="n" text="text-[15px]" width="5em" />
          </div>
        </div>
      </div>
      <div v-else class="flex flex-col">
        <span class="block h-[120px] w-full rounded-2xl bg-tile" />
        <span class="relative -mt-10 ml-2 shrink-0 self-start rounded-full bg-bg ring-4 ring-bg">
          <Circle :size="84" />
        </span>
        <div class="flex flex-col gap-2.5 px-2 pt-3">
          <div class="flex flex-col gap-1">
            <Line :text="NAME.sm" width="7em" />
            <Line :text="HANDLE" width="8em" />
          </div>
          <div class="flex flex-col pb-2">
            <Line :text="BIO_SMALL" width="100%" />
            <Line :text="BIO_SMALL" width="60%" />
          </div>
          <div class="flex gap-x-7">
            <Line v-for="n in 3" :key="n" text="text-[14px]" width="5em" />
          </div>
          <div class="flex w-full items-center gap-2 pt-1.5">
            <Pill grow />
            <Pill grow />
            <Pill />
          </div>
        </div>
      </div>
    </template>

    <template v-else-if="layout === 'compact'">
      <div v-if="wide" class="flex flex-col gap-3.5 pb-8">
        <div class="flex items-center gap-4">
          <Circle :size="72" />
          <div class="flex flex-1 flex-col gap-1">
            <Line :text="NAME.sm" width="7em" />
            <Line :text="HANDLE" width="8em" />
          </div>
          <div class="flex shrink-0 gap-1 px-2">
            <Stat v-for="n in 3" :key="n" number="text-[17px] leading-[1.1]" label="text-caption" />
          </div>
          <div class="flex shrink-0 items-center gap-2">
            <Pill width="84px" />
            <Pill width="104px" />
            <Pill />
          </div>
        </div>
        <div class="flex max-w-[700px] flex-col pb-2 pl-[88px]">
          <Line :text="BIO_SMALL" width="100%" />
          <Line :text="BIO_SMALL" width="60%" />
        </div>
      </div>
      <div v-else class="flex flex-col gap-3.5">
        <div class="flex items-center gap-3">
          <Circle :size="56" />
          <div class="flex flex-1 flex-col gap-1">
            <Line :text="NAME.sm" width="7em" />
            <Line :text="HANDLE" width="8em" />
          </div>
        </div>
        <div class="flex justify-between gap-1">
          <Stat v-for="n in 3" :key="n" number="text-[17px] leading-[1.1]" label="text-caption" />
        </div>
        <div class="flex flex-col pb-2">
          <Line :text="BIO_SMALL" width="100%" />
          <Line :text="BIO_SMALL" width="60%" />
        </div>
        <div class="flex w-full items-center gap-2">
          <Pill grow />
          <Pill grow />
          <Pill />
        </div>
      </div>
    </template>

    <template v-else>
      <div v-if="wide" class="flex items-start gap-16 px-12 pb-11">
        <Circle :size="150" />
        <div class="flex min-w-0 flex-1 flex-col gap-3.5">
          <div class="flex flex-col gap-1">
            <Line :text="NAME.md" width="7em" />
            <Line :text="HANDLE" width="8em" />
          </div>
          <div class="flex items-center gap-2">
            <Pill width="84px" />
            <Pill width="104px" />
            <Pill />
          </div>
          <div class="flex gap-x-7">
            <Line v-for="n in 3" :key="n" text="text-[15px]" width="5em" />
          </div>
          <div class="flex max-w-[520px] flex-col pb-2">
            <Line :text="BIO" width="100%" />
            <Line :text="BIO" width="60%" />
          </div>
        </div>
      </div>
      <div v-else class="flex flex-col gap-4">
        <div class="flex items-center gap-5">
          <Circle :size="86" />
          <div class="flex min-w-0 flex-1">
            <Stat v-for="n in 3" :key="n" number="text-[19px] leading-[1.1]" label="text-small" grow />
          </div>
        </div>
        <div class="flex flex-col gap-1">
          <Line :text="NAME.sm" width="7em" />
          <Line :text="HANDLE" width="8em" />
        </div>
        <div class="flex flex-col pb-2">
          <Line :text="BIO_SMALL" width="100%" />
          <Line :text="BIO_SMALL" width="60%" />
        </div>
        <div class="flex w-full items-center gap-2">
          <Pill grow />
          <Pill grow />
          <Pill />
        </div>
      </div>
    </template>
  </div>
</template>
