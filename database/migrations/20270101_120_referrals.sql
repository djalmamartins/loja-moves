-- Indique e ganhe. O link de cada cliente é um cupom, e o crédito entra no mesmo saldo do cashback.
ALTER TABLE shop_coupons
  ADD COLUMN referrer_id INT UNSIGNED NULL COMMENT 'cliente dono deste código; valor e mínimo vêm dos ajustes', ADD UNIQUE KEY uq_shop_coupon_referrer (referrer_id),
  ADD CONSTRAINT fk_shop_coupon_referrer FOREIGN KEY (referrer_id) REFERENCES users (id) ON DELETE CASCADE;

CREATE TABLE shop_referrals (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, referrer_id INT UNSIGNED NOT NULL, order_id INT UNSIGNED NOT NULL,
  friend_key VARCHAR(190) NULL COMMENT 'CPF de quem chegou, só enquanto a indicação vale: cada pessoa é indicada uma vez',
  base DECIMAL(12,2) NOT NULL COMMENT 'produtos que participam, antes do cupom', minimum DECIMAL(12,2) NOT NULL DEFAULT 0, reward_type ENUM('percent','fixed') NOT NULL, reward DECIMAL(12,2) NOT NULL COMMENT 'crédito prometido no dia da compra',
  status ENUM('waiting','granted','cancelled') NOT NULL DEFAULT 'waiting', reason ENUM('order','returned','store') NULL COMMENT 'por que não vale',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, settled_at DATETIME NULL,
  UNIQUE KEY uq_shop_referral_order (order_id), UNIQUE KEY uq_shop_referral_friend (friend_key), KEY idx_shop_referral_owner (referrer_id, id), KEY idx_shop_referral_status (status),
  CONSTRAINT fk_shop_referral_user FOREIGN KEY (referrer_id) REFERENCES users (id) ON DELETE CASCADE, CONSTRAINT fk_shop_referral_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
