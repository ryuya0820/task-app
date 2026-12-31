import mysql from 'mysql2/promise';
import { taskUser } from './users.js';

// compose.e2e.yaml の、E2E専用のDB
async function withDb(callback) {
    const db = await mysql.createConnection({
        host: 'db',
        user: 'app',
        password: 'secret',
        database: 'task_app',
    });

    try {
        return await callback(db);
    } finally {
        await db.end();
    }
}

export const clearTasks = () => withDb((db) => db.query('TRUNCATE TABLE tasks'));

// owner は作成者。先に登録しておく
export const addTask = ({ title, description = null, status = 'todo', priority = null, due_date = null, created_at = '2026-01-01 00:00:00', owner = taskUser }) =>
    withDb((db) =>
        db.execute(
            `INSERT INTO tasks (user_id, title, description, status, priority, due_date, created_at, updated_at)
             VALUES ((SELECT id FROM users WHERE email = ?), ?, ?, ?, ?, ?, ?, ?)`,
            [owner.email, title, description, status, priority, due_date, created_at, created_at],
        ),
    );

// タスクの作成者になっているユーザーは消せないので、タスクから消す
export const clearUsers = () =>
    withDb(async (db) => {
        await db.query('DELETE FROM tasks');
        await db.query('DELETE FROM users');
    });
