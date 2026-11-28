import { expect, test, type Page } from "@playwright/test";
import { ADMIN, ask, EMPLOYEE, HR_EDITOR, logIn } from "./helpers";

// Takes the README screenshots: `npm run screenshots`. Skipped otherwise.
test.skip(!process.env.SCREENSHOTS, "only with SCREENSHOTS=1");

const DIR = "docs/screenshots";

// The README screenshots show English only: hide example questions in other
// scripts (the Bengali one) before capturing.
async function hideNonLatinExamples(page: Page) {
    await page.evaluate(() => {
        document.querySelectorAll("[data-example]").forEach((button) => {
            if (/[^\u0000-\u024F\u2000-\u206F]/.test(button.textContent || "")) {
                (button as HTMLElement).style.display = "none";
            }
        });
    });
}

test("assistant", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 1000 });
    await logIn(page, EMPLOYEE);
    await page.goto("/hr-assistant");
    await ask(page, "How many unused leave days can I carry over, and until when?");
    await ask(page, "How many days a week can I work from home?");
    await ask(page, "Can I bring my dog to the office?");
    await hideNonLatinExamples(page);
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
    await hideNonLatinExamples(page);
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

test("admin modules", async ({ page }) => {
    await page.setViewportSize({ width: 1400, height: 1000 });
    await logIn(page, ADMIN);
    await page.goto("/admin/modules");
    // Update status cannot reach drupal.org from DDEV; its warning is not
    // part of what the screenshot documents.
    const hideMessages = () => page.addStyleTag({ content: "[data-drupal-messages], .messages-list { display: none !important; }" });
    await hideMessages();

    // 1. Every enabled module: hide modules that are switched off, then any
    //    package left empty, and open all packages.
    await page.evaluate(() => {
        document.querySelectorAll<HTMLDetailsElement>("details[id^=edit-modules-]").forEach((d) => {
            if (d.querySelector("table")) d.open = true;
        });
        document.querySelectorAll("table tbody tr").forEach((row) => {
            const box = row.querySelector<HTMLInputElement>('input[type="checkbox"][name^="modules["]');
            if (box && !box.checked) (row as HTMLElement).style.display = "none";
        });
        document.querySelectorAll<HTMLElement>("details[id^=edit-modules-]").forEach((d) => {
            const rows = [...d.querySelectorAll<HTMLElement>("table tbody tr")];
            if (rows.length && rows.every((r) => r.style.display === "none")) d.style.display = "none";
        });
    });
    await page.screenshot({ path: `${DIR}/admin-modules-enabled.png`, fullPage: true });

    // 2. Only the AI-related packages, with switched-off modules shown too.
    await page.reload();
    await hideMessages();
    const groups = ["ai", "ai-experimental", "ai-providers", "ai-tools", "ai-vector-database-providers-experimental", "hrflow", "search--2", "security"];
    await page.evaluate((ids) => {
        document.querySelectorAll<HTMLElement>("details[id^=edit-modules-]").forEach((d) => {
            if (!d.querySelector("table")) return;
            const keep = ids.includes(d.id.replace("edit-modules-", ""));
            (d as HTMLDetailsElement).open = keep;
            d.style.display = keep ? "" : "none";
        });
    }, groups);
    // A normal full-page capture (cropping this page shifted the content).
    await page.addStyleTag({ content: "#system-modules .form-actions { display: none !important; }" });
    await page.screenshot({ path: `${DIR}/admin-modules-ai.png`, fullPage: true });
    await expect(page.locator('input[name="modules[hrflow_assistant][enable]"]')).toBeChecked();
});
