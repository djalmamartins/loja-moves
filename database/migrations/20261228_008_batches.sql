-- Alterações em lote de produtos. O antes e o depois ficam guardados para dar para desfazer.
CREATE TABLE shop_batches (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, label VARCHAR(255) NOT NULL, items INT UNSIGNED NOT NULL, changes MEDIUMTEXT NOT NULL,
  user_id INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, undone_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Relatórios somam pedidos pela data do pagamento.
ALTER TABLE shop_orders ADD KEY idx_shop_order_paid (paid_at, status);
