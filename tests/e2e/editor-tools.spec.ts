import { expect, test } from "@playwright/test";
import { HR_EDITOR, logIn } from "./helpers";

// The AI tools on the Leave Policy edit form. The form is never saved.
test.describe("editor AI tools", () => {
    test.beforeEach(async ({ page }) => {
        await logIn(page, HR_EDITOR);
        await page.goto("/node/3/edit");
        await expect(page.locator(".ck-editor__editable").first()).toBeVisible();
    });

    test("the editor has an AI Assistant menu with all tools", async ({ page }) => {
        const button = page.locator('.ck-toolbar button[data-cke-tooltip-text="AI Assistant"]');
        await expect(button).toBeVisible();
        await button.click();
        const menu = page.locator(".ck-dropdown__panel-visible");
        for (const tool of ["Generate with AI", "Modify with a prompt", "Fix spelling", "Summarize", "Tone", "Translate"]) {
            await expect(menu.getByRole("button", { name: tool })).toBeVisible();
        }
    });

    test("Summarize returns a summary of the selected text", async ({ page }) => {
        await page.locator(".ck-editor__editable p", { hasText: "paid sick leave" }).click({ clickCount: 3 });
        await page.locator('.ck-toolbar button[data-cke-tooltip-text="AI Assistant"]').click();
        await page.locator(".ck-dropdown__panel-visible").getByRole("button", { name: "Summarize" }).click();

        const dialog = page.locator(".ui-dialog").last();
        await expect(dialog.locator(".ui-dialog-title")).toHaveText("AI Assistant - Summarize");
        await dialog.locator('input[type=submit][value="Summarize"]').click();
        const result = dialog.locator(".ck-editor__editable").last();
        await expect(result).toContainText(/10/, { timeout: 90_000 });
    });

    test("suggests keywords for the policy", async ({ page }) => {
        const panel = page.locator("#edit-taxonomy-suggest");
        await panel.locator("summary").click();
        await panel.locator('input[value="Suggest taxonomy terms"]').click();
        await expect(panel).toContainText(/leave/i, { timeout: 90_000 });
    });

    test("offers AI translation to Bengali", async ({ page }) => {
        await page.goto("/node/3/translations");
        await expect(page.getByRole("link", { name: "Translate with AI" })).toBeVisible();
    });
});
