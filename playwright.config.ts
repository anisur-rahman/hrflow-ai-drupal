import { defineConfig } from "@playwright/test";

// Browser tests against the running DDEV site (start it with `ddev start`).
// They use the local demo accounts and the real local models in Ollama, so
// Ollama must be running. Nothing is saved on the edit forms.
export default defineConfig({
    testDir: "tests/e2e",
    testIgnore: "**/._*",
    timeout: 120_000,
    fullyParallel: false,
    workers: 1,
    reporter: [["list"], ["html", { open: "never" }]],

    use: {
        baseURL: process.env.BASE_URL || "https://hrflow-ai-drupal.ddev.site",
        ignoreHTTPSErrors: true,
        // Uses the installed Google Chrome. Set PW_CHANNEL=chromium to use
        // Playwright's own browser instead (npx playwright install chromium).
        channel: process.env.PW_CHANNEL || "chrome",
        trace: "retain-on-failure"
    }
});
