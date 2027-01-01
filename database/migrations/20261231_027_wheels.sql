-- Roleta de prêmios e presente de boas-vindas. Tudo começa desligado.
CREATE TABLE shop_wheels (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NOT NULL, mode ENUM('draw','same') NOT NULL COMMENT 'draw sorteia; same dá o mesmo prêmio a todos',
  active TINYINT(1) NOT NULL DEFAULT 0, popup TINYINT(1) NOT NULL DEFAULT 0, starts_at DATETIME NULL, ends_at DATETIME NULL, settings TEXT NOT NULL,
  updated_at DATETIME NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_wheel_prizes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, wheel_id INT UNSIGNED NOT NULL, position INT NOT NULL DEFAULT 0, label VARCHAR(40) NOT NULL,
  kind ENUM('percent','fixed','free_shipping','gift','none') NOT NULL, value DECIMAL(12,2) NOT NULL DEFAULT 0, variant_id INT UNSIGNED NULL,
  chance INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'centésimos de por cento', quantity INT UNSIGNED NULL, won INT UNSIGNED NOT NULL DEFAULT 0,
  days SMALLINT UNSIGNED NOT NULL DEFAULT 7, min_subtotal DECIMAL(12,2) NOT NULL DEFAULT 0, color CHAR(7) NOT NULL, KEY idx_shop_prize_wheel (wheel_id, position),
  CONSTRAINT fk_shop_prize_wheel FOREIGN KEY (wheel_id) REFERENCES shop_wheels (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_prize_variant FOREIGN KEY (variant_id) REFERENCES shop_variants (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- person_hash reconhece quem já participou mesmo depois de o e-mail ser apagado a pedido da pessoa.
CREATE TABLE shop_wheel_spins (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, wheel_id INT UNSIGNED NOT NULL, prize_id INT UNSIGNED NULL, label VARCHAR(40) NOT NULL, kind VARCHAR(20) NOT NULL,
  email VARCHAR(190) NULL, person_hash CHAR(64) NOT NULL, token_hash CHAR(64) NOT NULL, coupon_code VARCHAR(40) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shop_spin_token (token_hash), KEY idx_shop_spin_person (wheel_id, person_hash, created_at), KEY idx_shop_spin_email (email), KEY idx_shop_spin_coupon (coupon_code),
  CONSTRAINT fk_shop_spin_wheel FOREIGN KEY (wheel_id) REFERENCES shop_wheels (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_spin_prize FOREIGN KEY (prize_id) REFERENCES shop_wheel_prizes (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cupom ganho na roleta: vale só para o e-mail que ganhou. O brinde aponta para a variação que vai junto.
ALTER TABLE shop_coupons
  MODIFY type ENUM('percent','fixed','free_shipping','gift') NOT NULL, ADD COLUMN email VARCHAR(190) NULL, ADD COLUMN wheel_id INT UNSIGNED NULL, ADD COLUMN gift_variant_id INT UNSIGNED NULL,
  ADD KEY idx_shop_coupon_wheel (wheel_id), ADD KEY idx_shop_coupon_gift (gift_variant_id);
