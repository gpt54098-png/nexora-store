import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

/**
 * Static storefront demo for Cloudflare Pages: the same React store, built with
 * VITE_DEMO=1 so the API calls are answered in the browser instead of by Laravel.
 */
export default defineConfig({
  plugins: [react()],
  base: '/',
  define: {
    'import.meta.env.VITE_DEMO': JSON.stringify('1'),
  },
  build: {
    outDir: '../demo-dist',
    emptyOutDir: true,
    rollupOptions: {
      input: { main: 'demo.html' },
    },
  },
});
