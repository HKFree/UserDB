import { test, expect, personas } from '../fixtures.mjs';

test('ruční kontakt se uloží s autorem i při zpětném zápisu a nic neodešle', async ({ page, mailbox }) => {
    // Demo účastník 20021 má víc než deset záznamů novějších než datum zpětného zápisu.
    await page.goto('/uzivatel/show/20021');
    const history = page.locator('#komunikace');
    const add = page.getByRole('button', { name: 'Zapsat kontakt' });
    const dialog = page.getByRole('dialog', { name: /Zapsat kontakt/ });
    await expect(history).toHaveJSProperty('open', false);
    await expect(add).toBeVisible();
    await add.press('Enter');
    await expect(dialog.getByLabel('Kdy kontakt proběhl')).not.toHaveValue('');
    await page.keyboard.press('Escape');
    await expect(add).toBeFocused();
    await add.click();
    await dialog.getByText('Chat', { exact: true }).click();
    await dialog.getByLabel('Kdy kontakt proběhl').fill('2025-02-03T08:05');
    await dialog.getByLabel('Název').fill('  Kontrola spoje  ');
    await dialog.getByLabel('Poznámka').fill('  Zkontrolujeme kabel.  ');
    await dialog.getByRole('button', { name: 'Uložit záznam' }).click();
    await expect(page).toHaveURL(url =>
        Number(url.searchParams.get('stranaKomunikace')) > 1 && /^#kontakt-\d+$/.test(url.hash)
    );
    await expect(history).toHaveJSProperty('open', true);
    await expect(history.locator('details[open]')).toHaveCount(1);
    const saved = history.locator('details[open]:target');
    await expect(saved).toBeInViewport();
    await expect(saved.locator('.kn-obsah')).toHaveText('Zkontrolujeme kabel.');
    await expect(saved).toContainText('03. 02. 2025');
    await expect(saved).toContainText('Chat');
    await expect(saved).toContainText('Ručně');
    await expect(saved).toContainText('tester (1)');
    await page.reload();
    await expect(saved.locator('.kn-obsah')).toBeVisible();
    expect(await mailbox.received()).toHaveLength(0);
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
