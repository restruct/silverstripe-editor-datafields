import {
    chooseOption, editorBody, expect, menuItem, openRecord, placeholder, savedContent, saveAndGetPostedBody,
    test, toolbarButton,
} from './support';

// The datafields plugin in a CMS edit form: stored template tags show as non-editable placeholders with their
// sample values, the toolbar inserts new ones, static and dynamic values fill them in, and the saved HTML has
// template tags again. The editor config is a copy of 'cms', so these run against Silverstripe's own
// restrictive valid_elements (a span may carry class|align|style only, until apply_datafields_base adds
// data-datafield).

test('stored tags show as non-editable placeholders with their (static) values', async ({ page }) => {
    await openRecord(page, 'Static record');

    // static value from data-datafields-static-tokenvalues wins over the configured sample value
    await expect(placeholder(page, 'Contact.FirstName')).toHaveText('Anna');
    // no static value: the configured sample value
    await expect(placeholder(page, 'Contact.FullName')).toHaveText('Full name');

    for (const field of ['Contact.FirstName', 'Contact.FullName']) {
        const span = placeholder(page, field);
        await expect(span).toHaveClass(/mceNonEditable/);
        // TinyMCE's core makes the class non-editable
        await expect(span).toHaveAttribute('contenteditable', 'false');
    }
    // no template tag is visible as text in the editor
    await expect(editorBody(page)).not.toContainText('{$');

    expect(await savedContent(page)).toBe('<p>Dear {$Contact.FirstName}, regards {$Contact.FullName}</p>');
});

test('the toolbar button inserts a placeholder, saved as a template tag', async ({ page }) => {
    await openRecord(page, 'Insert record');

    // caret at the end of "Hello"
    await editorBody(page).locator('p').click();
    await page.keyboard.press('End');
    await page.keyboard.type(' ');

    await toolbarButton(page, 'Data fields').click();
    for (const label of ['Recipient first name', 'Recipient name', 'Sender name', 'Location', 'Summary']) {
        await expect(menuItem(page, label), `menu lists ${label}`).toBeVisible();
    }
    await menuItem(page, 'Recipient name').click();

    await expect(placeholder(page, 'Contact.FullName')).toHaveText('Full name');
    await expect(placeholder(page, 'Contact.FullName')).toHaveAttribute('contenteditable', 'false');

    const posted = await saveAndGetPostedBody(page);
    expect(posted).toContain('{$Contact.FullName}');
    expect(posted).toMatch(/<p>Hello(\s|&nbsp;)+\{\$Contact\.FullName\}/);
    expect(posted, 'no placeholder markup in the saved HTML').not.toContain('data-datafield');
    expect(posted).not.toContain('mceNonEditable');

    // and it comes back as a placeholder after a reload
    await openRecord(page, 'Insert record');
    await expect(placeholder(page, 'Contact.FullName')).toHaveText('Full name');
});

test('dynamic values follow the dropdown and the text input', async ({ page }) => {
    await openRecord(page, 'Dynamic record');

    // initial values from the inputs, through the dropdown's display value map
    await expect(placeholder(page, 'Sender.FullName')).toHaveText('Alice Adams (sender)');
    await expect(placeholder(page, 'Location.Title')).toHaveText('Main office');

    await chooseOption(page, 'Sender', 'Bob');
    await expect(placeholder(page, 'Sender.FullName')).toHaveText('Bob Brown (sender)');

    const location = page.locator('#Form_ItemEditForm_Location');
    await location.fill('Branch office');
    // a text input reports its change when it loses focus
    await location.blur();
    await expect(placeholder(page, 'Location.Title')).toHaveText('Branch office');

    // the values are display only: the saved HTML keeps the tags
    const posted = await saveAndGetPostedBody(page);
    expect(posted).toContain('From {$Sender.FullName} at {$Location.Title}');
    expect(posted).not.toContain('Bob Brown');
});

test('a placeholder with a multi-line value keeps its line break and saves as one tag', async ({ page }) => {
    await openRecord(page, 'Multiline record');

    const span = placeholder(page, 'Course.Summary.RAW');
    await expect(span.locator('br')).toHaveCount(1);
    await expect(span).toContainText('Line one');
    await expect(span).toContainText('line two');

    expect(await savedContent(page)).toBe('<p>{$Course.Summary.RAW}</p>');
});

test('double-clicking a placeholder turns it into plain editable text', async ({ page }) => {
    await openRecord(page, 'Unwrap record');

    page.once('dialog', (dialog) => dialog.accept());
    await placeholder(page, 'Contact.FullName').dblclick();

    await expect(placeholder(page, 'Contact.FullName')).toHaveCount(0);
    await expect(editorBody(page)).toContainText('Name: Full name');

    const posted = await saveAndGetPostedBody(page);
    expect(posted).toContain('Name: Full name');
    expect(posted).not.toContain('{$Contact.FullName}');
});

test('dismissing the double-click question keeps the placeholder', async ({ page }) => {
    await openRecord(page, 'Keep record');

    page.once('dialog', (dialog) => dialog.dismiss());
    await placeholder(page, 'Contact.FullName').dblclick();

    await expect(placeholder(page, 'Contact.FullName')).toHaveCount(1);
    expect(await savedContent(page)).toBe('<p>Keep: {$Contact.FullName}</p>');
});

test('an editor config whose valid_elements has no span keeps the placeholders', async ({ page }) => {
    // valid_elements 'p,br,strong,em': only the span rule that apply_datafields_base() adds lets them in
    await openRecord(page, 'Strict record');

    await expect(placeholder(page, 'Contact.FirstName')).toHaveText('Anna');
    await expect(placeholder(page, 'Contact.FirstName')).toHaveAttribute('contenteditable', 'false');

    await toolbarButton(page, 'Data fields').click();
    await menuItem(page, 'Sender name').click();
    await expect(placeholder(page, 'Sender.FullName')).toHaveCount(1);

    const posted = await saveAndGetPostedBody(page);
    expect(posted).toContain('Dear {$Contact.FirstName}');
    expect(posted).toContain('{$Sender.FullName}');
    expect(posted).not.toContain('<span');
});
