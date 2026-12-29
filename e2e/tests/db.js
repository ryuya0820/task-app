import mysql from 'mysql2/promise';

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

export const addTask = ({ title, description = null, status = 'todo', priority = null, due_date = null, created_at = '2026-01-01 00:00:00' }) =>
    withDb((db) =>
        db.execute(
            'INSERT INTO tasks (title, description, status, priority, due_date, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [title, description, status, priority, due_date, created_at, created_at],
        ),
    );

export const clearUsers = () => withDb((db) => db.query('TRUNCATE TABLE users'));
