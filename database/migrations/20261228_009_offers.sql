-- Promoção com data e hora, brinde por valor e sugestões de compra.
CREATE TABLE shop_campaigns (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(160) NOT NULL, percent DECIMAL(5,2) NOT NULL,
  scope ENUM('all','category','products') NOT NULL, category_id INT UNSIGNED NULL, starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_shop_campaign_period (active, starts_at, ends_at),
  CONSTRAINT ck_shop_campaign_period CHECK (ends_at > starts_at),
  CONSTRAINT fk_shop_campaign_category FOREIGN KEY (category_id) REFERENCES shop_categories (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_campaign_products (
  campaign_id INT UNSIGNED NOT NULL, product_id INT UNSIGNED NOT NULL, PRIMARY KEY (campaign_id, product_id),
  CONSTRAINT fk_shop_cp_campaign FOREIGN KEY (campaign_id) REFERENCES shop_campaigns (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_cp_product FOREIGN KEY (product_id) REFERENCES shop_products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- O desconto progressivo também passa a aceitar período. Sem datas, vale sempre.
ALTER TABLE shop_discount_tiers ADD COLUMN starts_at DATETIME NULL, ADD COLUMN ends_at DATETIME NULL;

CREATE TABLE shop_gifts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, variant_id INT UNSIGNED NOT NULL, minimum DECIMAL(12,2) NOT NULL,
  starts_at DATETIME NULL, ends_at DATETIME NULL, active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_shop_gift_variant FOREIGN KEY (variant_id) REFERENCES shop_variants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE shop_order_items ADD COLUMN gift TINYINT(1) NOT NULL DEFAULT 0;

-- Indicações escolhidas pela loja. O que faltar é completado por compras anteriores e categoria.
CREATE TABLE shop_product_suggestions (
  product_id INT UNSIGNED NOT NULL, suggested_id INT UNSIGNED NOT NULL, position INT NOT NULL DEFAULT 0, PRIMARY KEY (product_id, suggested_id),
  CONSTRAINT fk_shop_ps_product FOREIGN KEY (product_id) REFERENCES shop_products (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_ps_suggested FOREIGN KEY (suggested_id) REFERENCES shop_products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
