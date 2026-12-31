import { randomUUID } from 'node:crypto';
import { expect, test } from '@playwright/test';
import { addTask, clearTasks } from './db.js';
import { register } from './users.js';

// テストごとに別のユーザーを使う
const newUser = () => ({ name: '山田', email: `${randomUUID()}@example.com`, password: 'password123' });

const heading = (page, name) => page.getByRole('heading', { name, exact: true });
const logoutButton = (page) => page.getByRole('button', { name: 'ログアウト' });

async function login(page, { email, password }) {
    await page.getByLabel('メールアドレス').fill(email);
    await page.getByLabel('パスワード').fill(password);
    await page.getByRole('button', { name: 'ログイン' }).click();
}

test.beforeEach(clearTasks);

test('登録するとログインした状態でタスク一覧が開き、名前が表示される', async ({ page }) => {
    await register(page, newUser());

    await expect(page).toHaveURL('/tasks');
    await expect(heading(page, 'タスク一覧')).toBeVisible();
    await expect(page.getByRole('navigation').getByText('山田')).toBeVisible();
});

test('登録の入力に誤りがあると日本語のエラーが表示され、パスワード以外の入力が残る', async ({ page }) => {
    await register(page, { name: '山田', email: 'yamada', password: '1234567' });

    await expect(page.getByText('メールアドレスの形式が正しくありません。')).toBeVisible();
    await expect(page.getByText('パスワードは8文字以上で入力してください。')).toBeVisible();
    await expect(page).toHaveURL('/register');
    await expect(page.getByLabel('名前')).toHaveValue('山田');
    await expect(page.getByLabel('メールアドレス')).toHaveValue('yamada');
    await expect(page.getByLabel('パスワード（8文字以上）')).toHaveValue('');
    await expect(page.getByLabel('確認用パスワード')).toHaveValue('');
});

test('ログアウトするとタスクを開けず、ログインすると開こうとした画面に戻る', async ({ page }) => {
    const user = newUser();
    await register(page, user);
    await logoutButton(page).click();
    await expect(page).toHaveURL('/login');

    await page.goto('/tasks/create');
    await expect(page).toHaveURL('/login');

    await login(page, user);
    await expect(page).toHaveURL('/tasks/create');
    await expect(heading(page, 'タスクの登録')).toBeVisible();
});

test('パスワードが違うとログインできない', async ({ page }) => {
    const user = newUser();
    await register(page, user);
    await logoutButton(page).click();

    await login(page, { ...user, password: 'wrong-password' });

    await expect(page.getByText('メールアドレスまたはパスワードが正しくありません。')).toBeVisible();
    await expect(page).toHaveURL('/login');
    await expect(page.getByLabel('メールアドレス')).toHaveValue(user.email);
    await expect(page.getByLabel('パスワード')).toHaveValue('');
});

test('ログアウト後にブラウザの「戻る」を押しても、タスクは表示されない', async ({ page }) => {
    await addTask({ title: '秘密のタスク' });
    await register(page, newUser());
    await expect(page.getByText('秘密のタスク')).toBeVisible();
    await logoutButton(page).click();
    await expect(heading(page, 'ログイン')).toBeVisible();

    // 戻った先の画面が、サーバーに確認してからログイン画面に移るのを待つ
    const response = page.waitForResponse((response) => new URL(response.url()).pathname === '/tasks');
    await page.goBack();
    await response;

    await expect(page).toHaveURL('/login');
    await expect(heading(page, 'ログイン')).toBeVisible();
    await expect(page.getByText('秘密のタスク')).toBeHidden();
});

test('ログインが切れた状態で削除すると、ログイン画面に移り、タスクは残る', async ({ page, context }) => {
    const user = newUser();
    await register(page, user);
    await expect(page).toHaveURL('/tasks');
    await addTask({ title: '買い物', owner: user });
    await page.reload();
    await expect(page.getByText('買い物')).toBeVisible();

    // 別のタブでログアウトする
    const otherTab = await context.newPage();
    await otherTab.goto('/tasks');
    await logoutButton(otherTab).click();
    await expect(otherTab).toHaveURL('/login');

    page.once('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: '削除' }).click();
    await expect(page).toHaveURL('/login');

    await login(page, user);
    await expect(page).toHaveURL('/tasks');
    await expect(page.getByText('買い物')).toBeVisible();
});
