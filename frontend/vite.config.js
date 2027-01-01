import tailwindcss from '@tailwindcss/vite'
import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vitest/config'

// The Laravel stack from compose.yaml listens on port 8080. Override it with CAMPUSCARE_API.
const proxy = {
  '/api': process.env.CAMPUSCARE_API ?? '[http://127.0.0.1:8184](http://127.0.0.1:8184)',
}

export default defineConfig({
  plugins: [vue(), tailwindcss()],
  server: { proxy },
  preview: { proxy },
  test: { environment: 'jsdom', restoreMocks: true },
})
