import { describe, expect, it } from 'vitest'
import { commonCandidates } from '@/i18n/tools/commonCandidates'
import { duplicatedCommon, invalidKeyNames, isValidKeyTree, misplacedKeys } from '@/i18n/tools/placement'

describe('misplacedKeys', () => {
  it('allows common and own-section keys only', () => {
    const keys = ['webui.common.save', 'webui.settings.privacy.title', 'webui.groups.title', 'web.save']
    expect(misplacedKeys('f.vue', keys, 'settings')).toEqual(['webui.groups.title', 'web.save'])
  })

  it('accepts nested section prefixes', () => {
    expect(misplacedKeys('f.vue', ['webui.settings.privacy.a'], 'settings.privacy')).toEqual([])
    expect(misplacedKeys('f.vue', ['webui.settings.other.a'], 'settings.privacy')).toEqual(['webui.settings.other.a'])
  })
})

describe('duplicatedCommon', () => {
  it('reports page keys that repeat common text', () => {
    const messages = {
      webui: { common: { save: 'Save' }, settings: { save_button: 'Save', title: 'Settings' } },
    }
    expect(duplicatedCommon(messages)).toEqual([{ key: 'webui.settings.save_button', common: 'webui.common.save' }])
  })

  it('returns an empty list without duplicates', () => {
    expect(duplicatedCommon({ common: { save: 'Save' }, a: { b: 'Store' } })).toEqual([])
  })
})

describe('key tree validation', () => {
  it('accepts snake_case keys up to three levels', () => {
    expect(isValidKeyTree({ settings: { privacy: { blocked_title: 'x' } }, common: { log_in: 'y' } })).toBe(true)
  })

  it('rejects other casing and deeper nesting', () => {
    const tree = { Settings: { a: 'x' }, ok: { camelCase: 'y', a: { b: { c: 'z' } } } }
    expect(invalidKeyNames(tree)).toEqual(['Settings', 'ok.camelCase', 'ok.a.b.c'])
  })
})

describe('commonCandidates', () => {
  const page = (text: string) => `<template><button>${text}</button></template>`

  it('keeps short placeholder-free strings seen in three folders', () => {
    const files = {
      'a/One.vue': page('Save'),
      'b/Two.vue': page('Save'),
      'c/Three.vue': page('Save'),
      'a/Four.vue': page('Only two'),
      'b/Five.vue': page('Only two'),
      'a/Six.vue': page('One two three four'),
      'b/Seven.vue': page('One two three four'),
      'c/Eight.vue': page('One two three four'),
    }
    expect(commonCandidates(files)).toEqual([{ text: 'Save', folders: ['a', 'b', 'c'], count: 3 }])
  })

  it('counts a folder once for distinctness', () => {
    const files = { 'a/One.vue': page('Save'), 'a/Two.vue': page('Save'), 'b/Three.vue': page('Save') }
    expect(commonCandidates(files)).toEqual([])
  })
})
