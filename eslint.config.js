import vueI18n from '@intlify/eslint-plugin-vue-i18n'
import tsParser from '@typescript-eslint/parser'
import vueParser from 'vue-eslint-parser'

// Files whose copy is fully translated. `no-raw-text` fails on any literal text in these.
const rawTextFiles = [
  'resources/js/pages/LandingPage.vue',
  'resources/js/components/landing/LandingActions.vue',
  'resources/js/components/landing/LandingFooter.vue',
  'resources/js/components/landing/LandingGallery.vue',
  'resources/js/components/landing/LandingPhotoTile.vue',
  'resources/js/components/landing/LandingRules.vue',
  'resources/js/components/landing/LandingSideGuidelines.vue',
  'resources/js/components/landing/LandingView.vue',
]

const rawTextConfig = rawTextFiles.length
  ? [
      {
        files: rawTextFiles,
        rules: { '@intlify/vue-i18n/no-raw-text': 'error' },
      },
    ]
  : []

export default [
  ...vueI18n.configs['flat/base'],
  {
    files: ['resources/js/**/*.{ts,vue}'],
    languageOptions: {
      parser: vueParser,
      parserOptions: {
        parser: tsParser,
        sourceType: 'module',
        extraFileExtensions: ['.vue'],
      },
    },
  },
  {
    files: ['resources/js/**/*.{ts,vue}', 'lang/*/frontend.json'],
    settings: {
      'vue-i18n': {
        localeDir: {
          pattern: 'lang/*/frontend.json',
          localeKey: 'path',
          localePattern: /^.*\/lang\/(?<locale>[^/]+)\/frontend\.json$/u,
        },
        messageSyntaxVersion: '^11.0.0',
      },
    },
    rules: {
      '@intlify/vue-i18n/no-missing-keys': 'error',
      '@intlify/vue-i18n/no-unused-keys': ['error', { extensions: ['.ts', '.vue'], ignores: ['/auth\\./'] }],
      '@intlify/vue-i18n/valid-message-syntax': 'error',
    },
  },
  {
    files: ['resources/js/__tests__/**'],
    rules: { '@intlify/vue-i18n/no-missing-keys': 'off' },
  },
  ...rawTextConfig,
  {
    ignores: ['public/**', 'vendor/**', 'storage/**', 'node_modules/**', 'bootstrap/cache/**'],
  },
]
