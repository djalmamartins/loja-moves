-- Cadastro do lojista: a página pública, o prazo de teste e o que a Moves decide sobre os dois.

-- Fechado até a Moves abrir pelo painel e definir os dias de teste.
CREATE TABLE platform_settings (
  id TINYINT UNSIGNED NOT NULL DEFAULT 1 PRIMARY KEY,
  signup_open TINYINT(1) NOT NULL DEFAULT 0, trial_days SMALLINT UNSIGNED NULL, contact VARCHAR(190) NULL, terms_url VARCHAR(255) NULL, privacy_url VARCHAR(255) NULL,
  CONSTRAINT ck_settings_one CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO platform_settings (id) VALUES (1);

-- trial_ends_on é o último dia do teste. Vazio, a loja não está em teste. trial_notice: 1 avisou que está acabando, 2 avisou que acabou.
ALTER TABLE tenants ADD trial_ends_on DATE NULL AFTER plan_id, ADD trial_notice TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER trial_ends_on;

-- payload e result são cifrados: levam CPF e link de acesso. person é o CPF embaralhado, para o teste não se repetir.
CREATE TABLE signups (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  status ENUM('new','waiting','confirmed','creating','done','failed','discarded') NOT NULL DEFAULT 'new',
  name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL, person CHAR(64) CHARACTER SET ascii NOT NULL,
  slug VARCHAR(40) NOT NULL, reserved VARCHAR(40) NULL, model VARCHAR(60) NULL, plan_id INT UNSIGNED NULL,
  code CHAR(64) CHARACTER SET ascii NULL, payload TEXT NULL, result TEXT NULL, message VARCHAR(500) NULL,
  mail_tries TINYINT UNSIGNED NOT NULL DEFAULT 0, mail_after DATETIME NULL, terms_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, confirmed_at DATETIME NULL, finished_at DATETIME NULL,
  UNIQUE KEY uq_signups_reserved (reserved), UNIQUE KEY uq_signups_code (code), KEY idx_signups_status (status, id), KEY idx_signups_person (person), KEY idx_signups_email (email),
  CONSTRAINT fk_signups_plan FOREIGN KEY (plan_id) REFERENCES plans (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
