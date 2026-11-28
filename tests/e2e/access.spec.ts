import { expect, test } from "@playwright/test";
import { EMPLOYEE, HR_EDITOR, logIn } from "./helpers";

test.describe("access", () => {
    test("logged-out visitors only see the login form", async ({ page }) => {
        for (const path of ["/", "/hr-assistant", "/policies", "/policies/leave-policy"]) {
            await page.goto(path);
            await expect(page.locator("#user-login-form"), path).toBeVisible();
            await expect(page.getByText("Carried-over days")).toHaveCount(0);
        }
    });

    test("employees can read policies but not edit them", async ({ page }) => {
        await logIn(page, EMPLOYEE);

        await page.goto("/policies");
        await expect(page.locator("table tbody tr")).toHaveCount(6);
        await expect(page.getByRole("link", { name: "Leave Policy" })).toBeVisible();

        const nav = page.locator("#block-olivero-main-menu, nav.primary-nav").first();
        await expect(nav.getByRole("link", { name: "HR Assistant" })).toBeVisible();
        await expect(nav.getByRole("link", { name: "HR policies" })).toBeVisible();

        await page.goto("/policies/leave-policy");
        await expect(page.getByText("Carried-over days must be used by 31 March")).toBeVisible();

        for (const path of ["/node/3/edit", "/node/add/hr_policy", "/node/3/translations", "/admin/content"]) {
            const response = await page.goto(path);
            expect(response?.status(), path).toBe(403);
        }
    });

    test("HR editors can edit, revise and translate policies", async ({ page }) => {
        await logIn(page, HR_EDITOR);
        for (const path of ["/node/3/edit", "/node/3/revisions", "/node/3/translations", "/node/add/hr_policy"]) {
            const response = await page.goto(path);
            expect(response?.status(), path).toBe(200);
        }
        const response = await page.goto("/admin/config/ai/settings");
        expect(response?.status(), "AI settings stay admin-only").toBe(403);
    });
});
