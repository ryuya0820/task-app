import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
    testDir: './tests',
    outputDir: './output/test-results',
    // 全テストで1つのDBを使うので、同時に動かさない
    workers: 1,
    reporter: [
        ['list'],
        ['html', { outputFolder: './output/report', open: 'never' }],
    ],
    use: {
        ...devices['Desktop Chrome'],
        baseURL: process.env.BASE_URL,
        // 失敗したときに、テスト全体の制限時間（30秒）まで待たない
        actionTimeout: 5_000,
        locale: 'ja-JP',
        screenshot: 'only-on-failure',
        trace: 'retain-on-failure',
    },
    projects: [
        { name: 'setup', testMatch: 'auth.setup.js' },
        { name: 'e2e', dependencies: ['setup'] },
    ],
});
