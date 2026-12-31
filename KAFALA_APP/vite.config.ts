/// <reference types="vitest/config" />
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const mirageRoot = path.resolve(__dirname, '../DESIGN_SYSTEM/PACKAGES/REACT');

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
        }),
        react(),
    ],
    resolve: {
        alias: {
            '@': path.resolve(__dirname, 'resources/js'),
            '@mirage': mirageRoot,
            react: path.resolve(__dirname, 'node_modules/react'),
            'react-dom': path.resolve(__dirname, 'node_modules/react-dom'),
            'lucide-react': path.resolve(__dirname, 'node_modules/lucide-react'),
            clsx: path.resolve(__dirname, 'node_modules/clsx'),
            'tailwind-merge': path.resolve(__dirname, 'node_modules/tailwind-merge'),
        },
        dedupe: ['react', 'react-dom', 'lucide-react', 'clsx', 'tailwind-merge'],
    },
    server: {
        fs: {
            allow: ['..'],
        },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
    test: {
        globals: true,
        environment: 'jsdom',
        setupFiles: './resources/js/test/setup.ts',
        include: ['resources/js/**/*.test.{ts,tsx}'],
    },
});
