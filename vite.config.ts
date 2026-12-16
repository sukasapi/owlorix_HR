import inertia from '@inertiajs/vite';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { realpathSync } from 'node:fs';
import { resolve } from 'node:path';
import { defineConfig } from 'vite';

// An editor terminal on Windows can start in `c:\...` while modules resolve to `C:\...`. The same file then counts as
// two, the build ships React twice, and every page stays blank without a build error.
const root = realpathSync.native(__dirname);
process.chdir(root);

export default defineConfig({
    root,
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
        }),
        // Shared hosting cannot run a Node process, so no server-side rendering.
        inertia({ ssr: false }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@': resolve(root, 'resources/js'),
            'ziggy-js': resolve(root, 'node_modules/ziggy-js'),
        },
    },
});
