-- Conversas do atendente da loja. CPF, telefone, endereço, cartão e e-mail digitados na conversa são apagados antes de gravar.
CREATE TABLE shop_ai_chats (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    token CHAR(40) CHARACTER SET ascii NOT NULL,
    usage_id INT UNSIGNED NULL,
    status ENUM('open','waiting','done') NOT NULL DEFAULT 'open',
    reason VARCHAR(160) NULL,
    name VARCHAR(120) NULL,
    contact VARCHAR(190) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ai_chat_token (token),
    KEY idx_ai_chat_status (status, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_ai_messages (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    chat_id INT UNSIGNED NOT NULL,
    author ENUM('customer','assistant') NOT NULL,
    body TEXT NOT NULL,
    cards_json TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ai_message_chat (chat_id, id),
    CONSTRAINT fk_ai_message_chat FOREIGN KEY (chat_id) REFERENCES shop_ai_chats (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
