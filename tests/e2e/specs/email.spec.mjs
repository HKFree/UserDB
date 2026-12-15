// Messages to member 20028 and APs 201/202 go to the local mailbox and the recipients' history.
import { test, expect, personas } from '../fixtures.mjs';

test.use({ persona: personas.soRozvetvena });

function selectedEmails(page) {
    return page.locator('select.ap-recipients').evaluate(select => Array.from(select.selectedOptions, option => option.dataset.contact).sort());
}

test('e-mail z detailu dorazí jedinému členovi se zadaným předmětem a textem', async ({ page, mailbox }) => {
    await page.goto('/uzivatel/show/20028');
    await page.getByRole('button', { name: /(?:^| )E-mail$/ }).click();
    await expect(page.getByLabel('Příjemce', { exact: true })).toHaveValue('demo20028@example.invalid');
    await page.getByLabel('Předmět', { exact: true }).fill('E2E smyšlené oznámení členovi');
    await page.getByLabel('Text', { exact: true }).fill('Dobrý den, toto je test zprávy pro jednoho člena.');
    await page.getByRole('button', { name: 'Odeslat', exact: true }).click();
    await expect(page).toHaveURL(/\/uzivatel\/show\/20028(?:\?|$)/);
    await expect.poll(async () => (await mailbox.received()).length).toBe(1);
    const [mail] = await mailbox.received();
    expect(mail.to).toBe('demo20028@example.invalid');
    expect(mail.subject).toBe('E2E smyšlené oznámení členovi');
    expect(mail.text.trim()).toBe('Dobrý den, toto je test zprávy pro jednoho člena.');
    const history = page.locator('#komunikace');
    await history.locator(':scope > summary').click();
    const latest = history.locator('details').first();
    const summary = latest.locator('summary');
    await expect(summary).toContainText(mail.subject);
    await summary.click();
    await expect(latest).toContainText(mail.to);
    await expect(latest).toContainText(mail.text.trim());
    await expect(latest.locator('.kn-obsah')).toBeVisible();
    expect(mail.headers.cc ?? '').toBe('');
    expect(mail.headers.bcc ?? '').toBe('');
});

