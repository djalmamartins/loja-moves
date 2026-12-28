-- Cashback, atacado, limites de compra e login do painel em duas etapas. Tudo começa desligado.
CREATE TABLE shop_credits (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NULL, order_id INT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL, used DECIMAL(12,2) NOT NULL DEFAULT 0, available_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, cancelled TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_shop_credit_order (order_id), KEY idx_shop_credit_user (user_id, expires_at),
  CONSTRAINT fk_shop_credit_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE, CONSTRAINT fk_shop_credit_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_credit_uses (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, credit_id INT UNSIGNED NOT NULL, order_id INT UNSIGNED NOT NULL, amount DECIMAL(12,2) NOT NULL, KEY idx_shop_credit_use_order (order_id),
  CONSTRAINT fk_shop_credit_use FOREIGN KEY (credit_id) REFERENCES shop_credits (id) ON DELETE CASCADE, CONSTRAINT fk_shop_credit_use_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE shop_carts ADD use_credit TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE shop_orders ADD credit_used DECIMAL(12,2) NOT NULL DEFAULT 0, ADD cashback_percent DECIMAL(5,2) NOT NULL DEFAULT 0, ADD wholesale TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE shop_resellers (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY, status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending', company VARCHAR(180) NOT NULL, document VARCHAR(20) NOT NULL,
  state_register VARCHAR(30) NULL, note VARCHAR(500) NULL, decided_at DATETIME NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_shop_reseller_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE shop_variants ADD wholesale_price DECIMAL(12,2) NULL AFTER compare_at;
ALTER TABLE shop_products ADD min_quantity SMALLINT UNSIGNED NULL, ADD max_quantity SMALLINT UNSIGNED NULL;

CREATE TABLE user_two_step (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY, secret VARCHAR(255) NOT NULL, confirmed_at DATETIME NULL, last_step INT UNSIGNED NOT NULL DEFAULT 0, recovery_json TEXT NULL,
  CONSTRAINT fk_two_step_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
