import { test, expect, personas } from '../fixtures.mjs';

test.use({ persona: personas.so });

test('správce z cizího detailu změní jen vlastní heslo a zůstane přihlášený', async ({ page, mailbox }) => {
    await page.goto('/uzivatel/show/20063');
    const account = page.locator('.navbar-account');
    const open = async () => {
        await account.locator('.dropdown-toggle').click();
        await account.getByRole('link', { name: 'Změnit heslo' }).click();
    };
    await open();
    await expect(page.locator('.main')).toContainText('UID 20002');
    await page.getByRole('link', { name: 'Zrušit' }).click();
    await expect(page.getByRole('heading', { name: 'Změnit heslo' })).toHaveCount(0);
    expect(await mailbox.received()).toHaveLength(0);

    await open();
    const current = page.getByLabel('Současné heslo', { exact: true });
    const password = page.getByLabel('Nové heslo', { exact: true });
    const confirmation = page.getByLabel('Nové heslo znovu', { exact: true });
    const submit = page.getByRole('button', { name: 'Změnit heslo', exact: true });
    for (const tooLong of ['ř'.repeat(51), ' '.repeat(51)]) {
        await current.fill('demo-only');
        await password.fill(tooLong);
        await confirmation.fill(tooLong);
        await expect(password).toHaveValue(tooLong);
        await submit.click();
        await expect(password).toHaveValue('');
        await expect(page.getByRole('alert')).toContainText('12 až 50');
        expect(await mailbox.received()).toHaveLength(0);
    }

    for (const field of [current, password, confirmation]) {
        const value = field === current ? 'demo-only' : 'Nové demo heslo';
        await field.fill(value);
        await field.press('Tab');
        await page.keyboard.press('Space');
        await expect(field).toHaveAttribute('type', 'text');
        await expect(field).toHaveValue(value);
        await page.keyboard.press('Enter');
        await expect(field).toHaveAttribute('type', 'password');
    }
    await submit.click();
    await expect(page.locator('.alert-success')).toContainText('Heslo bylo úspěšně změněno. Změna se do ostatních služeb HKFree promítne s krátkým zpožděním.');
    await expect(account).toContainText('(20002)');
    const messages = await mailbox.received();
    expect(messages).toHaveLength(1);
    expect(messages[0].to).toBe('demo20002@example.invalid');
});
