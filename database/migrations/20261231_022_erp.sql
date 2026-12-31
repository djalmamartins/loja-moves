-- Ligação da loja com o ERP do lojista. Uma linha por variação e por pedido: é ela que impede cadastro, pedido ou baixa em dobro.

CREATE TABLE shop_erp_products (
  provider VARCHAR(30) NOT NULL, variant_id INT UNSIGNED NOT NULL, external_id VARCHAR(40) NULL COMMENT 'nulo enquanto o produto não foi achado no ERP',
  stock INT NULL COMMENT 'último saldo combinado entre os dois lados', price DECIMAL(12,2) NULL COMMENT 'último preço combinado',
  error VARCHAR(500) NULL, synced_at DATETIME NULL, PRIMARY KEY (provider, variant_id), KEY idx_shop_erp_product (provider, external_id),
  CONSTRAINT fk_shop_erp_variant FOREIGN KEY (variant_id) REFERENCES shop_variants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- queued: na fila. sent: criado no ERP. error: o ERP recusou e alguém precisa agir. cancelled: desfeito no ERP. skipped: o lojista lançou por conta própria.
CREATE TABLE shop_erp_orders (
  provider VARCHAR(30) NOT NULL, order_id INT UNSIGNED NOT NULL, status ENUM('queued','sent','error','cancelled','skipped') NOT NULL DEFAULT 'queued',
  external_id VARCHAR(40) NULL, customer_id VARCHAR(40) NULL, invoice_id VARCHAR(40) NULL, stock_posted TINYINT(1) NOT NULL DEFAULT 0,
  error VARCHAR(500) NULL, sent_at DATETIME NULL, checked_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (provider, order_id), KEY idx_shop_erp_order (provider, external_id), KEY idx_shop_erp_check (provider, status, checked_at),
  CONSTRAINT fk_shop_erp_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
