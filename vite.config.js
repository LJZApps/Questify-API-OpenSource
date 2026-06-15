import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import ui from '@nuxt/ui/vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        vue(),
        ui({
            inertia: true,
            colorMode: false,
            ui: {
                colors: {
                    primary: 'gold',
                    neutral: 'slate',
                    error: 'ember',
                },
                button: { slots: { base: 'rounded-xl' } },
                input: { slots: { base: 'rounded-xl' } },
                card: { slots: { root: 'rounded-xl' } },
            },
        }),
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
