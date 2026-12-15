import { test, expect, personas } from '../fixtures.mjs';

function communication(page) {
    const history = page.locator('#komunikace');
    return {
        history,
        panel: history.locator('details.log-panel'),
        header: history.locator('.log-panel > summary'),
        messages: history.locator('.kn-zprava'),
        add: history.getByRole('button', { name: 'Zapsat kontakt' }),
        dialog: page.getByRole('dialog', { name: /Zapsat kontakt/ }),
    };
}

test('sekce Komunikace je po načtení sbalená a ovládá se myší i klávesnicí', async ({ page }) => {
    await page.goto('/uzivatel/show/20021');
    const { history, panel, header, messages, add, dialog } = communication(page);
    await expect(page.getByRole('region', { name: 'Komunikace', exact: true })).toBeVisible();
    await expect(panel).not.toHaveAttribute('open');
    await expect(header).toHaveText(/^\s*Komunikace\s+\d+ záznamů\s*$/);
    await expect(messages.first()).toBeHidden();
    await header.click();
    await expect(messages).toHaveCount(10);
    await expect(messages.first()).toBeVisible();
    await expect(history.locator('.kn-zprava[open]')).toHaveCount(0);
    await expect(history.locator('.kn-detail').first()).toBeHidden();
    await messages.first().locator('summary').click();
    await expect(messages.first()).toHaveAttribute('open', '');
    await header.click();
    await expect(panel).not.toHaveAttribute('open');
    await header.click();
    await expect(history.locator('.kn-zprava[open]')).toHaveCount(0);
    await header.click();
    await expect(panel).not.toHaveAttribute('open');

    await add.focus();
    await page.keyboard.press('Tab');
    await expect(header).toBeFocused();
    await expect(header).toHaveCSS('outline-style', 'solid');
    for (const key of ['Enter', 'Space']) {
        await page.keyboard.press(key);
        await expect(panel).toHaveAttribute('open', '');
        await page.keyboard.press(key);
        await expect(panel).not.toHaveAttribute('open');
    }
    await page.keyboard.press('Shift+Tab');
    await expect(add).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(dialog).toBeVisible();
    await expect(panel).not.toHaveAttribute('open');
});

test('ruční kontakt zapsaný u sbalené sekce se uloží s autorem i zpětně a nic neodešle', async ({ page, mailbox }) => {
    await page.goto('/uzivatel/show/20017');
    const { history, panel, add, dialog } = communication(page);
    await add.click();
    await expect(dialog).toBeVisible();
    await expect(panel).not.toHaveAttribute('open');
    await expect(dialog.getByLabel('Kdy kontakt proběhl')).not.toHaveValue('');
    await page.keyboard.press('Escape');
    await expect(add).toBeFocused();
    await add.click();
    await dialog.getByText('Chat', { exact: true }).click();
    await dialog.getByLabel('Kdy kontakt proběhl').fill('2025-02-03T08:05');
    await dialog.getByLabel('Název').fill('  Kontrola spoje  ');
    await dialog.getByLabel('Poznámka').fill('  Zkontrolujeme kabel.  ');
    await dialog.getByRole('button', { name: 'Uložit záznam' }).click();
    await expect(page).toHaveURL(/#kontakt-\d+$/);
    await expect(panel).toHaveAttribute('open', '');
    const saved = history.locator('.kn-zprava[open]');
    await expect(saved).toHaveCount(1);
    await expect(saved).toContainText('Zkontrolujeme kabel.');
    await expect(saved).toBeInViewport();
    await expect(saved).toContainText('03. 02. 2025');
    await expect(saved).toContainText('Chat');
    await expect(saved).toContainText('Ručně');
    await expect(saved).toContainText('tester (1)');
    await page.reload();
    await expect(saved).toBeVisible();
    expect(await mailbox.received()).toHaveLength(0);
});

test('chyba v zápisu kontaktu u sbalené sekce znovu ukáže okno s hláškou', async ({ page }) => {
    await page.goto('/uzivatel/show/20017');
    const { panel, add, dialog } = communication(page);
    await add.click();
    // Pole s časem nabídne nejvýše současný čas, budoucí čas proto pošleme mimo jeho omezení.
    await dialog.getByLabel('Kdy kontakt proběhl').evaluate(input => {
        input.removeAttribute('max');
        input.value = '2099-12-31T23:59';
    });
    await dialog.getByLabel('Poznámka').fill('Domluva na příští rok.');
    await dialog.getByRole('button', { name: 'Uložit záznam' }).click();
    await expect(dialog.getByRole('alert')).toContainText('Kontakt nemůže být v budoucnosti.');
    await expect(dialog).toBeVisible();
    await expect(panel).not.toHaveAttribute('open');
});

test('rychlejší hodiny zařízení neposunou výchozí čas do budoucnosti', async ({ page }) => {
    await page.clock.setFixedTime(new Date('2099-05-04T09:10:00Z'));
    await page.goto('/uzivatel/show/20017#komunikace');
    await page.getByRole('button', { name: 'Zapsat kontakt' }).click();
    const time = page.getByLabel('Kdy kontakt proběhl');
    const value = await time.inputValue();
    expect(value).toMatch(/^20\d{2}-\d{2}-\d{2}T\d{2}:\d{2}$/);
    expect(value).not.toContain('2099');
    await expect(time).toHaveAttribute('max', value);
});

test.describe('mimo vlastní oblast', () => {
    test.use({ persona: personas.so });
    test('detail nenabídne zápis kontaktu', async ({ page }) => {
        await page.goto('/uzivatel/show/20021');
        await expect(page.locator('#komunikace, #kontakt-okno')).toHaveCount(0);
    });
});
