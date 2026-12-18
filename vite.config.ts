import { fileURLToPath, URL } from 'node:url'
import tailwindcss from '@tailwindcss/vite'
import vue from '@vitejs/plugin-vue'
import laravel from 'laravel-vite-plugin'
import { defineConfig } from 'vite'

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
  define: {
    __VUE_I18N_FULL_INSTALL__: true,
    __VUE_I18N_LEGACY_API__: false,
    __INTLIFY_PROD_DEVTOOLS__: false,
  },
})
