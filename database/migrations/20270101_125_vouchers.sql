-- Vale-presente. O dinheiro fica em shop_credits, no mesmo saldo do cashback e do vale de devolução; aqui ficam o código e o recado.
CREATE TABLE shop_vouchers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL, credit_id INT UNSIGNED NULL COMMENT 'nasce com o pagamento',
  amount DECIMAL(12,2) NOT NULL, months SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'validade combinada na compra; 0 não vence',
  from_name VARCHAR(80) NOT NULL, to_name VARCHAR(80) NOT NULL, to_email VARCHAR(190) NULL COMMENT 'vazio: quem comprou entrega', message VARCHAR(400) NULL,
  code_hash CHAR(64) NULL, code_sealed VARCHAR(255) NULL COMMENT 'cifrado com a APP_KEY', code_end CHAR(4) NULL, sent_at DATETIME NULL,
  closed_at DATETIME NULL, closed_amount DECIMAL(12,2) NOT NULL DEFAULT 0, closed_note VARCHAR(255) NULL, closed_paid VARCHAR(40) NULL COMMENT 'como o dinheiro voltou; vazio se não voltou',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shop_voucher_order (order_id), UNIQUE KEY uq_shop_voucher_credit (credit_id), UNIQUE KEY uq_shop_voucher_code (code_hash), KEY idx_shop_voucher_end (code_end),
  CONSTRAINT fk_shop_voucher_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_voucher_credit FOREIGN KEY (credit_id) REFERENCES shop_credits (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vales digitados no carrinho, também por quem compra sem conta.
CREATE TABLE shop_cart_vouchers (
  cart_id INT UNSIGNED NOT NULL, credit_id INT UNSIGNED NOT NULL, PRIMARY KEY (cart_id, credit_id),
  CONSTRAINT fk_shop_cart_voucher_cart FOREIGN KEY (cart_id) REFERENCES shop_carts (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_cart_voucher_credit FOREIGN KEY (credit_id) REFERENCES shop_credits (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
