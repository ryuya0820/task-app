import { expect, test } from '@playwright/test';
import { clearUsers } from './db.js';
import { authFile, register, taskUser } from './users.js';

// ほかのテストより先に1回だけ動き、ログインした状態を保存する
test('タスクのテストで使うユーザーを登録する', async ({ page }) => {
    await clearUsers();
    await register(page, taskUser);

    await expect(page).toHaveURL('/tasks');
    await page.context().storageState({ path: authFile });
});
