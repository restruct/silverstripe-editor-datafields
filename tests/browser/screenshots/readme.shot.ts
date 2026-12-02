import { test, expect } from '@playwright/test';
import * as path from 'path';
import { editorBody, menuItem, openRecord, placeholder, toolbarButton } from '../specs/support';

// Generates the README screenshot in docs/images/. Not a test suite: run it with playwright.screenshots.config.ts
// against a host with the browser fixtures loaded (and freshly built, so the records are as seeded):
//
//   BROWSER_TARGET_URLS="ss6=http://127.0.0.1:8916" npx playwright test -c playwright.screenshots.config.ts

const IMAGES = path.join(__dirname, '..', '..', '..', 'docs', 'images');

test('Editor with placeholders and the open Data fields dropdown', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await openRecord(page, 'Static record');
    await expect(placeholder(page, 'Contact.FirstName')).toHaveText('Anna');
    // Hide what only the test host has: the fixture ModelAdmin's menu entry. Presentation only.
    await page.addStyleTag({ content: '.cms-menu li:has(> a[href*="admin/edf-browser"]) { display: none !important; }' });

    await editorBody(page).locator('p').click();
    await toolbarButton(page, 'Data fields').click();
    await expect(menuItem(page, 'Recipient first name')).toBeVisible();
    await page.mouse.move(5, 895);
    await page.waitForTimeout(300);

    // The editor and its open menu, not the whole CMS window
    const editor = (await page.locator('#Form_ItemEditForm_Body_Holder').boundingBox())!;
    const menu = (await page.locator('.tox-menu').boundingBox())!;
    const bottom = Math.max(editor.y + editor.height, menu.y + menu.height) + 12;
    await page.screenshot({
        path: path.join(IMAGES, 'datafields.png'),
        clip: { x: editor.x - 12, y: editor.y - 12, width: editor.width + 24, height: bottom - editor.y + 12 },
    });
});
