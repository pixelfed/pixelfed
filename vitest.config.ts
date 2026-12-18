import { fileURLToPath, URL } from 'node:url'
import VueI18nPlugin from '@intlify/unplugin-vue-i18n/vite'
import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vitest/config'
import { dropEmptyMessages } from './build/dropEmptyMessages.ts'
export default defineConfig({
  plugins: [
    dropEmptyMessages(),
    VueI18nPlugin({
      include: [fileURLToPath(new URL('./lang/*/frontend.json', import.meta.url))],
      runtimeOnly: true,
      compositionOnly: true,
      fullInstall: false,
    }),
    vue(),
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
    },
  },
  test: {
    environment: 'happy-dom',
    include: ['resources/js/**/*.test.ts'],
  },
})
