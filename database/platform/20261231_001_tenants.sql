-- Banco central da Moveshop: só o cadastro das lojas. Dados de loja ficam no banco de cada uma.

CREATE TABLE tenants (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(40) NOT NULL, name VARCHAR(120) NOT NULL,
  status ENUM('creating','active','suspended') NOT NULL DEFAULT 'creating',
  profile VARCHAR(60) NOT NULL, model VARCHAR(60) NULL, owner_email VARCHAR(190) NOT NULL,
  db_name VARCHAR(64) NOT NULL, db_user VARCHAR(32) NOT NULL, db_pass VARCHAR(255) NOT NULL, app_key VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_tenants_slug (slug), UNIQUE KEY uq_tenants_db (db_name), UNIQUE KEY uq_tenants_user (db_user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_domains (
  host VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL, is_primary TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_domains_tenant (tenant_id, is_primary),
  CONSTRAINT fk_domains_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL, event VARCHAR(40) NOT NULL, detail VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_events_tenant (tenant_id, id),
  CONSTRAINT fk_events_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
