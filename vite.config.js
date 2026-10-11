import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import hydroboxCascade from './scripts/tailwind-v3-cascade';

export default defineConfig({
    plugins: [
        tailwindcss(),
        hydroboxCascade(),
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
});
