import { test, expect } from '@utils/test';
import path from 'path';

const a1 = path.join(__dirname, '../../../playwright/.auth/adminStorageState.json');
import { toPath } from '@utils/helpers';
import { dbUtils } from '@utils/dbUtils';
import { dbData } from '@utils/dbData';

// Admin Onboarding Wizard (React) — admin React surface in Dokan 5.0.0+. Mount URL: /wp-admin/admin.php?page=dokan-setup

test.describe('Admin Onboarding Wizard (React) Tests @pro', () => {
    // Opening this page switches the vendor setup wizard to the React UI, and other specs still drive the legacy one.
    test.afterAll(async () => {
        await dbUtils.updateOptionValue(dbData.dokan.optionName.appearance, { vendor_setup_wizard: 'legacy' });
    });

    test('Test Case 1 - Page renders without fatal', { tag: ['@pro', '@admin'] }, async ({ browser }) => {
        const ctx = await browser.newContext({ storageState: a1 });
        const page = await ctx.newPage();
        await page.goto(toPath(`wp-admin/admin.php?page=dokan-setup`));
        await page.waitForLoadState('domcontentloaded');
        await page.waitForTimeout(2000);
        const fatal = await page.locator(".notice-error, body.error-page").first().isVisible({ timeout: 1000 }).catch(() => false);
        expect(fatal).toBe(false);
        await page.close();
        await ctx.close();
    });

    test('Test Case 2 - Page renders content', { tag: ['@pro', '@admin'] }, async ({ browser }) => {
        const ctx = await browser.newContext({ storageState: a1 });
        const page = await ctx.newPage();
        await page.goto(toPath(`wp-admin/admin.php?page=dokan-setup`));
        await page.waitForLoadState('domcontentloaded');
        await expect
            .poll(async () => (await page.locator('body').innerText()).trim().length, {
                timeout: 30_000,
                intervals: [500, 1000, 2000, 3000],
            })
            .toBeGreaterThan(50);
        await page.close();
        await ctx.close();
    });
});
