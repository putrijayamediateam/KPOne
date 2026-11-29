import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import path from 'node:path';
import { defineConfig } from 'vite';

export default defineConfig({
    root: path.resolve(__dirname, '..'),
    plugins: [tailwindcss(), vue()],
    resolve: { alias: { '@': path.resolve(__dirname, '../resources/js') } },
    server: { port: 5199, strictPort: true, fs: { strict: false } },
});
