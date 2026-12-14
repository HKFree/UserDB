import { test, expect, personas } from '../fixtures.mjs';

test.use({ persona: personas.soRozvetvena });

for (const channel of ['E-mail', 'SMS']) {
    test(`${channel} z AP lze odeslat jen příjemcům vybraným pomocí štítků`, async ({ page, mailbox }) => {
        await page.goto('/uzivatel-list/list/202');
        await page.getByRole('button', { name: new RegExp(channel + ' všem$') }).click();
        const search = page.getByRole('combobox', { name: 'Příjemci' });
        const remove = page.getByRole('button', { name: /^Odebrat Demo / });
        const send = page.getByRole('button', { name: 'Odeslat', exact: true });
        const message = page.getByLabel('Text', { exact: true });
        const contact = channel === 'SMS' ? '000020017' : 'demo20017@example.invalid';
        await expect(remove).toHaveCount(channel === 'SMS' ? 2 : 1);
        await expect(page.locator('.recipient-tag').filter({ hasText: 'Demo Primární' })).toContainText(contact);
        await message.fill('Test výběru příjemců');
        while (await remove.count()) await remove.first().click();
        await send.click();
        const error = page.getByText('Vyberte alespoň jednoho příjemce.', { exact: true });
        await expect(error).toBeVisible();
        await expect(search).toHaveAccessibleDescription('Vyberte alespoň jednoho příjemce.');
        await expect(message).toHaveValue('Test výběru příjemců');
        await expect(remove).toHaveCount(0);
        expect(await mailbox.received()).toHaveLength(0);

        const suggestion = page.getByRole('listbox', { name: 'Návrhy příjemců' }).getByRole('option');
        for (const excluded of ['Řádný', 'Plánovaný', 'Zrušený', 'Smazaný']) {
            await search.fill(excluded);
            await expect(suggestion).toHaveCount(0);
        }
        await search.fill('  primarni  ');
        await expect(suggestion).toHaveCount(1);
        await expect(suggestion).toContainText(contact);
        await suggestion.click();
        await expect(remove).toHaveCount(1);
        await expect(error).toBeHidden();
        await search.fill('primarni');
        await expect(suggestion).toHaveCount(0);
        await search.press('Enter');
        await expect(remove).toHaveCount(1);
        await remove.click();
        await search.fill(contact);
        await search.press(channel === 'SMS' ? 'ArrowUp' : 'ArrowDown');
        await search.press('Enter');
        await expect(remove).toHaveCount(1);
        await expect(search).toHaveValue('');

        const submitted = page.waitForRequest(request => request.method() === 'POST');
        await send.click();
        const values = new URLSearchParams((await submitted).postData());
        expect(values.getAll('prijemci[]')).toEqual(['20017']);
        await expect(page).toHaveURL(/\/uzivatel-list\/list\/202(?:\?|$)/);
        if (channel === 'E-mail') {
            const [mail] = await mailbox.received();
            expect(mail.to).toBe('');
            expect(mail.headers.bcc).toBe(contact);
        } else {
            // Flox has no SMS gateway. The presenter test checks the actual call on a recording sender.
            await expect(page.getByText(/SMS nebyla odeslána/)).toBeVisible();
        }
    });
}
