import { randomUUID } from 'node:crypto';
import { expect, test } from '@playwright/test';
import { addTask, clearTasks } from './db.js';
import { authFile, register } from './users.js';

// ログインした状態で始める
test.use({ storageState: authFile });

const field = {
    title: (page) => page.getByLabel('タイトル（必須）'),
    description: (page) => page.getByLabel('説明'),
    status: (page) => page.getByLabel('状態'),
    priority: (page) => page.getByLabel('優先度'),
    dueDate: (page) => page.getByLabel('期限'),
};

// 見出しを除いた、タスクの行
const rows = (page) => page.locator('tbody').getByRole('row');
const rowOf = (page, title) => rows(page).filter({ has: page.getByRole('cell', { name: title, exact: true }) });

// 一覧に、この内容がこの順番で表示されていることを確かめる
async function expectTasks(page, tasks) {
    await expect(page).toHaveURL('/tasks');
    await expect(rows(page)).toHaveCount(tasks.length);

    for (const [index, cells] of tasks.entries()) {
        for (const [column, text] of cells.entries()) {
            await expect(rows(page).nth(index).getByRole('cell').nth(column)).toHaveText(text);
        }
    }
}

test.beforeEach(clearTasks);

test.describe('一覧', () => {
    test('0件のときは、その旨が表示される', async ({ page }) => {
        await page.goto('/tasks');

        await expect(page.getByText('タスクはまだありません。')).toBeVisible();
    });

    test('タイトル・状態・優先度・期限が新しい順に表示される', async ({ page }) => {
        // 追加した順（IDの順）とその逆のどちらとも違う並びにして、作成日時で並ぶことを確かめる
        await addTask({ title: '中間', status: 'todo', created_at: '2026-01-02 00:00:00' });
        await addTask({ title: '新しい', status: 'done', priority: 'high', due_date: '2026-02-03', created_at: '2026-01-03 00:00:00' });
        await addTask({ title: '古い', status: 'in_progress', priority: 'low', created_at: '2026-01-01 00:00:00' });

        await page.goto('/tasks');

        await expectTasks(page, [
            ['新しい', '完了', '高', '2026-02-03'],
            ['中間', '未着手', '未設定', 'なし'],
            ['古い', '進行中', '低', 'なし'],
        ]);
    });
});

test.describe('登録', () => {
    test('全項目を入力して登録できる', async ({ page }) => {
        await page.goto('/tasks');
        await page.getByRole('link', { name: 'タスクを登録' }).click();

        await field.title(page).fill('買い物');
        await field.description(page).fill('牛乳を買う');
        await field.status(page).selectOption('進行中');
        await field.priority(page).selectOption('中');
        await field.dueDate(page).fill('2026-02-03');
        await page.getByRole('button', { name: '登録' }).click();

        await expectTasks(page, [['買い物', '進行中', '中', '2026-02-03']]);

        // 説明は一覧に出ないので、編集画面で確かめる
        await rowOf(page, '買い物').getByRole('link', { name: '編集' }).click();
        await expect(field.description(page)).toHaveValue('牛乳を買う');
    });

    test('タイトルだけで登録すると、未着手・優先度は未設定・期限なしになる', async ({ page }) => {
        await page.goto('/tasks/create');
        await field.title(page).fill('買い物');
        await page.getByRole('button', { name: '登録' }).click();

        await expectTasks(page, [['買い物', '未着手', '未設定', 'なし']]);
    });

    test('タイトルが空だとエラーが表示され、ほかの入力が残る', async ({ page }) => {
        await page.goto('/tasks/create');
        await field.description(page).fill('牛乳を買う');
        await field.status(page).selectOption('完了');
        await field.dueDate(page).fill('2026-02-03');
        await page.getByRole('button', { name: '登録' }).click();

        await expect(page.getByText('タイトルを入力してください。')).toBeVisible();
        await expect(page).toHaveURL('/tasks/create');
        await expect(field.description(page)).toHaveValue('牛乳を買う');
        await expect(field.status(page)).toHaveValue('done');
        await expect(field.dueDate(page)).toHaveValue('2026-02-03');
    });

    test('期限が入力途中だと送信されない', async ({ page }) => {
        const posts = [];
        page.on('request', (request) => {
            if (request.method() === 'POST') {
                posts.push(request.postDataJSON());
            }
        });

        await page.goto('/tasks/create');
        await field.title(page).fill('買い物');
        // 年月日のうち1か所だけ入力する
        await field.dueDate(page).pressSequentially('1');
        expect(await field.dueDate(page).evaluate((input) => input.validity.badInput)).toBe(true);
        await page.getByRole('button', { name: '登録' }).click();
        await expect(page).toHaveURL('/tasks/create');

        // 期限を直して登録し直す。途中の状態で送信されていれば、2回送信されたことになる
        await field.dueDate(page).fill('2026-02-03');
        await page.getByRole('button', { name: '登録' }).click();

        await expectTasks(page, [['買い物', '未着手', '未設定', '2026-02-03']]);
        expect(posts).toHaveLength(1);
    });
});

