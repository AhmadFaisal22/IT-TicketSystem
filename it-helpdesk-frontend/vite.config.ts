import { defineConfig, loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'
import { fileURLToPath, URL } from 'node:url'

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  const backendUrl = env.VITE_API_TARGET ?? 'http://localhost:8000'

  return {
    plugins: [vue()],
    resolve: {
      alias: {
        '@': fileURLToPath(new URL('./src', import.meta.url))
      }
    },
    server: {
      port: 5173,
      proxy: {
        '/api': { target: backendUrl, changeOrigin: true }
      }
    },
    build: {
      // 'static' instead of the default 'assets' — the /assets URL path is
      // taken by the inventory SPA route, and a real /assets directory makes
      // nginx skip the SPA fallback (404 on refresh).
      assetsDir: 'static',
      chunkSizeWarningLimit: 700,
      // Keep the big third-party libraries in their own long-cached files.
      rolldownOptions: {
        output: {
          codeSplitting: {
            groups: [
              // The chart library ships a server-rendering copy that it only
              // loads on demand; leave it out so browsers never download it.
              { name: 'charts',      test: (id: string) => /node_modules[\/](vue3-)?apexcharts[\/]/.test(id) && !id.includes('apexcharts.ssr.') },
              { name: 'vue-vendor',  test: /node_modules[\/](vue|vue-router|pinia|vue-i18n|@vue|@intlify)[\/]/ },
              { name: 'ui-vendor',   test: /node_modules[\/]@vueuse[\/]/ },
              { name: 'http-vendor', test: /node_modules[\/]axios[\/]/ },
            ]
          }
        }
      }
    }
  }
})
