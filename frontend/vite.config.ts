import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// The dashboard is built into Laravel's public/app so one server serves both.
export default defineConfig({
  plugins: [react()],
  base: '/app/',
  build: {
    outDir: '../public/app',
    emptyOutDir: true,
  },
  server: {
    port: 5173,
    proxy: {
      '/api': 'http://127.0.0.1:8000',
    },
  },
});
