-- Trocas e devoluções pedidas pelo cliente na página do pedido. Os valores ficam gravados como estavam no dia do pedido.
CREATE TABLE shop_returns (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL, number VARCHAR(30) NOT NULL,
  reason ENUM('regret','size','defect','wrong') NOT NULL, resolution ENUM('exchange','credit','refund') NOT NULL,
  status ENUM('requested','approved','posted','received','done','refused','cancelled') NOT NULL DEFAULT 'requested',
  unsent TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'desistência antes de o pedido sair', protected TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'dentro do direito de arrependimento',
  freight_by ENUM('store','customer') NOT NULL DEFAULT 'store', note VARCHAR(1000) NULL, pay_key VARCHAR(140) NULL COMMENT 'chave Pix, apagada no fim',
  money DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'pago pelas peças', credit DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'saldo usado que volta', shipping DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'frete da ida que volta',
  cashback DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'cashback da compra que deixa de valer', adjustment DECIMAL(12,2) NOT NULL DEFAULT 0, adjustment_note VARCHAR(255) NULL,
  send_code VARCHAR(80) NULL, send_until DATE NULL, instructions VARCHAR(1000) NULL, tracking_code VARCHAR(80) NULL,
  paid_by VARCHAR(40) NULL, paid_reference VARCHAR(120) NULL, sent_code VARCHAR(80) NULL, sent_url VARCHAR(255) NULL, refusal VARCHAR(500) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, moved_at DATETIME NOT NULL COMMENT 'quando entrou na etapa atual', received_at DATETIME NULL, done_at DATETIME NULL,
  UNIQUE KEY uq_shop_return_number (number), KEY idx_shop_return_order (order_id), KEY idx_shop_return_status (status, moved_at), KEY idx_shop_return_done (done_at),
  CONSTRAINT fk_shop_return_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_return_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, return_id INT UNSIGNED NOT NULL, order_item_id INT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL,
  price DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'preço cheio das unidades', money DECIMAL(12,2) NOT NULL DEFAULT 0, credit DECIMAL(12,2) NOT NULL DEFAULT 0,
  swap_variant_id INT UNSIGNED NULL, swap_label VARCHAR(255) NULL, restocked INT UNSIGNED NOT NULL DEFAULT 0, KEY idx_shop_return_item (order_item_id),
  UNIQUE KEY uq_shop_return_item (return_id, order_item_id),
  CONSTRAINT fk_shop_return_item FOREIGN KEY (return_id) REFERENCES shop_returns (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_return_order_item FOREIGN KEY (order_item_id) REFERENCES shop_order_items (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_return_swap FOREIGN KEY (swap_variant_id) REFERENCES shop_variants (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- As fotos ficam no banco porque são do cliente e a pasta de envios é pública.
CREATE TABLE shop_return_photos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, return_id INT UNSIGNED NOT NULL, content MEDIUMBLOB NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_shop_return_photo (return_id),
  CONSTRAINT fk_shop_return_photo FOREIGN KEY (return_id) REFERENCES shop_returns (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
