import { fileURLToPath, URL } from 'node:url'
import VueI18nPlugin from '@intlify/unplugin-vue-i18n/vite'
import tailwindcss from '@tailwindcss/vite'
import vue from '@vitejs/plugin-vue'
import laravel from 'laravel-vite-plugin'
import { defineConfig } from 'vite'
import { dropEmptyMessages } from './build/dropEmptyMessages.ts'

export default defineConfig({
  plugins: [
    laravel({
      input: [
        'resources/css/app.css',
        'resources/js/main.ts',
        'resources/css/auth.css',
        'resources/js/auth.ts',
        'resources/css/docs.css',
        'resources/js/portfolio/main.ts',
      ],
      refresh: [
        'resources/views/webui.blade.php',
        'resources/views/portfolio/app.blade.php',
        'resources/views/layouts/auth.blade.php',
        'resources/views/auth/**',
        'resources/views/components/auth/**',
        'resources/views/invite/**',
        'resources/views/settings/parental-controls/invite-register-form.blade.php',
        'resources/views/layouts/docs.blade.php',
        'resources/views/components/docs/**',
        'resources/views/site/**',
        'resources/views/mobile/**',
      ],
    }),
    dropEmptyMessages(),
    VueI18nPlugin({
      include: [fileURLToPath(new URL('./lang/*/frontend.json', import.meta.url))],
      runtimeOnly: true,
      compositionOnly: true,
      fullInstall: false,
    }),
    vue({
      template: {
        transformAssetUrls: {
          base: null,
          includeAbsolute: false,
        },
      },
    }),
    tailwindcss(),
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
    },
  },
})
