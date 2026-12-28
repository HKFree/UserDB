import { test, expect, personas } from '../fixtures.mjs';

test.use({ persona: personas.so });

// An address inside the subnet of AP 200 that the demo data give to nobody.
const address = '192.0.2.201';
const purpose = 'E2E server dohledu sítě';

async function search(page, text) {
    const field = page.getByRole('combobox', { name: 'Hledat', exact: true });
    await field.fill(text);
    await field.press('Enter');
}

test('neevidovanou IP adresu jde z hledání zapsat do evidence, znovu najít a smazat', async ({ page }) => {
    await page.goto('/');
    await search(page, address);

    await expect(page).toHaveURL(new RegExp(`/uzivatel-list/listall\\?search=${address.replaceAll('.', '\\.')}$`));
    const notice = page.locator('.ip-neevidovana');
    await expect(notice).toContainText(`IP adresa ${address} není v UserDB evidovaná.`);
    await expect(notice).toContainText('Spadá do subnetu 192.0.2.0/24 (Demo úplná /24) na AP Demo malé AP.');
    await expect(notice.getByRole('link', { name: 'Demo malé AP' })).toHaveAttribute('href', '/ap/show/200');

    await notice.getByRole('button', { name: 'Zapsat do evidence dalších IP adres' }).click();
    await expect(page).toHaveURL(/\/dalsi-ip\/edit\?ip=192\.0\.2\.201$/);
    await expect(page.getByLabel('IP adresa')).toHaveValue(address);
    await page.getByLabel('Účel').fill(`  ${purpose} `);
    await page.getByRole('button', { name: 'Uložit' }).click();

    await expect(page).toHaveURL(url => url.pathname === '/dalsi-ip/');
    await expect(page.locator('.alert-success')).toHaveText(`IP adresa ${address} je zapsaná v evidenci.`);
    const record = page.locator('.grido tbody tr').filter({ hasText: address });
    await expect(record).toContainText(purpose);
    await expect(record).toContainText('demo20002');

    // The same search now opens the registry with this record only.
    await search(page, address);
    await expect(page).toHaveURL(url => url.pathname === '/dalsi-ip/' && url.searchParams.get('search') === address);
    const rows = page.locator('.grido tbody tr');
    await expect(rows).toHaveCount(1);
    await expect(rows).toContainText(purpose);
    await expect(page.getByRole('button', { name: 'Zrušit hledání' })).toHaveAttribute('href', '/dalsi-ip/');

    await rows.getByRole('link', { name: 'Smazat' }).click();
    await expect(page).toHaveURL(/\/dalsi-ip\/delete\/\d+$/);
    await expect(page.locator('.dalsi-ip-detail')).toContainText(address);
    await expect(page.locator('.dalsi-ip-detail')).toContainText(purpose);
    await page.getByRole('button', { name: 'Smazat' }).click();

    await expect(page).toHaveURL(url => url.pathname === '/dalsi-ip/' && url.searchParams.has('search') === false);
    await expect(page.locator('.alert-success')).toHaveText(`IP adresa ${address} je z evidence smazaná.`);
    await expect(page.locator('.grido tbody tr').filter({ hasText: address })).toHaveCount(0);
    // The records of the demo data stay, sorted by the numeric value of the address.
    await expect(page.locator('.grido tbody td.grid-cell-ip_adresa')).toHaveText(['192.0.2.50', '192.0.2.100', '198.51.100.60', '198.51.100.254']);

    await search(page, address);
    await expect(page.locator('.ip-neevidovana')).toContainText(`IP adresa ${address} není v UserDB evidovaná.`);
});

test('bez práva úprav je evidence jen ke čtení a hledání zapsání nenabízí', async ({ page, signInAs }) => {
    await signInAs(personas.druzstevnik);
    await page.goto('/dalsi-ip/');

    await expect(page.getByRole('heading', { name: 'Evidence dalších IP adres' })).toBeVisible();
    await expect(page.locator('.grido tbody tr')).toHaveCount(4);
    await expect(page.locator('.main').getByRole('button', { name: 'Přidat IP adresu' })).toHaveCount(0);
    await expect(page.locator('.grido').getByRole('link', { name: /Upravit|Smazat/ })).toHaveCount(0);

    await search(page, address);
    const notice = page.locator('.ip-neevidovana');
    await expect(notice).toContainText(`IP adresa ${address} není v UserDB evidovaná.`);
    await expect(notice.getByRole('button')).toHaveCount(0);
});
