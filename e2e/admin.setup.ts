import { test as setup } from './csp-guard';
import { SESSION_KEYS, identity, sessionPath, signIn } from './admin';

for (const key of SESSION_KEYS) {
    setup(`sign in ${key}`, async ({ page }) => {
        await signIn(page, identity(key));
        await page.context().storageState({ path: sessionPath(key) });
    });
}
