-- Painel da Moves: equipe, planos e a fila do que o painel pede aos comandos.

CREATE TABLE plans (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL, price DECIMAL(10,2) NOT NULL DEFAULT 0, description VARCHAR(255) NULL, active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_plans_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tenants ADD plan_id INT UNSIGNED NULL AFTER owner_email, ADD CONSTRAINT fk_tenants_plan FOREIGN KEY (plan_id) REFERENCES plans (id);
ALTER TABLE tenant_events ADD actor VARCHAR(120) NULL AFTER detail;

CREATE TABLE platform_admins (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL, password VARCHAR(255) NOT NULL,
  totp_secret VARCHAR(255) NULL, totp_on TINYINT(1) NOT NULL DEFAULT 0, totp_step BIGINT UNSIGNED NOT NULL DEFAULT 0,
  last_login_at DATETIME NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_admins_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE platform_attempts (
  id CHAR(64) CHARACTER SET ascii NOT NULL PRIMARY KEY, attempts INT UNSIGNED NOT NULL DEFAULT 1, resets_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- payload e result são cifrados com a PLATFORM_KEY: levam CPF e link de acesso.
CREATE TABLE tenant_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('create','suspend','resume','domain','primary','access') NOT NULL, slug VARCHAR(40) NOT NULL, title VARCHAR(190) NOT NULL,
  status ENUM('pending','running','done','failed') NOT NULL DEFAULT 'pending',
  payload TEXT NULL, message VARCHAR(500) NULL, result TEXT NULL, actor VARCHAR(120) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, finished_at DATETIME NULL,
  KEY idx_requests_status (status, id), KEY idx_requests_slug (slug, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
