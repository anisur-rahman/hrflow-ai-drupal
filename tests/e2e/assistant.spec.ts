import { expect, test } from "@playwright/test";
import { ask, EMPLOYEE, logIn } from "./helpers";

// Answers come from the local model, so the checks look for the facts and
// sources, not for exact wording.
test.describe("HR assistant", () => {
    test.beforeEach(async ({ page }) => {
        await logIn(page, EMPLOYEE);
        await page.goto("/hr-assistant");
    });

    test("answers from the policies and links the section used", async ({ page }) => {
        const bubble = await ask(page, "How many unused leave days can I carry over, and until when?");
        await expect(bubble.locator(".hrflow-assistant__text")).toContainText("5");
        await expect(bubble.locator(".hrflow-assistant__text")).toContainText("31 March");
        const source = bubble.locator(".hrflow-assistant__sources a").first();
        await expect(source).toHaveAttribute("href", "/policies/leave-policy");
        await expect(source).toContainText("Carrying over annual leave");
    });

    test("uses the conversation for follow-up questions", async ({ page }) => {
        await ask(page, "How many days of annual leave do full-time employees get?");
        const bubble = await ask(page, "And for part-time employees?");
        await expect(bubble.locator(".hrflow-assistant__text")).toContainText(/pro rata/i);

        await page.getByRole("button", { name: "New conversation" }).click();
        await expect(page.locator(".hrflow-assistant__message")).toHaveCount(0);
    });

    test("answers Bengali questions in Bengali", async ({ page }) => {
        const bubble = await ask(page, "আমি কত দিনের বার্ষিক ছুটি পাই?");
        await expect(bubble.locator(".hrflow-assistant__text")).toContainText(/22|২২/);
        await expect(bubble.locator(".hrflow-assistant__sources a").first()).toHaveAttribute("href", "/policies/leave-policy");
    });

    test("says so when the policies do not cover a question", async ({ page }) => {
        for (const question of ["Can I bring my dog to the office?", "What is the company car policy for executives?"]) {
            const bubble = await ask(page, question);
            await expect(bubble).toHaveClass(/is-not-covered/);
            await expect(bubble.locator(".hrflow-assistant__sources")).toHaveCount(0);
        }
    });

    test("works with the second allowed model", async ({ page }) => {
        await page.locator("[data-model]").selectOption("qwen2_5_1_5b");
        const bubble = await ask(page, "How much is the home office allowance?");
        await expect(bubble.locator(".hrflow-assistant__text")).toContainText("400");
    });

    test("rejects requests without a CSRF token", async ({ page }) => {
        const response = await page.request.post("/hr-assistant/ask", {
            data: { question: "How many days of annual leave do I get?" }
        });
        expect(response.status()).toBe(403);
    });

    test("fits a phone screen", async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto("/hr-assistant");
        await ask(page, "How many days a week can I work from home?");
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
        expect(overflow).toBe(false);
    });
});
