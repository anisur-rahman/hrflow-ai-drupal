import { expect, test } from "@playwright/test";
import { ask, EMPLOYEE, HR_EDITOR, logIn } from "./helpers";

// Takes the README screenshots: `npm run screenshots`. Skipped otherwise.
test.skip(!process.env.SCREENSHOTS, "only with SCREENSHOTS=1");

const DIR = "docs/screenshots";

test("assistant", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 1000 });
    await logIn(page, EMPLOYEE);
    await page.goto("/hr-assistant");
    await ask(page, "How many unused leave days can I carry over, and until when?");
    await ask(page, "আমি কত দিনের বার্ষিক ছুটি পাই?");
    await ask(page, "Can I bring my dog to the office?");
    // From the intro text down to the question box.
    const top = await page.locator(".hrflow-assistant").evaluate((el) => el.getBoundingClientRect().top + window.scrollY);
    const bottom = await page.locator("[data-form]").evaluate((el) => el.getBoundingClientRect().bottom + window.scrollY);
    await page.screenshot({ path: `${DIR}/hr-assistant-chat.png`, fullPage: true, clip: { x: 0, y: top - 140, width: 1280, height: bottom - top + 170 } });
});

test("assistant on a phone", async ({ page }) => {
    // Log in first: at phone width the "Log out" link is inside the menu.
    await logIn(page, EMPLOYEE);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto("/hr-assistant");
    await ask(page, "How many days a week can I work from home?");
    await page.screenshot({ path: `${DIR}/hr-assistant-mobile.png`, fullPage: true });
});

test("policies list", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    await logIn(page, EMPLOYEE);
    await page.goto("/policies");
    await page.screenshot({ path: `${DIR}/policies-list.png` });
});

test("editor tools", async ({ page }) => {
    await page.setViewportSize({ width: 1400, height: 1000 });
    await logIn(page, HR_EDITOR);
    await page.goto("/node/3/edit");
    await page.locator(".ck-editor__editable p", { hasText: "paid sick leave" }).click({ clickCount: 3 });
    await page.locator('.ck-toolbar button[data-cke-tooltip-text="AI Assistant"]').click();
    await page.screenshot({ path: `${DIR}/editor-ai-menu.png` });

    await page.locator(".ck-dropdown__panel-visible").getByRole("button", { name: "Tone" }).click();
    const dialog = page.locator(".ui-dialog").last();
    await dialog.locator("select").first().selectOption({ label: "Plain English" });
    await dialog.locator('input[type=submit]:not([value="Save changes to editor"])').first().click();
    await expect(dialog.locator(".ck-editor__editable").last()).toContainText(/\w+ \w+ \w+/, { timeout: 90_000 });
    await page.waitForTimeout(4000);
    await page.screenshot({ path: `${DIR}/editor-ai-tone.png` });
    await page.keyboard.press("Escape");

    const panel = page.locator("#edit-taxonomy-suggest");
    await panel.locator("summary").click();
    await panel.locator('input[value="Suggest taxonomy terms"]').click();
    await expect(panel).toContainText(/leave/i, { timeout: 90_000 });
    await panel.scrollIntoViewIfNeeded();
    await page.screenshot({ path: `${DIR}/editor-suggestions.png` });
});
