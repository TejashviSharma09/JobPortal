import { fileURLToPath, URL } from 'node:url'
import { defineConfig, loadEnv } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  const target = env.LARAVEL_DEV_ORIGIN || 'http://localhost:8000'
  return {
    plugins: [react(), tailwindcss()],
    resolve: { alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) } },
    build: {
      cssCodeSplit: false,
      rollupOptions: {
        output: {
          entryFileNames: 'assets/app.js',
          assetFileNames: (asset) =>
            asset.names.some((name) => name.endsWith('.css'))
              ? 'assets/app.css'
              : 'assets/[name]-[hash][extname]',
          manualChunks(id) {
            if (id.includes('/node_modules/')) {
              if (/\/node_modules\/(react|react-dom|react-router|scheduler)\//.test(id))
                return 'react-core'
              if (id.includes('/node_modules/zod/')) return 'validation'
            }
          },
        },
      },
    },
    server: {
      port: 5173,
      proxy: Object.fromEntries(
        ['/api', '/sanctum', '/spa-auth', '/broadcasting/auth'].map((path) => [
          path,
          { target, changeOrigin: true },
        ]),
      ),
    },
  }
})