test.describe('編集', () => {
    test.beforeEach(async ({ page }) => {
        await addTask({ title: '買い物', description: '牛乳を買う', status: 'in_progress', priority: 'low', due_date: '2026-02-03' });
        await page.goto('/tasks');
        await rowOf(page, '買い物').getByRole('link', { name: '編集' }).click();
    });

    test('現在の値が入っている', async ({ page }) => {
        await expect(field.title(page)).toHaveValue('買い物');
        await expect(field.description(page)).toHaveValue('牛乳を買う');
        await expect(field.status(page)).toHaveValue('in_progress');
        await expect(field.priority(page)).toHaveValue('low');
        await expect(field.dueDate(page)).toHaveValue('2026-02-03');
    });

    test('更新すると一覧に反映される', async ({ page }) => {
        await field.title(page).fill('掃除');
        await field.status(page).selectOption('完了');
        await field.priority(page).selectOption('高');
        await field.dueDate(page).fill('2026-03-04');
        await page.getByRole('button', { name: '更新' }).click();

        await expectTasks(page, [['掃除', '完了', '高', '2026-03-04']]);
    });

    test('タイトルを空にすると更新できない', async ({ page }) => {
        await field.title(page).fill('');
        await page.getByRole('button', { name: '更新' }).click();

        await expect(page.getByText('タイトルを入力してください。')).toBeVisible();

        await page.goto('/tasks');
        await expectTasks(page, [['買い物', '進行中', '低', '2026-02-03']]);
    });
});

test.describe('他人のタスク', () => {
    test('一覧には出るが、編集と削除は作成者だけができる', async ({ page, browser }) => {
        // もう1人のユーザーを、別のブラウザとして登録する
        const otherContext = await browser.newContext({ storageState: { cookies: [], origins: [] } });
        const otherPage = await otherContext.newPage();
        const other = { name: '佐藤', email: `${randomUUID()}@example.com`, password: 'password123' };
        await register(otherPage, other);
        await expect(otherPage).toHaveURL('/tasks');
        await otherPage.goto('/tasks/create');
        await field.title(otherPage).fill('佐藤のタスク');
        await otherPage.getByRole('button', { name: '登録' }).click();
        const editUrl = await rowOf(otherPage, '佐藤のタスク').getByRole('link', { name: '編集' }).getAttribute('href');

        await addTask({ title: '自分のタスク' });
        await page.goto('/tasks');
        await expect(rows(page)).toHaveCount(2);
        await expect(rowOf(page, '自分のタスク').getByRole('link', { name: '編集' })).toBeVisible();
        await expect(rowOf(page, '自分のタスク').getByRole('button', { name: '削除' })).toBeVisible();
        await expect(rowOf(page, '佐藤のタスク').getByRole('link', { name: '編集' })).toHaveCount(0);
        await expect(rowOf(page, '佐藤のタスク').getByRole('button', { name: '削除' })).toHaveCount(0);

        // ボタンがなくても、URLを知っていれば開けてしまわないか
        const response = await page.goto(editUrl);
        expect(response.status()).toBe(403);

        // 作成者は、編集も削除もできる
        await rowOf(otherPage, '佐藤のタスク').getByRole('link', { name: '編集' }).click();
        await field.title(otherPage).fill('佐藤の変更後');
        await otherPage.getByRole('button', { name: '更新' }).click();
        await expect(rowOf(otherPage, '佐藤の変更後')).toBeVisible();
        otherPage.once('dialog', (dialog) => dialog.accept());
        await rowOf(otherPage, '佐藤の変更後').getByRole('button', { name: '削除' }).click();
        await expect(rows(otherPage)).toHaveCount(1);
        await otherContext.close();
    });
});

