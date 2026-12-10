import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { google } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/cms.js', 'resources/css/filament/admin/theme.css'],
            refresh: true,
            fonts: [
                // Self-hosted at build time (no Google Fonts request at runtime).
                google('Barlow', { weights: [400, 500, 600, 700, 800] }),
                google('Barlow Condensed', { weights: [700, 800] }),
                google('Barlow Semi Condensed', { weights: [500, 600, 700] }),
                google('IBM Plex Mono', { weights: [400, 500, 600] }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
