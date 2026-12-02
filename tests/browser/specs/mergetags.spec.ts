import { editorBody, expect, menuItem, openRecord, saveAndGetPostedBody, test, toolbarButton } from './support';

// The mergetags plugin: a dropdown, with a sub-menu, that inserts tag text as-is.

test('the merge tags dropdown inserts tag text, also from a sub-menu', async ({ page }) => {
    await openRecord(page, 'Mergetag record');

    await editorBody(page).locator('p').click();
    await page.keyboard.press('End');
    await page.keyboard.type(' ');

    await expect(toolbarButton(page, 'Merge tags')).toBeVisible();
    await toolbarButton(page, 'Merge tags').click();
    await menuItem(page, 'First name').click();
    await expect(editorBody(page)).toContainText('Hi {$Recipient.FirstName|there}');

    await toolbarButton(page, 'Merge tags').click();
    await menuItem(page, 'Links').click();
    await menuItem(page, 'Unsubscribe link').click();
    await expect(editorBody(page)).toContainText('{$UnsubscribeLink}');

    const posted = await saveAndGetPostedBody(page);
    expect(posted).toContain('{$Recipient.FirstName|there}');
    expect(posted).toContain('{$UnsubscribeLink}');
});
