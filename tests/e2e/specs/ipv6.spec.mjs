import { test, expect, personas } from '../fixtures.mjs';

test.use({ persona: personas.so });

test('Správce navrhne volný prefix členovi a najde jej v přehledu AP', async ({ page }) => {
    await page.goto('/uzivatel/edit/20063');
    await page.getByRole('button', { name: 'Přidat volný /56' }).click();
    const prefix = '2001:db8:910:400::/56';
    await expect(page.getByLabel('IPv6 prefix /56', { exact: true })).toHaveValue(prefix);
    await page.locator('input[name="save"]').last().click();
    await expect(page).toHaveURL(/\/uzivatel\/show\/20063/);
    await expect(page.getByRole('cell', { name: prefix, exact: true })).toBeVisible();

    await page.goto('/ap/show/200');
    await page.getByRole('row').filter({ hasText: '2001:db8:910::/48' }).getByRole('link', { name: 'Přehled bloků' }).click();
    const block = page.getByRole('row').filter({ hasText: prefix });
    await expect(block.getByText('obsazený', { exact: true })).toBeVisible();
    await expect(block.getByRole('link', { name: /20063/ })).toHaveAttribute('href', '/uzivatel/show/20063');
});

async function projdiPlan(page, width) {
    await page.goto('/ipv6/plan');
    const frame = page.getByRole('region', { name: 'Adresní plán IPv6' });
    const row = frame.getByRole('row').filter({ hasText: '2001:db8:c00::/40' });
    await expect(row).toContainText('dělený na /44, 3 / 16');
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    if (width === 375) {
        await frame.focus();
        await page.keyboard.press('ArrowRight');
        await expect.poll(() => frame.evaluate(node => node.scrollLeft)).toBeGreaterThan(0);
    }
    await row.getByRole('link', { name: 'Rozdělení' }).click();
    await expect(page).toHaveURL(url => url.pathname === '/ipv6/blok' && url.searchParams.get('prefix') === '2001:db8:c00::/40');
    const tiles = page.locator('.ipv6-tile');
    await expect(tiles).toHaveCount(16);
    const columns = await tiles.evaluateAll(nodes => new Set(nodes.map(node => node.getBoundingClientRect().left)).size);
    expect(columns).toBe(width === 375 ? 2 : 4);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    const tile = tiles.filter({ hasText: '2001:db8:c10::/44' });
    await expect(tile).toContainText('1 / 16 subnetů /48');
    await tile.getByRole('link', { name: 'Přehled bloků' }).click();
    await expect(page).toHaveURL(/\/ipv6\/prehled\/38002$/);
    const blocks = page.getByRole('region', { name: 'Bloky IPv6' });
    await expect(blocks.locator('tbody tr')).toHaveCount(16);
    await expect(blocks.getByRole('row').filter({ hasText: '2001:db8:c13::/48' })).toContainText('obsazený');
}

test('Adresní plán, rozdělení a přehled /44 při 1280 px', async ({ page }) => {
    await projdiPlan(page, 1280);
});

test.describe('Přehled na telefonu', () => {
    test.use({
        viewport: { width: 375, height: 812 }, hasTouch: true, isMobile: true,
        userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148',
    });

    test('Adresní plán, rozdělení a přehled /44 při 375 px', async ({ page }) => {
        await projdiPlan(page, 375);
    });

    test('Klávesnice posouvá přímo pojmenovaný rám s bloky', async ({ page }) => {
        await page.goto('/ipv6/prehled/37603');
        const frame = page.getByRole('region', { name: 'Bloky IPv6' });
        await expect(frame.locator('tbody tr')).toHaveCount(256);
        await frame.focus();
        await page.keyboard.press('ArrowRight');
        await expect.poll(() => frame.evaluate(node => node.scrollLeft)).toBeGreaterThan(0);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(375);
    });
});
