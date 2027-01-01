-- Prova da escolha de cookies. O visitante é um código sorteado no navegador dele: não há nome, e-mail nem endereço de IP.
CREATE TABLE shop_consents (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, visitor CHAR(32) NOT NULL, analytics TINYINT(1) NOT NULL DEFAULT 0, ads TINYINT(1) NOT NULL DEFAULT 0,
  services VARCHAR(160) NOT NULL COMMENT 'serviços apresentados no aviso', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_shop_consent_visitor (visitor), KEY idx_shop_consent_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
