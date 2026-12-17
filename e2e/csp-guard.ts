import { test as base, expect, type BrowserContext } from '@playwright/test';

/**
 * Content-Security-Policy guard shared by every spec.
 *
 * Agovena allows scripts by per-response nonce only. A script tag without the nonce, an inline
 * event handler (onclick=...) or a third-party script the page did not allow is blocked by the
 * browser, so the feature silently stops working. Each test therefore fails when any page in its
 * browser context reports a violation: through the `securitypolicyviolation` event (reported from
 * an init script, also inside frames) and through Chrome's own console message.
 */
export async function collectCspViolations(context: BrowserContext): Promise<string[]> {
    const violations: string[] = [];

    await context.addInitScript(() => {
        document.addEventListener('securitypolicyviolation', event => {
            console.error(
                `[csp-violation] ${event.effectiveDirective} blocked ${event.blockedURI || 'inline'}`
                + ` (${event.sourceFile || document.location.href}:${event.lineNumber})`,
            );
        });
    });

    context.on('console', message => {
        const text = message.text();
        if (text.startsWith('[csp-violation]') || text.includes('Content Security Policy')) {
            violations.push(`${text} (${message.location().url})`);
        }
    });

    return violations;
}

export const test = base.extend<{ cspGuard: void }>({
    cspGuard: [
        async ({ context }, use) => {
            const violations = await collectCspViolations(context);

            await use();

            expect(violations, 'A page violated the Content-Security-Policy').toEqual([]);
        },
        { auto: true },
    ],
});

export { expect };
