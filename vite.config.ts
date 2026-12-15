import { fileURLToPath, URL } from 'node:url';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { VitePWA } from 'vite-plugin-pwa';
import { defineConfig } from 'vitest/config';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
        }),
        VitePWA({
            strategies: 'injectManifest',
            srcDir: 'resources/js/offline',
            filename: 'sw.ts',
            injectRegister: false,
            manifest: {
                name: 'Ductworkos',
                short_name: 'Ductworkos',
                description: 'Field work for HVAC companies.',
                start_url: '/app/my-day',
                scope: '/',
                display: 'standalone',
                theme_color: '#011441',
                background_color: '#f7f8fa',
                icons: [
                    { src: '/icons/icon-192.png', sizes: '192x192', type: 'image/png', purpose: 'any' },
                    { src: '/icons/icon-512.png', sizes: '512x512', type: 'image/png', purpose: 'any' },
                    { src: '/icons/icon-maskable.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
                ],
            },
            injectManifest: {
                globPatterns: ['**/*.{js,css,woff,woff2,png,svg,ico}'],
                globIgnores: ['sw.js', 'sw.mjs', 'worker.js'],
                manifestTransforms: [
                    (entries) => {
                        const seen = new Set<string>();
                        const manifest = entries.flatMap((entry) => {
                            const url = entry.url.startsWith('/build/')
                                ? entry.url
                                : `/build/${entry.url.replace(/^\//, '')}`;

                            if (seen.has(url)) {
                                return [];
                            }

                            seen.add(url);

                            return [{ ...entry, url }];
                        });

                        return { manifest };
                    },
                ],
            },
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
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
    test: {
        environment: 'node',
        include: ['resources/js/**/*.test.ts'],
    },
});
