-- Portable Event Management System v2.0.0 Schema Reference
-- Supported engines: SQLite 3, MySQL 8+, PostgreSQL 14+
-- Runtime migrations are executed idempotently by VoxDroid\EMS\Database::migrate().

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(16) NOT NULL DEFAULT 'user',
    can_request_event INTEGER NOT NULL DEFAULT 1,
    can_review_request INTEGER NOT NULL DEFAULT 0,
    can_delete_user INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    reset_token VARCHAR(128) NULL,
    reset_expires_at VARCHAR(32) NULL,
    created_at VARCHAR(32) NOT NULL
);

CREATE TABLE IF NOT EXISTS events (
    id INTEGER PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    title VARCHAR(120) NOT NULL,
    description TEXT NOT NULL,
    facility VARCHAR(100) NOT NULL,
    duration_minutes INTEGER NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'pending',
    event_start VARCHAR(32) NOT NULL,
    event_end VARCHAR(32) NOT NULL,
    likes INTEGER NOT NULL DEFAULT 0,
    dislikes INTEGER NOT NULL DEFAULT 0,
    remarks VARCHAR(255) NOT NULL DEFAULT '',
    created_at VARCHAR(32) NOT NULL
);

CREATE TABLE IF NOT EXISTS comments (
    id INTEGER PRIMARY KEY,
    event_id INTEGER NOT NULL REFERENCES events(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    body TEXT NOT NULL,
    likes INTEGER NOT NULL DEFAULT 0,
    dislikes INTEGER NOT NULL DEFAULT 0,
    created_at VARCHAR(32) NOT NULL,
    updated_at VARCHAR(32) NULL
);

CREATE TABLE IF NOT EXISTS event_votes (
    id INTEGER PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    event_id INTEGER NOT NULL REFERENCES events(id) ON DELETE CASCADE,
    vote_type VARCHAR(16) NOT NULL,
    UNIQUE (user_id, event_id)
);

CREATE TABLE IF NOT EXISTS comment_votes (
    id INTEGER PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    comment_id INTEGER NOT NULL REFERENCES comments(id) ON DELETE CASCADE,
    vote_type VARCHAR(16) NOT NULL,
    UNIQUE (user_id, comment_id)
);
