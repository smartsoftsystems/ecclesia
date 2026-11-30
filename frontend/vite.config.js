import vue from '@vitejs/plugin-vue'
import { defineConfig, loadEnv } from 'vite'
import { VitePWA } from 'vite-plugin-pwa'

// Build targets:
//   npm run build          -> dist/            (web / Capacitor mobile, base "/")
//   npm run build:laravel  -> ../backend/public/app (served by Laravel at /app/)
//   npm run build:desktop  -> dist/            (Electron, relative base + hash router)
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  const base = env.VITE_BASE || '/'

  return {
    base,
    plugins: [
      vue(),
      VitePWA({
        registerType: 'autoUpdate',
        injectRegister: 'auto',
        disable: env.VITE_ROUTER === 'hash', // no service worker under file:// (Electron)
        includeAssets: ['favicon.svg'],
        manifest: {
          name: 'Ecclesia - Church Management',
          short_name: 'Ecclesia',
          description: 'Offline-first church management: membership, groups, finances, projects, giving, pastoral and bookings.',
          theme_color: '#312e81',
          background_color: '#f8fafc',
          display: 'standalone',
          start_url: base,
          scope: base,
          icons: [
            { src: 'icon-192.png', sizes: '192x192', type: 'image/png' },
            { src: 'icon-512.png', sizes: '512x512', type: 'image/png' },
            { src: 'icon-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
          ],
        },
        workbox: {
          // The app shell is precached; data lives in IndexedDB, so API calls are never cached here.
          globPatterns: ['**/*.{js,css,html,svg,png,woff2}'],
          // The guide's screenshots and videos are large: cache each one the first time it is viewed.
          globIgnores: ['help/media/**'],
          navigateFallback: `${base}index.html`,
          navigateFallbackDenylist: [/^\/api\//, /\/help\//],
          runtimeCaching: [{
            urlPattern: ({ url }) => url.pathname.includes('/help/media/'),
            handler: 'CacheFirst',
            options: { cacheName: 'help-media', expiration: { maxEntries: 120 }, rangeRequests: true },
          }],
        },
      }),
    ],
    server: {
      port: 5173,
      proxy: { '/api': { target: env.VITE_DEV_API || 'http://127.0.0.1:8000', changeOrigin: true } },
    },
  }
})