test.describe('優先度の提案', () => {
    const suggestButton = (page) => page.getByRole('button', { name: 'AIに提案してもらう' });

    test('提案が選択欄に入り、変えてから保存できる', async ({ page }) => {
        // AIの返事は毎回同じとは限らないので、用意した返事に差し替える。release を呼ぶまで返事を待たせる
        let sent;
        let release;
        const released = new Promise((resolve) => (release = resolve));
        await page.route('/tasks/priority-suggestion', async (route) => {
            sent = route.request().postDataJSON();
            await released;
            await route.fulfill({ json: { priority: 'high', reason: '期限が近いため。' } });
        });

        await page.goto('/tasks/create');
        await field.title(page).fill('買い物');
        await field.description(page).fill('牛乳を買う');
        await field.dueDate(page).fill('2026-02-03');
        await suggestButton(page).click();

        await expect(page.getByRole('button', { name: 'AIが考えています…' })).toBeDisabled();
        await expect(field.priority(page)).toBeDisabled();
        release();

        await expect(page.getByText('AIの提案：高（期限が近いため。）')).toBeVisible();
        await expect(field.priority(page)).toHaveValue('high');
        await expect(suggestButton(page)).toBeEnabled();
        expect(sent).toEqual({ title: '買い物', description: '牛乳を買う', due_date: '2026-02-03' });

        await field.priority(page).selectOption('低');
        await page.getByRole('button', { name: '登録' }).click();
        await expectTasks(page, [['買い物', '未着手', '低', '2026-02-03']]);
    });

    test('タイトルが空だとエラーが表示される', async ({ page }) => {
        await page.goto('/tasks/create');
        await suggestButton(page).click();

        await expect(page.getByText('タイトルを入力してください。')).toBeVisible();
        await expect(suggestButton(page)).toBeEnabled();
        // 入力の誤りを、AIの失敗として表示しない
        await expect(page.getByText('AIの提案を受け取れませんでした。')).toBeHidden();
    });

    test('AIにつながらなくても、入力が残り、そのまま保存できる', async ({ page }) => {
        // E2E環境のOllamaのURLは、つながらない場所にしてある
        await page.goto('/tasks/create');
        await field.title(page).fill('買い物');
        await field.priority(page).selectOption('中');
        await suggestButton(page).click();

        await expect(page.getByText('AIの提案を受け取れませんでした。')).toBeVisible();
        await expect(field.title(page)).toHaveValue('買い物');
        await expect(field.priority(page)).toHaveValue('medium');

        await page.getByRole('button', { name: '登録' }).click();
        await expectTasks(page, [['買い物', '未着手', '中', 'なし']]);
    });
});

test.describe('削除', () => {
    test.beforeEach(async ({ page }) => {
        await addTask({ title: '残すタスク' });
        await addTask({ title: '消すタスク' });
        await page.goto('/tasks');
    });

    test('確認でキャンセルすると残る', async ({ page }) => {
        let message;
        page.once('dialog', (dialog) => {
            message = dialog.message();
            return dialog.dismiss();
        });
        await rowOf(page, '消すタスク').getByRole('button', { name: '削除' }).click();
        expect(message).toBe('「消すタスク」を削除しますか？');

        // 画面だけでなくDBにも残っていることを、開き直して確かめる
        await page.reload();
        await expectTasks(page, [['消すタスク'], ['残すタスク']]);
    });

    test('確認でOKすると、そのタスクだけが消える', async ({ page }) => {
        page.once('dialog', (dialog) => dialog.accept());
        await rowOf(page, '消すタスク').getByRole('button', { name: '削除' }).click();

        await expectTasks(page, [['残すタスク']]);
    });
});
