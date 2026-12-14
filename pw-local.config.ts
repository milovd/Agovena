import base from './playwright.config';
const exe = '/opt/hermes/tools/chromium-1254/chrome-linux64/chrome';
export default {
    ...base,
    webServer: { command: 'cd public && exec php -S 127.0.0.1:8391 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php', url: 'http://127.0.0.1:8391', reuseExistingServer: false, timeout: 120_000 },
    projects: (base.projects ?? []).map((p: any) => ({ ...p, use: { ...(p.use ?? {}), launchOptions: { executablePath: exe } } })),
};
