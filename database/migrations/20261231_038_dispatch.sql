-- Conferência e saída dos pedidos. O estoque já baixou no pagamento: nada aqui mexe nele.
ALTER TABLE shop_order_items ADD COLUMN checked INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'unidades conferidas na separação';

CREATE TABLE shop_dispatches (
  order_id INT UNSIGNED NOT NULL PRIMARY KEY, volumes SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  checked_at DATETIME NULL, checked_by INT UNSIGNED NULL, left_at DATETIME NULL, left_by INT UNSIGNED NULL COMMENT 'vazio quando foi a transportadora que avisou',
  KEY idx_shop_dispatch_left (left_at),
  CONSTRAINT fk_shop_dispatch_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_dispatch_checker FOREIGN KEY (checked_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_shop_dispatch_sender FOREIGN KEY (left_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO shop_dispatches (order_id, left_at) SELECT id, COALESCE(shipped_at, delivered_at) FROM shop_orders WHERE status IN ('shipped','delivered') AND COALESCE(shipped_at, delivered_at) IS NOT NULL;

-- Saída avulsa: peças que deixam o estoque sem venda. Estas, sim, baixam o estoque.
CREATE TABLE shop_stock_exits (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, reason VARCHAR(40) NOT NULL, note VARCHAR(255) NULL, user_id INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, undone_at DATETIME NULL, undone_by INT UNSIGNED NULL,
  CONSTRAINT fk_shop_exit_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_shop_exit_undoer FOREIGN KEY (undone_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_stock_exit_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, exit_id INT UNSIGNED NOT NULL, variant_id INT UNSIGNED NULL, name VARCHAR(180) NOT NULL,
  sku VARCHAR(80) NOT NULL, options_label VARCHAR(255) NULL, quantity INT UNSIGNED NOT NULL, KEY idx_shop_exit_item (exit_id),
  CONSTRAINT fk_shop_exit_item FOREIGN KEY (exit_id) REFERENCES shop_stock_exits (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_exit_variant FOREIGN KEY (variant_id) REFERENCES shop_variants (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
