-- Existing installations (MariaDB); existing messages remain unchanged.
ALTER TABLE chat_sessions ADD COLUMN IF NOT EXISTS notes LONGTEXT NULL;
