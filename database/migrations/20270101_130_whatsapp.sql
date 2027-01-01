-- Avisos pelo WhatsApp: quem autorizou, a prova de cada autorização e a fila. O envio começa simulado.
CREATE TABLE shop_whatsapp_contacts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, phone VARCHAR(20) NOT NULL COMMENT 'com 55 e DDD, só números', meta_user VARCHAR(160) NULL COMMENT 'código da pessoa na Meta, quando o número não vem',
  orders TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'avisos de pedido', marketing TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'lembrete de carrinho',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_shop_wa_phone (phone), KEY idx_shop_wa_meta (meta_user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada autorização e cada saída, com o texto que a pessoa leu.
CREATE TABLE shop_whatsapp_consents (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, contact_id INT UNSIGNED NOT NULL, purpose ENUM('orders','marketing') NOT NULL, granted TINYINT(1) NOT NULL,
  origin VARCHAR(20) NOT NULL, notice VARCHAR(400) NOT NULL DEFAULT '', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_shop_wa_consent (contact_id, id),
  CONSTRAINT fk_shop_wa_consent FOREIGN KEY (contact_id) REFERENCES shop_whatsapp_contacts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- once impede o mesmo aviso duas vezes. Apagar o contato apaga os avisos dele, que têm nome e pedido no texto.
CREATE TABLE shop_whatsapp_notices (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, moment VARCHAR(20) NOT NULL, contact_id INT UNSIGNED NOT NULL, order_id INT UNSIGNED NULL, cart_id INT UNSIGNED NULL, once VARCHAR(80) NOT NULL,
  simulated TINYINT(1) NOT NULL DEFAULT 1, status ENUM('queued','sending','sent','delivered','read','failed','skipped') NOT NULL DEFAULT 'queued', body VARCHAR(1100) NOT NULL DEFAULT '', reason VARCHAR(200) NOT NULL DEFAULT '',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, due_at DATETIME NOT NULL, sent_at DATETIME NULL, external_id VARCHAR(190) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shop_wa_once (once), UNIQUE KEY uq_shop_wa_external (external_id), KEY idx_shop_wa_queue (status, due_at), KEY idx_shop_wa_month (simulated, sent_at), KEY idx_shop_wa_cart (cart_id), KEY idx_shop_wa_contact (contact_id, moment, created_at),
  CONSTRAINT fk_shop_wa_contact FOREIGN KEY (contact_id) REFERENCES shop_whatsapp_contacts (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_wa_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_wa_cart FOREIGN KEY (cart_id) REFERENCES shop_carts (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
