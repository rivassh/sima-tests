import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'
import vue from '@vitejs/plugin-vue'

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
            ],
            refresh: ['resources/js/**/*.vue', 'resources/**/*.blade.php'],
        }),
        vue(),
    ],
    server: {
        host: true,
        hmr: {
            protocol: 'ws',
            host: 'localhost',
        },
    },
    resolve: {
        alias: {
            '@': '/resources/js',
        },
    },
    build: {
        target: ['es2022', 'chrome89'],
        cssMinify: false,
        rollupOptions: {
          output: {
            entryFileNames: 'assets/[name].[contenthash].js',
            chunkFileNames: 'assets/[name].[contenthash].js',
            assetFileNames: 'assets/[name].[contenthash].[ext]',
          },
        },
    },
})