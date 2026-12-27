// tasks.spec.js で使うユーザー。auth.setup.js が登録する
export const taskUser = { name: 'タスク係', email: 'tasks@example.com', password: 'password123' };

// ログインした状態（Cookie）の保存先。コンテナの中だけに置く
export const authFile = '/tmp/task-user.json';

export async function register(page, { name, email, password }) {
    await page.goto('/register');
    await page.getByLabel('名前').fill(name);
    await page.getByLabel('メールアドレス').fill(email);
    await page.getByLabel('パスワード（8文字以上）').fill(password);
    await page.getByLabel('確認用パスワード').fill(password);
    await page.getByRole('button', { name: '登録' }).click();
}
