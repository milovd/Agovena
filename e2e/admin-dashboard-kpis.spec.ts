import { expect, type Page } from '@playwright/test';
import { guardedAdminTest, livewireUpdate } from './admin';

// The KPI row at the top of the dashboard: four cards, each one a link, following the chart period.
// Nothing here changes data, so the other specs keep the orders and customers they rely on.
const test = guardedAdminTest('owner-dashboard');

const LABELS = ['Paid revenue', 'Orders', 'New customers', 'Awaiting payment'];

async function openDashboard(page: Page) {
    await page.goto('/admin');
    await expect(page.locator('.ag-kpi')).toHaveCount(4);
}

test('the row has the four fixed cards in order, without icon tiles or view-details links', async ({ page }) => {
    await openDashboard(page);

    const labels = await page.locator('.ag-kpi .ag-kpi__label').allTextContents();
    expect(labels.map(label => label.trim())).toEqual(LABELS);
    await expect(page.locator('.ag-kpi .ag-icon-tile')).toHaveCount(0);
    await expect(page.locator('.ag-kpi').getByText('View details')).toHaveCount(0);

    // Every mini visual has a text alternative in its own card, and the visual itself is hidden from assistive tech.
    for (const card of await page.locator('.ag-kpi').all()) {
        await expect(card.locator('[data-kpi-summary]')).not.toHaveText('');
        for (const svg of await card.locator('svg.ag-kpi__svg, svg.ag-kpi__age-bar').all()) {
            await expect(svg).toHaveAttribute('aria-hidden', 'true');
        }
    }
});

test('label, value and comparison sit on the same lines in all four cards at desktop width', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await openDashboard(page);

    for (const part of ['.ag-kpi__label', '.ag-kpi__value', '.ag-kpi__compare', '.ag-kpi__visual']) {
        const tops = await page.locator(`.ag-kpi ${part}`).evaluateAll(nodes => nodes.map(node => Math.round(node.getBoundingClientRect().top)));
        expect(new Set(tops).size, `${part} tops: ${tops.join(', ')}`).toBe(1);
    }

    const rows = await page.locator('.ag-kpi').evaluateAll(nodes => nodes.map(node => Math.round(node.getBoundingClientRect().top)));
    expect(new Set(rows).size).toBe(1);
});

test('the whole card is the link and each card opens its own list', async ({ page }) => {
    const targets: Array<[string, RegExp, string | null]> = [
        ['Orders', /\/admin\/orders$/, null],
        ['Paid revenue', /\/admin\/orders\?status=paid$/, 'Paid'],
        ['Awaiting payment', /\/admin\/orders\?status=awaiting_payment$/, 'Awaiting payment'],
        ['New customers', /\/admin\/customers$/, null],
    ];

    for (const [label, url, status] of targets) {
        await openDashboard(page);
        const card = page.locator('.ag-kpi').filter({ has: page.getByRole('link', { name: label, exact: true }) });
        // A real mouse click on the value, which is plain text outside the link: the stretched link covers the card.
        const box = await card.locator('.ag-kpi__value').boundingBox();
        expect(box, label).not.toBeNull();
        await page.mouse.click(box!.x + 4, box!.y + box!.height / 2);

        await expect(page, label).toHaveURL(url);
        if (status) {
            await expect(page.getByLabel('Status')).toHaveValue(/.+/);
            await expect(page.getByLabel('Status').locator('option:checked')).toHaveText(status);
        }
    }
});

test('a card is reached and followed with the keyboard', async ({ page }) => {
    await openDashboard(page);

    const link = page.getByRole('link', { name: 'Orders', exact: true });
    await link.focus();
    await expect(link).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/admin\/orders$/);
});

test('the cards follow the chart period and name what they compare with', async ({ page }) => {
    await openDashboard(page);
    const row = page.locator('.ag-kpis');

    await expect(row.getByText('vs previous 14 days')).toHaveCount(3);

    await livewireUpdate(page, () => page.getByRole('button', { name: '7 days', exact: true }).click());
    await expect(row.getByText('vs previous 7 days')).toHaveCount(3);

    await livewireUpdate(page, () => page.getByRole('button', { name: 'This month', exact: true }).click());
    await expect(row.getByText(/^vs [A-Z][a-z]{2} \d{1,2}( to \d{1,2})?$/)).toHaveCount(3);

    await livewireUpdate(page, () => page.getByRole('button', { name: '90 days', exact: true }).click());
    await expect(row.getByText('vs previous 90 days')).toHaveCount(3);

    // Awaiting payment is a standing figure: it never mentions a period.
    await expect(page.locator('.ag-kpi--awaiting')).not.toContainText('vs ');
    await expect(page.locator('.ag-kpi--awaiting')).toContainText(/open now|Nothing to collect/);
});

test('on a phone the cards stack, with the figures left and the visual right, without sideways scrolling', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 900 });
    await openDashboard(page);

    const boxes = await page.locator('.ag-kpi').evaluateAll(nodes => nodes.map(node => {
        const rect = node.getBoundingClientRect();
        const value = node.querySelector('.ag-kpi__value')!.getBoundingClientRect();
        const visual = node.querySelector('.ag-kpi__visual')!.getBoundingClientRect();

        return { x: Math.round(rect.x), top: rect.top, width: Math.round(rect.width), valueLeft: value.left, visualLeft: visual.left };
    }));
    expect(new Set(boxes.map(box => box.x)).size).toBe(1);
    expect(boxes.every((box, index) => index === 0 || box.top > boxes[index - 1].top)).toBe(true);
    expect(boxes.every(box => box.visualLeft > box.valueLeft + 100)).toBe(true);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
});
