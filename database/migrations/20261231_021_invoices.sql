-- Nota fiscal de cada pedido, informada à mão ou recebida do ERP. Os arquivos ficam no banco porque trazem dados do cliente e a pasta de envios é pública.

CREATE TABLE shop_invoices (
  order_id INT UNSIGNED NOT NULL PRIMARY KEY, source VARCHAR(30) NOT NULL DEFAULT 'manual', number VARCHAR(20) NULL, series VARCHAR(5) NULL,
  access_key CHAR(44) NULL, url VARCHAR(500) NULL COMMENT 'DANFE no sistema que emitiu',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_shop_invoice_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_invoice_files (
  order_id INT UNSIGNED NOT NULL, kind ENUM('pdf','xml') NOT NULL, content MEDIUMBLOB NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (order_id, kind),
  CONSTRAINT fk_shop_invoice_file FOREIGN KEY (order_id) REFERENCES shop_invoices (order_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
