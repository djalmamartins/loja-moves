-- Título e descrição que o produto mostra no Google. Vazios, a loja usa o nome e o resumo.
ALTER TABLE shop_products ADD COLUMN seo_title VARCHAR(70) NULL AFTER description, ADD COLUMN seo_description VARCHAR(160) NULL AFTER seo_title;

-- Cada uso da IA, para o limite do mês e para saber quanto custou. Não guarda o texto nem a foto.
CREATE TABLE shop_ai_usage (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    kind VARCHAR(20) NOT NULL,
    simulated TINYINT(1) NOT NULL DEFAULT 1,
    user_id INT UNSIGNED NULL,
    model VARCHAR(80) NULL,
    input_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    output_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ai_usage_month (kind, simulated, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
