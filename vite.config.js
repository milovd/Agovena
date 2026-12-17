import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { existsSync, readdirSync } from 'node:fs';
import { join } from 'node:path';

// Every Theme under themes/<id>/ ships its own CSS entries. The Default Theme is always
// listed; copies made with `php artisan agovena:make-theme <id>` are picked up here
// at config time so a new Theme builds without editing this file.
function themeEntries() {
    const entries = [];
    const themesRoot = 'themes';

    if (!existsSync(themesRoot)) {
        return entries;
    }

    for (const dir of readdirSync(themesRoot, { withFileTypes: true })) {
        if (!dir.isDirectory()) {
            continue;
        }

        for (const file of ['theme.css', 'admin.css']) {
            if (existsSync(join(themesRoot, dir.name, 'resources', 'css', file))) {
                entries.push(`${themesRoot}/${dir.name}/resources/css/${file}`);
            }
        }
    }

    return entries.sort((a, b) => {
        // Keep Default first so its position in the manifest stays stable.
        const aDefault = a.startsWith('themes/default/');
        const bDefault = b.startsWith('themes/default/');
        if (aDefault !== bDefault) {
            return aDefault ? -1 : 1;
        }

        return a.localeCompare(b);
    });
}

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/admin.css',
                'resources/css/installer.css',
                ...themeEntries(),
                'resources/js/admin.js',
                'resources/js/alpine.js',
                'resources/js/installer.js',
                'resources/js/storefront.js',
            ],
            refresh: true,
        }),
    ],
    server: {
        host: '127.0.0.1',
        strictPort: true,
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
