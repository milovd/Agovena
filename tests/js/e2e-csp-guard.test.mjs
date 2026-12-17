import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { test } from 'node:test';

// Every browser spec runs under the Content-Security-Policy guard (e2e/csp-guard.ts), so none may
// take `test` straight from @playwright/test. csp.spec.ts imports it once, renamed, to prove the guard.
test('browser specs take test from the CSP guard', () => {
    const offenders = readdirSync('e2e')
        .filter((file) => /\.ts$/.test(file) && file !== 'csp-guard.ts')
        .filter((file) => {
            const source = readFileSync(`e2e/${file}`, 'utf8');
            const imports = [...source.matchAll(/import \{([^}]*)\} from '@playwright\/test'/g)].flatMap((match) => match[1].split(','));

            return imports.map((name) => name.trim()).some((name) => name === 'test' || (name.startsWith('test as ') && file !== 'csp.spec.ts'));
        });

    assert.deepEqual(offenders, []);
});
