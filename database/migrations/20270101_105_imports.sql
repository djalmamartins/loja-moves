-- Trazer a loja de outra plataforma por planilha. Cada linha de shop_import_items é um produto (ou contato) lido do arquivo, com o que virou na loja.
CREATE TABLE shop_imports (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, kind ENUM('products','contacts') NOT NULL, platform VARCHAR(30) NOT NULL, file_name VARCHAR(190) NOT NULL,
  file_path VARCHAR(190) NULL COMMENT 'apagado quando a importação termina', header_json TEXT NOT NULL, mapping_json TEXT NOT NULL, choices_json TEXT NOT NULL,
  status ENUM('review','running','done','undoing','undone') NOT NULL DEFAULT 'review', made_json MEDIUMTEXT NULL COMMENT 'categorias criadas', error VARCHAR(500) NULL,
  user_id INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, started_at DATETIME NULL, finished_at DATETIME NULL, undone_at DATETIME NULL,
  CONSTRAINT fk_shop_import_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_import_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, import_id INT UNSIGNED NOT NULL, line INT UNSIGNED NOT NULL, ref VARCHAR(190) NOT NULL COMMENT 'identificador na loja antiga',
  name VARCHAR(190) NOT NULL, data MEDIUMTEXT NULL, problems TEXT NULL, warned TINYINT(1) NOT NULL DEFAULT 0,
  state ENUM('ready','blocked','done','skipped','failed','undone','kept') NOT NULL DEFAULT 'ready', known_id INT UNSIGNED NULL COMMENT 'produto que já estava na loja',
  target_id INT UNSIGNED NULL COMMENT 'produto ou contato criado', undo_json MEDIUMTEXT NULL, note VARCHAR(500) NULL,
  KEY idx_shop_import_item (import_id, state, id), KEY idx_shop_import_ref (ref), KEY idx_shop_import_target (target_id),
  CONSTRAINT fk_shop_import_item FOREIGN KEY (import_id) REFERENCES shop_imports (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fotos a baixar da loja antiga, depois que os produtos entram.
CREATE TABLE shop_import_photos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, import_id INT UNSIGNED NOT NULL, item_id INT UNSIGNED NOT NULL, product_id INT UNSIGNED NOT NULL, url VARCHAR(1000) NOT NULL, option_value VARCHAR(60) NULL,
  position SMALLINT UNSIGNED NOT NULL DEFAULT 0, state ENUM('ready','done','failed') NOT NULL DEFAULT 'ready', attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, error VARCHAR(255) NULL,
  KEY idx_shop_import_photo (import_id, state, id),
  CONSTRAINT fk_shop_import_photo FOREIGN KEY (import_id) REFERENCES shop_imports (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_import_photo_item FOREIGN KEY (item_id) REFERENCES shop_import_items (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_import_photo_product FOREIGN KEY (product_id) REFERENCES shop_products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
