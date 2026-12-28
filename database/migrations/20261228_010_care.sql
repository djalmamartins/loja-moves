-- O que os clientes procuram, endereços que não existem e para onde mandar quem chega por eles.
CREATE TABLE shop_searches (
  day DATE NOT NULL, term VARCHAR(80) NOT NULL, hits INT UNSIGNED NOT NULL DEFAULT 1, results INT UNSIGNED NOT NULL, PRIMARY KEY (day, term)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_redirects (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, source VARCHAR(500) NOT NULL, target VARCHAR(500) NOT NULL, kind ENUM('exact','prefix') NOT NULL DEFAULT 'exact',
  hits INT UNSIGNED NOT NULL DEFAULT 0, last_hit_at DATETIME NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_shop_redirect_source (source)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_missing_pages (
  path VARCHAR(255) NOT NULL PRIMARY KEY, hits INT UNSIGNED NOT NULL DEFAULT 1, last_at DATETIME NOT NULL, KEY idx_shop_missing_last (last_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
