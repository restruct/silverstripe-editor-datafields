import { test as base, expect, type FrameLocator, type Locator, type Page, type Request } from '@playwright/test';

// Shared fixtures and helpers for the editor-datafields specs.
//
// The CMS screen is the fixture ModelAdmin in tests/browser/fixtures/ (copied into the host by the browser job):
// /admin/edf-browser/records, a GridField of EdfBRecord rows whose edit form carries an HTMLEditorField "Body"
// on an editor config with the datafields and mergetags plugins, plus the two inputs the dynamic values follow
// (Sender, a dropdown, and Location, a text field). Every database build re-seeds one record per spec.

/**
 * test, extended with an automatic console guard: every spec fails if the page logs a console error or throws
 * an uncaught exception at any point, page load included. "Failed to load resource" (any 4xx/5xx asset, eg a
 * TinyMCE plugin that does not exist) arrives as a console error too.
 */
export const test = base.extend<{ consoleGuard: void }>({
    consoleGuard: [
        async ({ page }, use, testInfo) => {
            const errors: string[] = [];
            page.on('console', (msg) => {
                if (msg.type() === 'error') {
                    errors.push(`console.error: ${msg.text()} (${msg.location().url})`);
                }
            });
            page.on('pageerror', (err) => {
                if (isKnownCoreError(err)) {
                    return;
                }
                errors.push(`uncaught: ${err.message}\n${err.stack ?? ''}`);
            });

            await use();

            if (errors.length) {
                await testInfo.attach('console-errors', { body: errors.join('\n'), contentType: 'text/plain' });
            }
            expect(errors, 'no console errors or uncaught exceptions').toEqual([]);
        },
        { auto: true },
    ],
});

export { expect };

/**
 * One known Silverstripe 6 core error is not held against the specs: the admin's change tracker reads the editor
 * of every textarea.htmleditor, and throws when the edit form has just been replaced (after a save) and the new
 * textarea has no editor attached yet: silverstripe/silverstripe-admin#2202 (open). Reproduced here with the
 * stock 'cms' editor config and no plugin on the field (2026-12-02). Matched narrowly: this exact message,
 * thrown from the admin bundle; anything else still fails the spec.
 */
function isKnownCoreError(err: Error): boolean {
    return err.message === "Cannot read properties of null (reading 'prepValueForChangeTracker')"
        && /\/silverstripe\/admin\/client\/dist\/js\/bundle\.js/.test(err.stack ?? '');
}

/** The document inside the Body editor's iframe. */
export function editorFrame(page: Page): FrameLocator {
    return page.frameLocator('#Form_ItemEditForm_Body_ifr');
}

/** The editable body of the Body editor. */
export function editorBody(page: Page): Locator {
    return editorFrame(page).locator('body#tinymce');
}

/**
 * The placeholder spans for one field path in the editor's content. Not the copy TinyMCE keeps in its
 * off-screen selection element while a non-editable element is selected (internal, never saved).
 */
export function placeholder(page: Page, field: string): Locator {
    return editorBody(page).locator(`span[data-datafield="${field}"]:not(.mce-offscreen-selection *)`);
}

/** The toolbar button with this label (TinyMCE 6 menu buttons show their text). */
export function toolbarButton(page: Page, label: string): Locator {
    return page.locator('.tox-toolbar__group button', { hasText: label });
}

/** An item of the open TinyMCE menu. */
export function menuItem(page: Page, label: string): Locator {
    return page.locator('.tox-menu .tox-collection__item', { hasText: new RegExp(`^\\s*${label}\\s*$`) });
}

/**
 * Open a seeded record's edit form from the ModelAdmin list, the way an editor does, and wait for the editor
 * to be ready.
 */
export async function openRecord(page: Page, title: string): Promise<void> {
    await page.goto('/admin/edf-browser/records');
    const row = page.locator('tr.ss-gridfield-item').filter({
        has: page.locator('td.col-Title', { hasText: new RegExp(`^\\s*${title}\\s*$`) }),
    });
    await expect(row).toHaveCount(1);
    await row.click();
    await expect(editorBody(page)).toBeVisible();
    await expect(toolbarButton(page, 'Data fields')).toBeVisible();
}

/**
 * The editor's content as TinyMCE would save it (getContent(), which runs the serializer), read from the
 * page's own tinymce instance.
 */
export async function savedContent(page: Page): Promise<string> {
    return page.evaluate(() => {
        const ed = (window as any).tinymce.get('Form_ItemEditForm_Body');
        return ed.getContent();
    });
}

/**
 * Pick a dropdown option the way an editor does. Where the admin turned the <select> into a "chosen" widget
 * (which hides the select and announces the change with a jQuery event), click the widget; else select it.
 */
export async function chooseOption(page: Page, name: string, label: string): Promise<void> {
    const chosen = page.locator(`#Form_ItemEditForm_${name}_chosen`);
    if (await chosen.count()) {
        await chosen.locator('a.chosen-single').click();
        await chosen.locator('li.active-result', { hasText: new RegExp(`^\\s*${label}\\s*$`) }).click();
    } else {
        await page.locator(`#Form_ItemEditForm_${name}`).selectOption({ label });
    }
}

/** Assert a request was an AJAX request answered with 200 (body excerpt in the message if not). */
export async function expectAjaxOk(request: Request, what: string): Promise<void> {
    expect(['xhr', 'fetch'], `${what} is an AJAX request`).toContain(request.resourceType());
    const response = await request.response();
    const status = response?.status();
    const body = status === 200 ? '' : ((await response?.text().catch(() => '')) ?? '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(0, 1500);
    expect(status, `${what} status${body ? `; body: ${body}` : ''}`).toBe(200);
}

/**
 * Click Save, wait for the AJAX save, and return the Body value the browser posted (what the server stores).
 */
export async function saveAndGetPostedBody(page: Page): Promise<string> {
    const navigations: string[] = [];
    page.on('request', (r) => {
        if (r.isNavigationRequest() && r.frame() === page.mainFrame()) {
            navigations.push(`${r.method()} ${r.url()}`);
        }
    });
    const posted = page.waitForRequest((r) => r.method() === 'POST' && /\/ItemEditForm(\?|$)/.test(r.url()));
    await page.locator('#Form_ItemEditForm button[name="action_doSave"]').click();
    const request = await posted;
    await expectAjaxOk(request, 'the save');
    await expect(page.locator('#Form_ItemEditForm .message.good, .toast, .notice-item').first()).toBeVisible();
    expect(navigations, 'document navigations during the save').toEqual([]);

    const data = request.postData() ?? '';
    const body = new URLSearchParams(data).get('Body');
    expect(body, 'the save posts a Body value (urlencoded form)').not.toBeNull();
    return body as string;
}
