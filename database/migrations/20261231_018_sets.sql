-- Conjunto que o cliente monta: um kit em que cada parte aceita qualquer produto de uma categoria.
-- Kit sem partes é o de sempre, com os produtos certos em shop_bundle_items.
-- Categoria excluída deixa a parte vazia, e o conjunto sai da loja até ser corrigido.
CREATE TABLE shop_bundle_slots (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, bundle_id INT UNSIGNED NOT NULL, label VARCHAR(60) NOT NULL, category_id INT UNSIGNED NULL,
  position INT NOT NULL DEFAULT 0, KEY idx_shop_slot_bundle (bundle_id, position),
  CONSTRAINT fk_shop_slot_bundle FOREIGN KEY (bundle_id) REFERENCES shop_bundles (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_slot_category FOREIGN KEY (category_id) REFERENCES shop_categories (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- As peças de cada conjunto como foram compradas. Não mudam se o kit mudar ou for excluído.
ALTER TABLE shop_orders ADD COLUMN sets_json TEXT NULL AFTER promo_label;
