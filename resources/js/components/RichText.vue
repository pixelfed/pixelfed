<script setup lang="ts">
import { computed, h, ref, type FunctionalComponent, type VNodeChild } from 'vue'
import { RouterLink, type RouteLocationRaw } from 'vue-router'
import AccountMention from '@/components/AccountMention.vue'
import GroupMention from '@/components/groups/GroupMention.vue'
import { useReadMore } from '@/composables/useReadMore'
import { useRichText } from '@/composables/useRichText'
import {
  EMOJI_CLASS,
  truncateRich,
  type RichBlockKind,
  type RichEmojiRef,
  type RichMark,
  type RichMention,
  type RichNode,
  type RichTag,
} from '@/utils/richText'

const props = withDefaults(
  defineProps<{
    html?: string | null
    text?: string | null
    mentions?: RichMention[] | null
    tags?: RichTag[] | null
    emojis?: RichEmojiRef[] | null
    maxLines?: number
    moreLabel?: string
    lessLabel?: string
    linkClass?: string
    tag?: string
    tagRoute?: ((name: string) => RouteLocationRaw) | null
    blocks?: boolean
    hoverCards?: boolean
  }>(),
  {
    html: null,
    text: null,
    mentions: null,
    tags: null,
    emojis: null,
    maxLines: 0,
    moreLabel: 'more',
    lessLabel: '',
    linkClass: 'text-accent hover:underline',
    tag: 'p',
    tagRoute: null,
    blocks: false,
    hoverCards: true,
  },
)

const expanded = defineModel<boolean>('expanded', { default: false })

const MARK_TAGS: Record<RichMark, string> = {
  strong: 'strong',
  em: 'em',
  u: 'u',
  s: 's',
  code: 'code',
  issue: 'mark',
}

const MARK_CLASSES: Partial<Record<RichMark, string>> = {
  code: 'rounded-sm bg-tile px-1 font-mono text-[0.92em]',
  issue:
    'bg-transparent text-inherit underline decoration-like decoration-wavy decoration-[1.5px] underline-offset-[5px] [text-decoration-skip-ink:none]',
}

const BLOCK_TAGS: Record<RichBlockKind, [string, string]> = {
  quote: ['blockquote', 'my-1.5 border-l-[3px] border-line pl-3 text-ink-soft'],
  heading: ['strong', 'my-1 block font-display text-[1.06em] font-bold'],
  pre: ['pre', 'my-1.5 overflow-x-auto rounded-xl bg-tile px-3 py-2 font-mono text-[0.88em] whitespace-pre'],
}

const box = ref<HTMLElement | null>(null)
const content = ref<HTMLElement | null>(null)
const ruler = ref<HTMLElement | null>(null)

const { nodes } = useRichText(() => ({
  html: props.html,
  text: props.text,
  mentions: props.mentions,
  tags: props.tags,
  tagRoute: props.tagRoute,
  blocks: props.blocks,
  emojis: props.emojis,
}))

const { limit, isClamped, isTruncated, expand, collapse } = useReadMore({
  box,
  content,
  ruler,
  source: nodes,
  maxLines: () => props.maxLines,
  expanded,
})

const visible = computed(() => (isClamped.value ? truncateRich(nodes.value, limit.value) : nodes.value))
const showMore = computed(() => isClamped.value && isTruncated.value && Number.isFinite(limit.value))
const showLess = computed(() => !!props.lessLabel && props.maxLines > 0 && expanded.value && isTruncated.value)
const clampStyle = computed(() => (isClamped.value ? { maxHeight: `calc(${props.maxLines} * 1lh)` } : undefined))

function render(list: RichNode[], linkClass: string, hover: boolean): VNodeChild[] {
  return list.map((node, index) => {
    if (node.type === 'text') {
      return node.text
    }
    if (node.type === 'break') {
      return h('br', { key: index })
    }
    if (node.type === 'emoji') {
      return h('img', {
        key: index,
        src: node.url,
        alt: `:${node.shortcode}:`,
        title: `:${node.shortcode}:`,
        class: EMOJI_CLASS,
        draggable: false,
        loading: 'lazy',
        decoding: 'async',
        'data-emoji': node.shortcode,
      })
    }
    if (node.type === 'block') {
      const [element, className] = BLOCK_TAGS[node.block]
      return h(element, { key: index, class: className }, render(node.children, linkClass, hover))
    }
    if (node.type === 'mark') {
      return h(
        MARK_TAGS[node.mark],
        { key: index, class: MARK_CLASSES[node.mark], 'data-issue': node.mark === 'issue' ? '' : undefined },
        render(node.children, linkClass, hover),
      )
    }
    if (hover && node.kind === 'group' && node.group && node.to) {
      return h(GroupMention, {
        key: index,
        text: node.text,
        to: node.to,
        acct: node.group.acct,
        groupId: node.group.id,
        linkClass,
      })
    }
    if (hover && node.kind === 'mention' && node.acct && node.to) {
      return h(AccountMention, { key: index, text: node.text, to: node.to, acct: node.acct, linkClass })
    }
    if (node.to) {
      return h(RouterLink, { key: index, to: node.to, class: linkClass }, () => node.text)
    }
    return h(
      'a',
      { key: index, href: node.href, target: '_blank', rel: 'nofollow noopener noreferrer', class: linkClass },
      node.text,
    )
  })
}

const RichNodes: FunctionalComponent<{ nodes: RichNode[]; linkClass: string; hover: boolean }> = (input) =>
  render(input.nodes, input.linkClass, input.hover)

RichNodes.props = ['nodes', 'linkClass', 'hover']

const toggle = 'ml-1 font-semibold text-mute hover:text-ink'
</script>

<template>
  <component
    :is="tag"
    v-if="nodes.length > 0 || $slots.prefix"
    ref="box"
    class="relative min-w-0 wrap-anywhere"
    :class="isClamped ? 'overflow-hidden' : ''"
    :style="clampStyle"
  >
    <template v-if="$slots.prefix">
      <slot name="prefix" />
      {{ ' ' }}
    </template>
    <span ref="content"><RichNodes :nodes="visible" :link-class="linkClass" :hover="hoverCards" /></span>
    <template v-if="showMore">
      <span aria-hidden="true">…</span>
      <button type="button" :class="toggle" aria-expanded="false" @click="expand">{{ moreLabel }}</button>
    </template>
    <button v-else-if="showLess" type="button" :class="toggle" aria-expanded="true" @click="collapse">
      {{ lessLabel }}
    </button>
    <span
      v-if="maxLines > 0"
      ref="ruler"
      aria-hidden="true"
      class="pointer-events-none invisible absolute top-0 left-0 whitespace-nowrap"
    >
      <span>…</span>
      <span class="ml-1 font-semibold">{{ moreLabel }}</span>
    </span>
  </component>
</template>
