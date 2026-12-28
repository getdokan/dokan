import { test, expect } from '@utils/test';
import path from 'path';

const v1 = path.join(__dirname, '../../../playwright/.auth/vendorStorageState.json');
const a1 = path.join(__dirname, '../../../playwright/.auth/adminStorageState.json');
import { toPath } from '@utils/helpers';

// DokanAI / Intelligence — `dokan-lite/src/intelligence/` and
// `dokan-pro/src/react/vendor-dashboard/intelligence/`. Embedded inside
// product editor + vendor dashboard. Visible when AI settings are on.

test.describe('DokanAI / Intelligence (React) Tests @pro', () => {
    test('Test Case 1 - Vendor product editor loads (AI mounts via Fill slot)', { tag: ['@pro', '@vendor', '@new-ui'] }, async ({ browser }) => {
        const ctx = await browser.newContext({ storageState: v1 });
        const page = await ctx.newPage();
        await page.goto(toPath(`dashboard/new/#/products/create`));
        await page.waitForLoadState('domcontentloaded');
        await page.locator('#dokan-vendor-dashboard-root').waitFor({ state: 'visible', timeout: 30000 });
        await page.waitForTimeout(3000);
        // AI button only renders when ai_text_enable is true; just verify no fatal.
        const fatal = await page.locator("text=/Fatal error|Parse error|There has been a critical error/i").first().isVisible({ timeout: 1000 }).catch(() => false);
        expect(fatal).toBe(false);
        await page.close();
        await ctx.close();
    });

    test('Test Case 3 - assistant asks for a prompt on an empty product, shows the result, and starts over', { tag: ['@lite', '@vendor', '@new-ui'] }, async ({ browser }) => {
        const ctx = await browser.newContext({ storageState: v1 });
        const page = await ctx.newPage();
        // Switch the assistant on and answer for the AI provider, so no API key is needed.
        await page.route(/products(\/|%2F)init(\/|%2F)fields/, async route => {
            const response = await route.fetch();
            const json = await response.json();
            json.ai_settings = { ...json.ai_settings, ai_text_enable: true };
            await route.fulfill({ response, json });
        });
        await page.route(/ai(\/|%2F)generate/, route =>
            route.fulfill({ json: { response: { title: 'Generated title', short_description: 'Generated short', long_description: 'Generated long' } } }),
        );

        await page.goto(toPath(`dashboard/new/#/products/create`));
        await page.locator('button[class*="min-h-[max-content]"]').first().click();

        const prompt = page.locator('#dokan-ai-prompt');
        const generatedShort = page.getByText('Generated short', { exact: true });
        await expect(prompt, 'an empty product opens on the prompt').toBeVisible();

        await prompt.fill('A red shirt');
        await page.getByRole('button', { name: 'Generate', exact: true }).click();
        await expect(generatedShort, 'the generated content is shown').toBeVisible();
        await expect(page.getByRole('button', { name: 'Insert', exact: true })).toBeVisible();

        await page.getByRole('button', { name: 'Start Over', exact: true }).click();
        await expect(prompt, 'Start Over returns to the prompt').toBeVisible();
        await expect(generatedShort).toBeHidden();
        await page.close();
        await ctx.close();
    });

    test('Test Case 2 - Admin AI settings page renders', { tag: ['@pro', '@admin'] }, async ({ browser }) => {
        const ctx = await browser.newContext({ storageState: a1 });
        const page = await ctx.newPage();
        await page.goto(toPath(`wp-admin/admin.php?page=dokan#/settings`));
        await page.waitForLoadState('domcontentloaded');
        await page.waitForTimeout(3000);
        const fatal = await page.locator(".notice-error, body.error-page").first().isVisible({ timeout: 1000 }).catch(() => false);
        expect(fatal).toBe(false);
        await page.close();
        await ctx.close();
    });
});