test('starší komunikace účastníka se stránkuje po deseti a otevře se u panelu', async ({ page }) => {
    await page.goto('/uzivatel/show/20021');
    const history = page.locator('#komunikace');
    const panelSummary = history.locator(':scope > summary');
    const rows = history.locator('details');
    const summaries = rows.locator('summary');
    await expect(history).toHaveJSProperty('open', false);
    await expect(rows).toHaveCount(10);
    await expect(summaries.first()).toBeHidden();
    const count = panelSummary.locator('small');
    await expect(count).toBeVisible();
    const total = Number.parseInt(await count.innerText(), 10);
    expect(total).toBeGreaterThan(20);
    await panelSummary.press('Enter');
    await expect(history).toHaveJSProperty('open', true);
    await expect(history.locator('details[open]')).toHaveCount(0);
    const firstPage = await summaries.allTextContents();
    await page.keyboard.press('Tab');
    await expect(summaries.first()).toBeFocused();
    await page.keyboard.press('Space');
    await expect(rows.first()).toHaveJSProperty('open', true);
    await history.getByRole('link', { name: 'Starší' }).press('Enter');
    await expect(page).toHaveURL(/stranaKomunikace=2#komunikace$/);
    await expect(history).toContainText(`Strana 2 z ${Math.ceil(total / 10)}`);
    await expect(history).toBeInViewport();
    await expect(history).toHaveJSProperty('open', true);
    await expect(history.locator('details[open]')).toHaveCount(0);
    await expect(summaries).toHaveCount(10);
    expect(await summaries.allTextContents()).not.toEqual(firstPage);
    await history.getByRole('link', { name: 'Novější' }).press('Enter');
    await expect(page).toHaveURL(/#komunikace$/);
    await expect(history).toHaveJSProperty('open', true);
    await expect(summaries).toHaveText(firstPage);
});

test('hromadný e-mail AP dorazí aktivním členům bez syntakticky chybné adresy', async ({ page, mailbox }) => {
    await page.goto('/uzivatel-list/list/201');
    await page.getByRole('button', { name: /(?:^| )E-mail všem$/ }).click();
    const recipients = await selectedEmails(page);
    expect(recipients).toContain('demo20018@example.invalid');
    for (const excluded of ['chyba@@example.invalid', 'demo20020@example.invalid', 'demo20023@example.invalid']) {
        expect(recipients).not.toContain(excluded);
    }
    await page.getByRole('button', { name: /Odebrat Demo Řádný / }).click();
    await page.getByLabel('Předmět', { exact: true }).fill('E2E smyšlené oznámení AP');
    await page.getByLabel('Text', { exact: true }).fill('Test společné zprávy pro Demo hlavní AP.');
    await page.getByRole('button', { name: 'Odeslat', exact: true }).click();
    await expect(page).toHaveURL(/\/uzivatel-list\/list\/201(?:\?|$)/);
    await expect.poll(async () => (await mailbox.received()).length).toBe(1);
    const [mail] = await mailbox.received();
    expect(mail.to).toBe('');
    expect(mail.headers.bcc.split(/,\s*/).sort()).toEqual(recipients.filter(email => email !== 'demo20018@example.invalid'));
    expect(mail.subject).toBe('E2E smyšlené oznámení AP');
    expect(mail.text.trim()).toBe('Test společné zprávy pro Demo hlavní AP.');
});

test('hromadný e-mail AP vynechá plánované, zrušené a smazané členy', async ({ page, mailbox }) => {
    await page.goto('/uzivatel-list/list/202');
    await page.getByRole('button', { name: /(?:^| )E-mail všem$/ }).click();
    const recipients = await selectedEmails(page);
    expect(recipients).toContain('demo20017@example.invalid');
    // Members 20016 (planned), 20019 (cancelled) and 20024 (deleted) belong to this AP too.
    for (const excluded of ['demo20016@example.invalid', 'demo20019@example.invalid', 'demo20024@example.invalid']) {
        expect(recipients).not.toContain(excluded);
    }
    await page.getByLabel('Předmět', { exact: true }).fill('E2E smyšlené oznámení vypnutého AP');
    await page.getByLabel('Text', { exact: true }).fill('Test společné zprávy pro Demo vypnuté AP.');
    await page.getByRole('button', { name: 'Odeslat', exact: true }).click();
    await expect(page).toHaveURL(/\/uzivatel-list\/list\/202(?:\?|$)/);
    await expect.poll(async () => (await mailbox.received()).length).toBe(1);
    const [mail] = await mailbox.received();
    expect(mail.headers.bcc.split(/,\s*/).sort()).toEqual(recipients);
});

// Issue #309: an address flagged in Uzivatel.email_invalid is left out and the manager sees whom.
test('hromadný e-mail AP vynechá adresu označenou jako neplatnou', async ({ page, mailbox }) => {
    await page.goto('/uzivatel-list/list/202');
    await page.getByRole('button', { name: /(?:^| )E-mail všem$/ }).click();
    const recipients = await selectedEmails(page);
    expect(recipients).toContain('demo20017@example.invalid');
    // Member 20025 is an active member of this AP whose address is flagged as invalid.
    expect(recipients).not.toContain('demo20025@example.invalid');
    await expect(page.locator('.alert-warning').filter({ hasText: 'označená jako neplatná' }).getByRole('link'))
        .toHaveAttribute('href', /\/uzivatel\/show\/20025$/);
    await page.getByLabel('Předmět', { exact: true }).fill('E2E smyšlené oznámení bez neplatné adresy');
    await page.getByRole('button', { name: 'Odeslat', exact: true }).click();
    await expect(page).toHaveURL(/\/uzivatel-list\/list\/202(?:\?|$)/);
    await expect.poll(async () => (await mailbox.received()).length).toBe(1);
    const [mail] = await mailbox.received();
    expect(mail.headers.bcc.split(/,\s*/)).not.toContain('demo20025@example.invalid');
});
