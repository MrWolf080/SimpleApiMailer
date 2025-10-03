-- Таблица пользователей
DROP TABLE IF EXISTS mailing_users;
DROP TABLE IF EXISTS mailings;
DROP TABLE IF EXISTS users;

-- Таблица пользователей
CREATE TABLE users (
                       id SERIAL PRIMARY KEY,
                       number VARCHAR(20) NOT NULL UNIQUE,
                       name VARCHAR(255) NOT NULL,
                       created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Таблица рассылок
CREATE TABLE mailings (
                          id SERIAL PRIMARY KEY,
                          name VARCHAR(255) NOT NULL,
                          message TEXT NOT NULL,
                          status VARCHAR(20) DEFAULT 'pending' CHECK (status IN ('pending', 'processing', 'completed', 'failed')),
                          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                          started_at TIMESTAMP NULL,
                          completed_at TIMESTAMP NULL
);

-- Таблица отправок (для отслеживания прогресса)
CREATE TABLE mailing_users (
                               id SERIAL PRIMARY KEY,
                               mailing_id INT NOT NULL,
                               user_id INT NOT NULL,
                               status VARCHAR(20) DEFAULT 'pending' CHECK (status IN ('pending', 'sent', 'failed')),
                               sent_at TIMESTAMP NULL,
                               FOREIGN KEY (mailing_id) REFERENCES mailings(id) ON DELETE CASCADE,
                               FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                               UNIQUE (mailing_id, user_id)
);

-- Индексы для оптимизации
CREATE INDEX idx_mailing_users_status ON mailing_users(mailing_id, status);
CREATE INDEX idx_mailings_status ON mailings(status);
CREATE INDEX idx_users_num ON users(number);