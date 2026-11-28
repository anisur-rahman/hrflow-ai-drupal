import { expect, type Page } from "@playwright/test";

// Local demo accounts created by scripts/configure-roles.php.
export const EMPLOYEE = { name: "employee", pass: "demo-employee" };
export const HR_EDITOR = { name: "hr.editor", pass: "demo-hr-editor" };
export const ADMIN = { name: "admin", pass: "admin" };

export async function logIn(page: Page, account: { name: string; pass: string }) {
    await page.goto("/user/login");
    await page.getByLabel("Username").fill(account.name);
    await page.getByLabel("Password").fill(account.pass);
    await page.getByRole("button", { name: "Log in" }).click();
    // HR editors also have a "Log out" link in the admin sidebar.
    await expect(page.getByRole("link", { name: "Log out" }).first()).toBeVisible();
}

/**
 * Asks the HR assistant a question and waits for the finished answer.
 * Returns the answer bubble.
 */
export async function ask(page: Page, question: string) {
    const answers = page.locator(".hrflow-assistant__message--assistant");
    const before = await answers.count();
    await page.locator("[data-question]").fill(question);
    await page.keyboard.press("Enter");
    const bubble = answers.nth(before);
    await expect(bubble).not.toHaveClass(/is-pending/, { timeout: 90_000 });
    await expect(page.locator("[data-submit]")).toBeEnabled({ timeout: 90_000 });
    return bubble;
}
