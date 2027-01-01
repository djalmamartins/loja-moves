-- Modelo completo: kit pronto vendido como um produto só, com fotos próprias. O cliente escolhe a opção em comum
-- (match_option, como a cor) uma vez e as outras, como o tamanho, para cada peça.
ALTER TABLE shop_bundles
  ADD COLUMN whole TINYINT(1) NOT NULL DEFAULT 0 AFTER percent,
  ADD COLUMN match_option VARCHAR(60) NULL AFTER whole;

-- Como a peça se chama na página do modelo: "Parte de cima".
ALTER TABLE shop_bundle_items ADD COLUMN label VARCHAR(60) NULL;

CREATE TABLE shop_bundle_images (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, bundle_id INT UNSIGNED NOT NULL, path VARCHAR(255) NOT NULL, option_value VARCHAR(120) NULL,
  position INT NOT NULL DEFAULT 0, KEY idx_shop_bimg_bundle (bundle_id, position),
  CONSTRAINT fk_shop_bimg_bundle FOREIGN KEY (bundle_id) REFERENCES shop_bundles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
